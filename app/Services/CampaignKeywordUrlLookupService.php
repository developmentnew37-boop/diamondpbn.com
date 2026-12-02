<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\Admin\Campaign;
use App\Models\Admin\CampaignArticle;
use App\Models\Admin\HiddenLinksCampaignLinks;
use App\Models\Admin\ScheduleCampaign;
use App\Models\Admin\ScheduleCampaignArticle;
use App\Models\Admin\ScheduleSidebarCampaignLink;
use App\Models\Admin\SidebarCampaignLink;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;

class CampaignKeywordUrlLookupService
{
    /**
     * @var array<int, array{
     *     link_model: class-string<Model>,
     *     url_column: string,
     *     keyword_column: string,
     *     campaign_relation: string,
     *     type: string,
     *     report_route: string,
     *     manage_route: string,
     *     edit_route: string,
     *     sticky_type?: string
     * }>
     */
    private const SOURCES = [
        [
            'link_model' => CampaignArticle::class,
            'url_column' => 'url',
            'keyword_column' => 'keyword',
            'campaign_relation' => 'campaign',
            'type' => 'PBN Post',
            'sticky_type' => 'Sticky PBN Post',
            'report_route' => 'admin.campaign.report',
            'manage_route' => 'admin.campaign.show',
            'edit_route' => 'admin.campaign.edit',
        ],
        [
            'link_model' => SidebarCampaignLink::class,
            'url_column' => 'target_url',
            'keyword_column' => 'anchor_keyword',
            'campaign_relation' => 'campaign',
            'type' => 'Sidebar Campaign',
            'report_route' => 'admin.sidebar.campaign.report',
            'manage_route' => 'admin.sidebar.campaign.show',
            'edit_route' => 'admin.sidebar.campaign.edit',
        ],
        [
            'link_model' => HiddenLinksCampaignLinks::class,
            'url_column' => 'target_url',
            'keyword_column' => 'anchor_keyword',
            'campaign_relation' => 'campaign',
            'type' => 'Hidden Links Campaign',
            'report_route' => 'admin.hidden.link.campaign.report',
            'manage_route' => 'admin.hidden.link.campaign.show',
            'edit_route' => 'admin.hidden.link.campaign.edit',
        ],
        [
            'link_model' => ScheduleCampaignArticle::class,
            'url_column' => 'url',
            'keyword_column' => 'keyword',
            'campaign_relation' => 'campaign',
            'type' => 'Scheduled PBN Post',
            'sticky_type' => 'Scheduled Sticky PBN Post',
            'report_route' => 'admin.schedule.campaign.report',
            'manage_route' => 'admin.schedule.campaign.show',
            'edit_route' => 'admin.schedule.campaign.edit',
        ],
        [
            'link_model' => ScheduleSidebarCampaignLink::class,
            'url_column' => 'target_url',
            'keyword_column' => 'anchor_keyword',
            'campaign_relation' => 'campaign',
            'type' => 'Scheduled Sidebar Campaign',
            'report_route' => 'admin.schedule.sidebar.campaign.report',
            'manage_route' => 'admin.schedule.sidebar.campaign.show',
            'edit_route' => 'admin.schedule.sidebar.campaign.edit',
        ],
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public function search(string $input, Admin $admin): array
    {
        $input = trim($input);

        if ($input === '') {
            return [];
        }

        $results = [];

        foreach (self::SOURCES as $source) {
            $results = array_merge($results, $this->searchSource($source, $input, $admin));
        }

        usort($results, function (array $left, array $right) {
            $leftTime = $left['created_at']?->getTimestamp() ?? 0;
            $rightTime = $right['created_at']?->getTimestamp() ?? 0;

            return $rightTime <=> $leftTime;
        });

        return $results;
    }

    public function searchByKeyword(string $keyword, Admin $admin, int $page = 1, int $perPage = 50): LengthAwarePaginator
    {
        $keyword = trim($keyword);
        $page = max(1, $page);
        $perPage = max(1, $perPage);

        if (mb_strlen($keyword) < 3) {
            return $this->paginateMatches([], $keyword, $page, $perPage);
        }

        $matches = [];
        $ownerNames = [];

        foreach (self::SOURCES as $source) {
            $matches = array_merge($matches, $this->searchSourceByKeyword($source, $keyword, $admin, $ownerNames));
        }

        usort($matches, function (array $left, array $right): int {
            $leftTime = $left['created_at']?->getTimestamp() ?? 0;
            $rightTime = $right['created_at']?->getTimestamp() ?? 0;

            if ($leftTime !== $rightTime) {
                return $rightTime <=> $leftTime;
            }

            return $right['campaign_id'] <=> $left['campaign_id'];
        });

        return $this->paginateMatches($matches, $keyword, $page, $perPage);
    }

    /**
     * @param  array<string, mixed>  $source
     * @param  array<int, string>  $ownerNames
     * @return list<array<string, mixed>>
     */
    private function searchSourceByKeyword(array $source, string $keyword, Admin $admin, array &$ownerNames): array
    {
        /** @var class-string<Model> $linkModel */
        $linkModel = $source['link_model'];
        $keywordColumn = $source['keyword_column'];
        $campaignRelation = $source['campaign_relation'];
        $seen = [];
        $matches = [];

        $linkModel::query()
            ->whereNotNull($keywordColumn)
            ->where($keywordColumn, '!=', '')
            ->where(function (Builder $query) use ($keywordColumn, $keyword) {
                $driver = $query->getConnection()->getDriverName();

                foreach ($this->keywordLikePatterns($keyword, $driver) as $pattern) {
                    $query->orWhere($keywordColumn, 'like', $pattern);
                }
            })
            ->whereHas($campaignRelation, function (Builder $query) use ($admin) {
                if (! $admin->isSuperAdmin()) {
                    $query->where('admin_id', $admin->getKey());
                }
            })
            ->with([$campaignRelation])
            ->chunkById(200, function ($rows) use ($source, $keyword, $keywordColumn, $campaignRelation, $admin, &$ownerNames, &$seen, &$matches) {
                foreach ($rows as $row) {
                    $stored = (string) ($row->{$keywordColumn} ?? '');

                    if (! $this->storedKeywordMatches($stored, $keyword)) {
                        continue;
                    }

                    $campaign = $row->{$campaignRelation};

                    if (! $campaign instanceof Model) {
                        continue;
                    }

                    $dedupeKey = $source['type'].'|'.(string) $campaign->getKey();

                    if (isset($seen[$dedupeKey])) {
                        continue;
                    }

                    $seen[$dedupeKey] = true;
                    $matches[] = $this->presentCampaign(
                        $campaign,
                        $source,
                        $admin,
                        null,
                        $this->displayKeyword($stored),
                        $ownerNames
                    );
                }
            });

        return $matches;
    }

    /**
     * @param  list<array<string, mixed>>  $matches
     */
    private function paginateMatches(array $matches, string $keyword, int $page, int $perPage): LengthAwarePaginator
    {
        $total = count($matches);
        $offset = ($page - 1) * $perPage;

        return (new Paginator(
            array_values(array_slice($matches, $offset, $perPage)),
            $total,
            $perPage,
            $page,
            [
                'path' => route('admin.reports.find-campaign'),
                'pageName' => 'page',
            ]
        ))->appends(['keyword' => $keyword]);
    }

    /**
     * @param  array<string, mixed>  $source
     * @return list<array<string, mixed>>
     */
    private function searchSource(array $source, string $input, Admin $admin): array
    {
        /** @var class-string<Model> $linkModel */
        $linkModel = $source['link_model'];
        $urlColumn = $source['url_column'];
        $keywordColumn = $source['keyword_column'];
        $campaignRelation = $source['campaign_relation'];

        $likeNeedles = $this->likeNeedles($input);

        if ($likeNeedles === []) {
            return [];
        }

        $rows = $linkModel::query()
            ->whereNotNull($urlColumn)
            ->where($urlColumn, '!=', '')
            ->where(function (Builder $query) use ($urlColumn, $likeNeedles) {
                foreach ($likeNeedles as $needle) {
                    $query->orWhere($urlColumn, 'like', '%'.$needle.'%');
                }
            })
            ->whereHas($campaignRelation, function (Builder $query) use ($admin) {
                if (! $admin->isSuperAdmin()) {
                    $query->where('admin_id', $admin->getKey());
                }
            })
            ->with([$campaignRelation])
            ->limit(250)
            ->get();

        $seen = [];
        $matches = [];
        $ownerNames = [];

        foreach ($rows as $row) {
            $stored = (string) ($row->{$urlColumn} ?? '');

            if (! $this->storedValueContainsUrl($stored, $input)) {
                continue;
            }

            $campaign = $row->{$campaignRelation};

            if (! $campaign instanceof Model) {
                continue;
            }

            $dedupeKey = $source['type'].'|'.(string) $campaign->getKey();

            if (isset($seen[$dedupeKey])) {
                continue;
            }

            $seen[$dedupeKey] = true;

            $matches[] = $this->presentCampaign(
                $campaign,
                $source,
                $admin,
                $this->firstMatchingStoredUrl($stored, $input),
                $this->displayKeyword((string) ($row->{$keywordColumn} ?? '')),
                $ownerNames
            );
        }

        return $matches;
    }

    /**
     * @param  array<string, mixed>  $source
     */
    private function resolveCampaignTypeLabel(Model $campaign, array $source): string
    {
        if ($campaign instanceof Campaign && (bool) $campaign->is_sticky_campaign) {
            return (string) ($source['sticky_type'] ?? $source['type']);
        }

        if ($campaign instanceof ScheduleCampaign && (bool) $campaign->is_sticky_campaign) {
            return (string) ($source['sticky_type'] ?? $source['type']);
        }

        return (string) $source['type'];
    }

    /**
     * @param  array<string, mixed>  $source
     * @param  array<int, string>  $ownerNames
     * @return array<string, mixed>
     */
    private function presentCampaign(
        Model $campaign,
        array $source,
        Admin $admin,
        ?string $matchedUrl,
        ?string $keyword,
        array &$ownerNames
    ): array {
        $ownerId = (int) ($campaign->admin_id ?? 0);

        if (! array_key_exists($ownerId, $ownerNames)) {
            $ownerNames[$ownerId] = Admin::query()->find($ownerId)?->name ?? 'Unknown';
        }

        $token = (string) ($campaign->report_token ?? '');

        return [
            'type' => $this->resolveCampaignTypeLabel($campaign, $source),
            'campaign_id' => (int) $campaign->getKey(),
            'campaign_no' => (string) $campaign->campaign_no,
            'status' => (string) $campaign->status,
            'created_at' => $campaign->created_at,
            'owner' => $ownerNames[$ownerId],
            'total_targets' => (int) ($campaign->total_targets ?? 0),
            'completed_targets' => (int) ($campaign->completed_targets ?? 0),
            'failed_targets' => (int) ($campaign->failed_targets ?? 0),
            'matched_url' => $matchedUrl,
            'keyword' => $keyword,
            'manage_url' => route($source['manage_route'], $campaign->getKey()),
            'bulk_edit_url' => route($source['edit_route'], $campaign->getKey()),
            'report_url' => $token !== ''
                ? route($source['report_route'], [
                    'campaign_no' => $campaign->campaign_no,
                    'token' => $token,
                ])
                : null,
            'bulk_replace_url' => app(CampaignBulkReplaceUrlResolver::class)->resolveUrl($campaign, $admin),
            ...app(CampaignDestructiveActionResolver::class)->resolve($campaign),
        ];
    }

    /**
     * @return list<string>
     */
    private function keywordLikePatterns(string $search, string $driver): array
    {
        $trimmed = trim($search);
        $patterns = [
            $this->likePattern($trimmed, $driver),
        ];

        $jsonEscaped = str_replace(['\\', '"'], ['\\\\', '\\"'], $trimmed);

        if ($jsonEscaped !== $trimmed) {
            $patterns[] = $this->likePattern($jsonEscaped, $driver);
        }

        $tokens = $this->wordTokens($search);

        if (count($tokens) > 1) {
            $escapedTokens = array_map(
                fn (string $token) => $this->escapeLikeToken($token, $driver),
                $tokens
            );
            $patterns[] = '%'.implode('%', $escapedTokens).'%';
        }

        return array_values(array_unique($patterns));
    }

    private function likePattern(string $needle, string $driver): string
    {
        return '%'.$this->escapeLikeToken($needle, $driver).'%';
    }

    private function escapeLikeToken(string $value, string $driver): string
    {
        $escaped = addcslashes($value, '%_');

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $escaped = addcslashes($escaped, '\\');
        }

        return $escaped;
    }

