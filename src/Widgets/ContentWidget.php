<?php

namespace Hata\Widgets;

use Hata\Content\ContentType;
use Hata\Contracts\HataUser;
use Hata\Enums\EntryStatus;
use Hata\Models\Entry;
use Hata\Widgets\StatsOverviewWidget\Stat;

/**
 * Dashboard widget: a stat of each visible routable content type, how many records it holds, published and drafts.
 * One grouped query on `entries`.
 */
class ContentWidget extends StatsOverviewWidget
{
    use VisibleContentTypes;

    /**
     * Whether the user may list an active routable type: the widget counts nothing else, so a user who may list only
     * block types is not shown it.
     */
    public static function mayViewAnyRoutableType(HataUser $user): bool
    {
        return array_any(self::visibleTypesFor($user), fn (ContentType $type): bool => $type->routable());
    }

    protected ?string $heading = 'hata::dashboard.widgets.content.title';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 10;

    protected static bool $reactsToFilters = false;

    /**
     * Its own requests are refused for a user who may list no active routable type (`mayViewAnyRoutableType()`).
     */
    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof HataUser && self::mayViewAnyRoutableType($user);
    }

    public function icon(): string
    {
        return 'document-text';
    }

    /**
     * A stat per visible routable type: its records, what is published and what is a draft, a link to its list.
     */
    protected function getStats(): array
    {
        // Block types have records but no pages: their counts are not the site's content.
        $types = array_filter(self::visibleTypesFor($this->user()), fn (ContentType $type): bool => $type->routable());
        $counts = $types === [] ? collect() : Entry::query()
            ->whereIn('type', array_keys($types))
            ->groupBy('type', 'status')
            ->selectRaw('type, status, count(*) as total')
            ->toBase()
            ->get()
            ->groupBy('type');

        $stats = [];
        foreach ($types as $key => $type) {
            $published = $drafts = 0;
            foreach ($counts[$key] ?? [] as $row) {
                match (EntryStatus::tryFrom((string) $row->status)) {
                    EntryStatus::Published => $published = (int) $row->total,
                    EntryStatus::Draft => $drafts = (int) $row->total,
                    null => null,
                };
            }

            $stats[] = Stat::make($type->pluralModelLabel(), $published + $drafts)
                ->icon($type->navigationIcon())
                ->description($type->supports('publication')
                    ? trans_choice('hata::dashboard.widgets.content.published_count', $published, ['count' => $published])
                        .' · '.trans_choice('hata::dashboard.widgets.content.drafts_count', $drafts, ['count' => $drafts])
                    : __('hata::dashboard.widgets.content.terms'))
                // drafts waiting to be published stand out
                ->descriptionColor($drafts > 0 ? 'warning' : null)
                ->url($type->adminListUrl());
        }

        return $stats;
    }

    private function user(): HataUser
    {
        /** @var HataUser */
        return auth()->user();
    }
}
