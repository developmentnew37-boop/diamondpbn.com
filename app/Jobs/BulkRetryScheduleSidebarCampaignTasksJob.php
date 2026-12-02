<?php

namespace App\Jobs;

use App\Models\Admin\ScheduleSidebarCampaign;
use App\Models\Admin\ScheduleSidebarCampaignTask;
use App\Services\ScheduleSidebarCampaignTargetCounterService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class BulkRetryScheduleSidebarCampaignTasksJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 1800;

    /**
     * @param  int[]  $campaignIds
     */
    public function __construct(
        public array $campaignIds,
        public bool $includeStuck = false,
    ) {
        $this->onQueue('bulk_retry_scheduled_sidebar_campaigns');
    }

    public static function retryableQuery(int $campaignId, bool $includeStuck = false): Builder
    {
        $query = ScheduleSidebarCampaignTask::query()
            ->where('schedule_sidebar_campaign_id', $campaignId)
            ->where(function ($q) {
                $q->where('is_converted_live', false)->orWhereNull('is_converted_live');
            });

        if ($includeStuck) {
            return $query->whereIn('status', ['queued', 'failed', 'publishing']);
        }

        return $query->where('status', 'failed');
    }

    /**
     * Failed, stuck publishing, or queued rows whose slot day is already due.
     * Future Waiting rows and successful published rows are left out.
     * Slot day matches ApplyConvertedSidebarScheduleJob: original_schedule_at, then schedule_at.
     */
    public static function convertedRemainingQuery(int $campaignId): Builder
    {
        $today = now()->toDateString();

        return ScheduleSidebarCampaignTask::query()
            ->where('schedule_sidebar_campaign_id', $campaignId)
            ->where('is_converted_live', true)
            ->where(function (Builder $query) use ($today) {
                $query->where('conversion_phase', 'failed')
                    ->orWhere('status', 'failed')
                    ->orWhere('status', 'publishing')
                    ->orWhere(function (Builder $due) use ($today) {
                        $due->where('status', 'queued')
                            ->where(function (Builder $slot) use ($today) {
                                $slot->where(function (Builder $missing) {
                                    $missing->whereNull('original_schedule_at')
                                        ->whereNull('schedule_at');
                                })->orWhere(function (Builder $original) use ($today) {
                                    $original->whereNotNull('original_schedule_at')
                                        ->whereDate('original_schedule_at', '<=', $today);
                                })->orWhere(function (Builder $fallback) use ($today) {
                                    $fallback->whereNull('original_schedule_at')
                                        ->whereDate('schedule_at', '<=', $today);
                                });
                            });
                    });
            })
            ->where(function (Builder $query) {
                $query->where('status', '!=', 'success')
                    ->orWhereNull('conversion_phase')
                    ->orWhereNotIn('conversion_phase', ['published', 'scheduled_publish']);
            });
    }

    public function handle(ScheduleSidebarCampaignTargetCounterService $counters): void
    {
        $totalRetried = 0;
        $skipped = 0;

        foreach ($this->campaignIds as $campaignId) {
            $campaign = ScheduleSidebarCampaign::find($campaignId);

            if (! $campaign) {
                Log::warning('BulkRetryScheduleSidebarCampaignTasksJob: Campaign not found', ['campaign_id' => $campaignId]);
                $skipped++;

                continue;
            }

            if (in_array($campaign->status ?? '', ['paused', 'cancelled'], true)) {
                Log::info('BulkRetryScheduleSidebarCampaignTasksJob: Skipping paused/cancelled campaign', ['campaign_id' => $campaignId]);
                $skipped++;

                continue;
            }

            if ($this->includeStuck && filled($campaign->converted_from_sidebar_campaign_id)) {
                $totalRetried += $this->retryConvertedRemaining($campaign, $counters);

                continue;
            }

            $failedTasks = self::retryableQuery((int) $campaignId, $this->includeStuck)->get();
            if ($failedTasks->isEmpty()) {
                continue;
            }

            $failedCount = 0;

            foreach ($failedTasks as $task) {
                $generation = (int) ($task->dispatch_generation ?? 0);
                if ($this->includeStuck) {
                    $generation++;
                }

                $wasFailed = $task->status === 'failed';
                $task->update([
                    'status' => 'queued',
                    'attempt_count' => 0,
                    'last_error' => null,
                    'next_retry_at' => null,
                    'locked_at' => null,
                    'lock_token' => null,
                    'dispatch_generation' => $generation,
                ]);

                PublishScheduledSidebarBlogrollJob::dispatch($task->id, $generation)->onQueue('scheduled_sidebar_campaigns');
                $totalRetried++;
                if ($wasFailed) {
                    $failedCount++;
                }
            }

            if ($failedCount > 0) {
                $counters->accountForFailedTaskRetries($campaign, $failedCount);
            }
            $counters->syncCampaignFromTasks($campaign->fresh());
        }

        Log::info('BulkRetryScheduleSidebarCampaignTasksJob completed', [
            'campaigns_processed' => count($this->campaignIds),
            'tasks_retried' => $totalRetried,
            'campaigns_skipped' => $skipped,
        ]);
    }

    private function retryConvertedRemaining(
        ScheduleSidebarCampaign $campaign,
        ScheduleSidebarCampaignTargetCounterService $counters,
    ): int {
        $tasks = self::convertedRemainingQuery((int) $campaign->id)->get();
        if ($tasks->isEmpty()) {
            return 0;
        }

        $draftRetryIds = [];
        $failedCount = 0;

        foreach ($tasks as $task) {
            if ($task->status === 'failed') {
                $failedCount++;
            }

            $this->retryConvertedTask($task, $draftRetryIds);
        }

        if ($draftRetryIds !== []) {
            DraftConvertedLiveSidebarTasksJob::dispatch($draftRetryIds, (int) $campaign->id)
                ->onQueue(DraftConvertedLiveSidebarTasksJob::QUEUE);
        }

        if ($failedCount > 0) {
            $counters->accountForFailedTaskRetries($campaign, $failedCount);
        }
        $counters->syncCampaignFromTasks($campaign->fresh());

        return $tasks->count();
    }

    /**
     * Mirror SidebarCampaignConversionController::retryConversionTask.
     *
     * @param  list<int>  $draftRetryIds
     */
    private function retryConvertedTask(ScheduleSidebarCampaignTask $task, array &$draftRetryIds): void
    {
        if (in_array((string) $task->conversion_phase, ['pending_draft', 'failed'], true)) {
            $task->update([
                'conversion_phase' => 'pending_draft',
                'status' => 'queued',
                'remote_status' => null,
                'attempt_count' => 0,
                'last_error' => null,
                'last_conversion_error' => null,
                'next_retry_at' => null,
                'locked_at' => null,
                'lock_token' => null,
            ]);
            $draftRetryIds[] = (int) $task->id;

            return;
        }

        $task->update([
            'conversion_phase' => 'drafted',
            'status' => 'queued',
            'attempt_count' => 0,
            'last_error' => null,
            'last_conversion_error' => null,
            'next_retry_at' => null,
            'locked_at' => null,
            'lock_token' => null,
        ]);

        ApplyConvertedSidebarScheduleJob::dispatch((int) $task->id)
            ->onQueue(ApplyConvertedSidebarScheduleJob::QUEUE);
    }
}