    private function storedKeywordMatches(string $stored, string $search): bool
    {
        foreach ($this->expandStoredKeywords($stored) as $keyword) {
            if ($this->keywordTextMatches($keyword, $search)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function expandStoredKeywords(string $stored): array
    {
        $stored = trim($stored);

        if ($stored === '') {
            return [];
        }

        $decoded = json_decode($stored, true);

        if (is_array($decoded)) {
            return collect($decoded)
                ->filter(fn ($value) => is_string($value) && trim($value) !== '')
                ->map(fn (string $value) => trim($value))
                ->values()
                ->all();
        }

        return [$stored];
    }

    private function keywordTextMatches(string $keyword, string $search): bool
    {
        $keyword = trim($keyword);
        $search = trim($search);

        if ($keyword === '' || $search === '') {
            return false;
        }

        if ($this->usesUnspacedScript($search)) {
            return mb_stripos($keyword, $search, 0, 'UTF-8') !== false;
        }

        $searchTokens = $this->wordTokens($search);
        $keywordTokens = $this->wordTokens($keyword);

        if ($searchTokens === [] || count($searchTokens) > count($keywordTokens)) {
            return false;
        }

        $width = count($searchTokens);
        $last = count($keywordTokens) - $width;

        for ($offset = 0; $offset <= $last; $offset++) {
            if (array_slice($keywordTokens, $offset, $width) === $searchTokens) {
                return true;
            }
        }

        return false;
    }

    private function usesUnspacedScript(string $search): bool
    {
        return preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}\p{Thai}]/u', $search) === 1;
    }

    /**
     * @return list<string>
     */
    private function wordTokens(string $value): array
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        $parts = preg_split('/[^\p{L}\p{N}]+/u', $value, -1, PREG_SPLIT_NO_EMPTY);

        return $parts === false ? [] : array_values($parts);
    }

