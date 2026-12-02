<?php

namespace App\Services;

use App\Data\BillingResult;
use App\Models\Admin\BillingCampaignType;
use App\Models\Admin\Campaign;
use App\Models\Admin\Domain;
use App\Models\Admin\HiddenLinksCampaign;
use App\Models\Admin\LocalClient;
use App\Models\Admin\LocalClientBillLine;
use App\Models\Admin\LocalClientDomainCategoryPrice;
use App\Models\Admin\LocalClientRateListPrice;
use App\Models\Admin\ScheduleCampaign;
use App\Models\Admin\ScheduleSidebarCampaign;
use App\Models\Admin\SidebarCampaign;
use App\Support\BillableCampaignRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class LocalClientBillingService
{
    public function resolveBillingType(string $campaignKind, bool $isSticky = false): BillingCampaignType
    {
        if ($isSticky) {
            return BillingCampaignType::Sticky;
        }

        return match ($campaignKind) {
            'post', 'schedule_post' => BillingCampaignType::Post,
            'sidebar', 'schedule_sidebar' => BillingCampaignType::Sidebar,
            'hidden_links' => BillingCampaignType::HiddenLinks,
            'sticky' => BillingCampaignType::Sticky,
            default => throw ValidationException::withMessages([
                'local_client_id' => "Unsupported campaign kind for billing: {$campaignKind}",
            ]),
        };
    }

    /**
     * @param  list<int>  $domainIds
     */
    public function calculate(LocalClient $client, BillingCampaignType $type, array $domainIds): BillingResult
    {
        $domainIds = array_values(array_unique(array_map('intval', $domainIds)));

        if ($domainIds === []) {
            throw ValidationException::withMessages([
                'local_client_id' => 'At least one domain is required for billing.',
            ]);
        }

        $domains = Domain::query()
            ->with('domainCategory:id,name')
            ->whereIn('id', $domainIds)
            ->get()
            ->keyBy('id');

        if ($domains->count() !== count($domainIds)) {
            throw ValidationException::withMessages([
                'campaigns_domains' => 'One or more selected domains could not be found.',
            ]);
        }

        $categoryIds = $domains->pluck('domain_category_id')->unique()->filter()->values();

        $prices = $this->priceRowsForClient($client, $categoryIds);

        $lines = [];
        $total = 0.0;

        foreach ($domainIds as $domainId) {
            /** @var Domain $domain */
            $domain = $domains->get($domainId);
            $categoryId = (int) $domain->domain_category_id;
            $categoryName = $domain->domainCategory?->name ?? 'Unknown';

            $priceRow = $prices->get($categoryId);
            $unitPrice = $priceRow?->priceForType($type);

            if ($unitPrice === null || $unitPrice === '') {
                throw ValidationException::withMessages([
                    'local_client_id' => sprintf(
                        'Client "%s" has no %s price for domain category "%s".',
                        $client->name,
                        $type->label(),
                        $categoryName
                    ),
                ]);
            }

            $unit = round((float) $unitPrice, 2);
            $total += $unit;

            $lines[] = [
                'domain_id' => $domainId,
                'domain_name' => $domain->name ?? (string) $domainId,
                'category_id' => $categoryId,
                'category_name' => $categoryName,
                'billing_campaign_type' => $type->value,
                'unit_price' => number_format($unit, 2, '.', ''),
                'line_total' => number_format($unit, 2, '.', ''),
            ];
        }

        return new BillingResult(
            billingType: $type,
            total: number_format($total, 2, '.', ''),
            lines: $lines,
        );
    }

    public function applyToCampaign(Model $campaign, BillingResult $result, LocalClient $client, string $currency): void
    {
        $currency = strtoupper($currency);
        $snapshot = $result->toSnapshot($currency);

        $campaign->forceFill([
            'local_client_id' => $client->id,
            'billing_total' => $result->total,
            'billing_amount_paid' => null,
            'billing_currency' => $currency,
            'billing_snapshot' => $snapshot,
            'billing_payment_status' => 'unpaid',
            'billing_paid_at' => null,
            'billing_paid_by_admin_id' => null,
            'billing_payment_note' => null,
        ])->save();

        $now = now();
        $billLines = collect($result->lines)->map(function (array $line) use ($client, $currency, $campaign, $now) {
            return [
                'local_client_id' => $client->id,
                'domain_id' => $line['domain_id'],
                'domain_category_id' => $line['category_id'],
                'billing_campaign_type' => $line['billing_campaign_type'],
                'unit_price' => $line['unit_price'],
                'line_total' => $line['line_total'],
                'currency' => $currency,
                'billable_type' => $campaign::class,
                'billable_id' => $campaign->id,
                'campaign_no' => $campaign->campaign_no ?? null,
                'snapshot' => json_encode($line),
                'created_at' => $now,
            ];
        })->all();

        if ($billLines !== []) {
            LocalClientBillLine::insert($billLines);
        }
    }

    /**
     * @param  list<int>  $domainIds
     */
    public function applyIfRequested(
        Model $campaign,
        ?int $localClientId,
        string $campaignKind,
        array $domainIds,
        bool $isSticky = false,
        ?string $currencyOverride = null,
    ): void {
        if (! $localClientId) {
            return;
        }

        $client = LocalClient::query()
            ->where('id', $localClientId)
            ->where('is_active', true)
            ->firstOrFail();

        $type = $this->resolveBillingType($campaignKind, $isSticky);
        $currency = strtoupper($currencyOverride ?: $client->default_currency);
        $result = $this->calculate($client, $type, $domainIds);

        DB::transaction(fn () => $this->applyToCampaign($campaign, $result, $client, $currency));

        app(LocalClientPaymentService::class)->applyUnallocatedInstallments($client);
        $campaign->refresh();
    }

    /**
     * @param  list<int>  $domainIds
     */
    public function applyFromRequest(
        Request $request,
        Model $campaign,
        array $domainIds,
        string $campaignKind,
        bool $isSticky = false,
    ): void {
        if (! $request->filled('local_client_id')) {
            return;
        }

        $domainIds = array_values(array_unique(array_filter(array_map('intval', $domainIds))));

        if ($domainIds === []) {
            throw ValidationException::withMessages([
                'local_client_id' => 'Selected client requires valid domains for billing. Resolve manual domains before submitting.',
            ]);
        }

        $this->applyIfRequested(
            $campaign,
            (int) $request->input('local_client_id'),
            $campaignKind,
            $domainIds,
            $isSticky,
            $request->input('billing_currency'),
        );

        $campaign->refresh();

        if (! $campaign->local_client_id || empty($campaign->billing_snapshot)) {
            throw ValidationException::withMessages([
                'local_client_id' => 'Client billing could not be applied to this campaign.',
            ]);
        }
    }

    public function clearFromCampaign(Model $campaign): void
    {
        LocalClientBillLine::query()
            ->where('billable_type', $campaign::class)
            ->where('billable_id', $campaign->getKey())
            ->delete();

        $campaign->forceFill([
            'local_client_id' => null,
            'billing_total' => null,
            'billing_amount_paid' => null,
            'billing_currency' => null,
            'billing_snapshot' => null,
            'billing_payment_status' => 'unpaid',
            'billing_paid_at' => null,
            'billing_paid_by_admin_id' => null,
            'billing_payment_note' => null,
        ])->save();
    }

    /**
     * Amount still owed when an unpaid campaign has a previously-paid credit.
     */
    public static function balanceDue(float|string|null $billingTotal, float|string|null $amountPaid, ?string $paymentStatus): float
    {
        $total = round((float) ($billingTotal ?? 0), 2);

        if (($paymentStatus ?? 'unpaid') === 'paid') {
            return 0.0;
        }

        if ($amountPaid === null || $amountPaid === '') {
            return $total;
        }

        return max(0.0, round($total - (float) $amountPaid, 2));
    }

    /**
     * Whether the client should see Already paid / Due now on the report.
     */
    public static function hasBalanceCredit(float|string|null $amountPaid, ?string $paymentStatus): bool
    {
        if (($paymentStatus ?? 'unpaid') === 'paid') {
            return false;
        }

        return $amountPaid !== null && $amountPaid !== '' && (float) $amountPaid > 0;
    }

    /**
     * @return list<int>
     */
    public function domainIdsForCampaign(Model $campaign): array
    {
        $ids = match (true) {
            $campaign instanceof Campaign => $campaign->campaignDomains()->pluck('domain_id'),
            $campaign instanceof SidebarCampaign,
            $campaign instanceof HiddenLinksCampaign,
            $campaign instanceof ScheduleCampaign,
            $campaign instanceof ScheduleSidebarCampaign => $campaign->domains()->pluck('domain_id'),
            default => throw ValidationException::withMessages([
                'local_client_id' => 'Unsupported campaign type for client billing.',
            ]),
        };

        return array_values(array_unique(array_filter(array_map('intval', $ids->all()))));
    }

    /**
     * Recalculate billing after a domain replace.
     * No-op when no client is attached. A paid or semi-paid campaign keeps the amount
     * already collected and becomes semi paid when the new total is higher.
     */
    public function syncUnpaidCampaignBilling(Model $campaign): void
    {
        $campaign->refresh();

        $clientId = $campaign->local_client_id ? (int) $campaign->local_client_id : null;
        if (! $clientId) {
            return;
        }

        $this->syncClientOnCampaign(
            $campaign,
            $clientId,
            $campaign->billing_currency,
        );
    }

    /**
     * Recalculate client billing after a campaign row delete has committed.
     * Billing failures are logged and do not propagate to the delete.
     */
    public function syncBillingAfterRowDelete(?Model $campaign): void
    {
        if ($campaign === null) {
            return;
        }

        try {
            $fresh = $campaign->fresh();
            if ($fresh === null || ! $fresh->getAttribute('local_client_id') || blank($fresh->getAttribute('billing_snapshot'))) {
                return;
            }

            if ($this->domainIdsForCampaign($fresh) === []) {
                $status = (string) ($fresh->getAttribute('billing_payment_status') ?? '');
                if (! in_array($status, ['paid', 'semi_paid'], true)) {
                    $this->clearUnpaidEmptyBilling($fresh);
                }

                return;
            }

            $this->syncUnpaidCampaignBilling($fresh);
        } catch (\Throwable $exception) {
            Log::warning('Client billing could not be synced after a campaign row was deleted.', [
                'campaign_type' => $campaign::class,
                'campaign_id' => $campaign->getKey(),
                'message' => $exception->getMessage(),
            ]);
        }
    }

    private function clearUnpaidEmptyBilling(Model $campaign): void
    {
        if (Schema::hasTable('local_client_bill_lines')) {
            LocalClientBillLine::query()
                ->where('billable_type', $campaign::class)
                ->where('billable_id', $campaign->getKey())
                ->delete();
        }

        $campaign->forceFill([
            'billing_total' => null,
            'billing_amount_paid' => null,
            'billing_currency' => null,
            'billing_snapshot' => null,
            'billing_payment_status' => null,
            'billing_paid_at' => null,
            'billing_paid_by_admin_id' => null,
            'billing_payment_note' => null,
        ])->save();
    }

    public static function paymentStatusLabel(?string $status): string
    {
        return match ($status) {
            'paid' => 'Paid',
            'semi_paid' => 'Semi paid',
            default => 'Unpaid',
        };
    }

    public static function paymentStatusClass(?string $status): string
    {
        return match ($status) {
            'paid' => 'paid',
            'semi_paid' => 'semi-paid',
            default => 'unpaid',
        };
    }

    /**
     * Attach, change, or remove client billing on an existing campaign (edit flow).
     * Empty $localClientId clears billing. Otherwise recalculates snapshot from campaign domains.
     */
    public function syncClientOnCampaign(
        Model $campaign,
        ?int $localClientId,
        ?string $currencyOverride = null,
    ): void {
        DB::transaction(function () use ($campaign, $localClientId, $currencyOverride) {
            $campaign->refresh();

            $previousClientId = $campaign->local_client_id ? (int) $campaign->local_client_id : null;
            $collected = $this->collectedAmount($campaign);
            $preserveCollected = $collected !== null
                && $localClientId
                && $previousClientId === (int) $localClientId;
            $paidAt = $campaign->billing_paid_at;
            $paidBy = $campaign->billing_paid_by_admin_id;

            $this->clearFromCampaign($campaign);

            if (! $localClientId) {
                return;
            }

            $client = LocalClient::query()
                ->where('id', $localClientId)
                ->where('is_active', true)
                ->first();

            if (! $client) {
                throw ValidationException::withMessages([
                    'local_client_id' => 'Selected client is invalid or inactive.',
                ]);
            }

            $domainIds = $this->domainIdsForCampaign($campaign);

            if ($domainIds === []) {
                throw ValidationException::withMessages([
                    'local_client_id' => 'This campaign has no domains to bill.',
                ]);
            }

            $type = BillableCampaignRegistry::billingTypeForModel($campaign);
            $currency = strtoupper($currencyOverride ?: $client->default_currency);
            $result = $this->calculate($client, $type, $domainIds);
            $this->applyToCampaign($campaign, $result, $client, $currency);

            if ($preserveCollected) {
                $newTotal = round((float) $campaign->billing_total, 2);
                $alreadyPaid = round((float) $collected, 2);

                if ($newTotal > $alreadyPaid) {
                    $campaign->forceFill([
                        'billing_amount_paid' => number_format($alreadyPaid, 2, '.', ''),
                        'billing_payment_status' => 'semi_paid',
                        'billing_paid_at' => $paidAt,
                        'billing_paid_by_admin_id' => $paidBy,
                    ])->save();
                } else {
                    $campaign->forceFill([
                        'billing_amount_paid' => null,
                        'billing_payment_status' => 'paid',
                        'billing_paid_at' => $paidAt ?? now(),
                        'billing_paid_by_admin_id' => $paidBy,
                    ])->save();

                    $surplusCents = LocalClientPaymentService::toCents($alreadyPaid) - LocalClientPaymentService::toCents($newTotal);
                    if ($surplusCents > 0) {
                        app(LocalClientPaymentService::class)->reallocateInstallmentSurplus(
                            $campaign->fresh(),
                            $surplusCents,
                        );
                    }
                }
            }

            app(LocalClientPaymentService::class)->applyUnallocatedInstallments($client);
            $campaign->refresh();
        });
    }

    /**
     * Money already collected. A fully paid campaign has collected its current total.
     * A semi-paid campaign has collected billing_amount_paid, not the latest total.
     */
    private function collectedAmount(Model $campaign): ?string
    {
        $status = $campaign->billing_payment_status ?? 'unpaid';

        if ($status === 'paid') {
            $total = $campaign->billing_total;
            if ($total === null || $total === '' || (float) $total <= 0) {
                return null;
            }

            return number_format((float) $total, 2, '.', '');
        }

        if (in_array($status, ['semi_paid', 'unpaid'], true)) {
            $paid = $campaign->billing_amount_paid;
            if ($paid === null || $paid === '' || (float) $paid <= 0) {
                return null;
            }

            return number_format((float) $paid, 2, '.', '');
        }

        return null;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, int|string>  $categoryIds
     * @return \Illuminate\Support\Collection<int, LocalClientDomainCategoryPrice|LocalClientRateListPrice>
     */
    private function priceRowsForClient(LocalClient $client, $categoryIds)
    {
        if ($client->rate_list_id) {
            return LocalClientRateListPrice::query()
                ->where('rate_list_id', $client->rate_list_id)
                ->when($categoryIds->isNotEmpty(), fn ($query) => $query->whereIn('domain_category_id', $categoryIds))
                ->get()
                ->keyBy('domain_category_id');
        }

        return LocalClientDomainCategoryPrice::query()
            ->where('local_client_id', $client->id)
            ->when($categoryIds->isNotEmpty(), fn ($query) => $query->whereIn('domain_category_id', $categoryIds))
            ->get()
            ->keyBy('domain_category_id');
    }
}