    /**
     * @return list<string>
     */
    private function likeNeedles(string $input): array
    {
        $trimmed = trim($input);
        $withoutScheme = $this->stripScheme($trimmed);

        $candidates = [
            $trimmed,
            $withoutScheme,
            str_replace('/', '\/', $trimmed),
            str_replace('/', '\/', $withoutScheme),
        ];

        $needles = [];

        foreach ($candidates as $candidate) {
            $escaped = $this->escapeLike($candidate);

            if ($escaped !== '') {
                $needles[] = $escaped;
            }
        }

        $needles = array_values(array_unique($needles));

        $hostNeedle = $this->hostLikeNeedle($trimmed);

        if ($hostNeedle !== null) {
            $needles[] = $hostNeedle;
        }

        $needles = array_values(array_unique($needles));

        return array_values(array_filter($needles, fn (string $needle) => mb_strlen($needle) >= 3));
    }

    private function hostLikeNeedle(string $input): ?string
    {
        $comparable = $this->comparableUrl($input);

        if ($comparable === '') {
            return null;
        }

        $host = explode('/', $comparable, 2)[0];

        if ($host === '') {
            return null;
        }

        return $this->escapeLike($host);
    }

    private function storedValueContainsUrl(string $stored, string $search): bool
    {
        $searchComparable = $this->comparableUrl($search);

        if ($searchComparable === '') {
            return false;
        }

        foreach ($this->expandStoredUrls($stored) as $storedUrl) {
            if ($this->comparableUrl($storedUrl) === $searchComparable) {
                return true;
            }
        }

        return false;
    }

    private function firstMatchingStoredUrl(string $stored, string $search): string
    {
        $searchComparable = $this->comparableUrl($search);

        foreach ($this->expandStoredUrls($stored) as $storedUrl) {
            if ($this->comparableUrl($storedUrl) === $searchComparable) {
                return trim($storedUrl);
            }
        }

        return trim($stored);
    }

    /**
     * @return list<string>
     */
    private function expandStoredUrls(string $stored): array
    {
        $stored = trim($stored);

        if ($stored === '') {
            return [];
        }

        $decoded = json_decode($stored, true);

        if (is_array($decoded)) {
            return collect($decoded)
                ->filter(fn ($value) => is_string($value) && trim($value) !== '')
                ->map(fn (string $value) => trim($value))
                ->values()
                ->all();
        }

        return [$stored];
    }

    private function comparableUrl(string $url): string
    {
        $url = strtolower(trim($url));
        $url = rtrim($url, '/');
        $url = preg_replace('#^https?://#', '', $url) ?? $url;
        $url = preg_replace('#^www\.#', '', $url) ?? $url;

        return $url;
    }

    private function stripScheme(string $url): string
    {
        return preg_replace('#^https?://#i', '', $url) ?? $url;
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }

    private function displayKeyword(string $keyword): ?string
    {
        $keyword = trim($keyword);

        if ($keyword === '') {
            return null;
        }

        $decoded = json_decode($keyword, true);

        if (is_array($decoded)) {
            $parts = collect($decoded)
                ->filter(fn ($value) => is_string($value) && trim($value) !== '')
                ->map(fn (string $value) => trim($value))
                ->values()
                ->all();

            return $parts === [] ? null : implode(', ', $parts);
        }

        return $keyword;
    }
}
