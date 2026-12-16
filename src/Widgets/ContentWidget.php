<?php

namespace Hata\Widgets;

use Hata\Content\ContentType;
use Hata\Contracts\HataUser;
use Hata\Enums\EntryStatus;
use Hata\Models\Entry;
use Illuminate\Contracts\View\View;

/**
 * Dashboard widget: how many records each visible routable content type holds. One grouped query on `entries`.
 */
class ContentWidget extends Widget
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

    protected function body(): View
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

        $rows = [];
        foreach ($types as $key => $type) {
            $published = $drafts = 0;
            foreach ($counts[$key] ?? [] as $row) {
                match (EntryStatus::tryFrom((string) $row->status)) {
                    EntryStatus::Published => $published = (int) $row->total,
                    EntryStatus::Draft => $drafts = (int) $row->total,
                    null => null,
                };
            }
            $rows[] = [
                'label' => $type->pluralModelLabel(),
                'icon' => $type->navigationIcon(),
                'url' => $type->adminListUrl(),
                'published' => $published,
                'drafts' => $drafts,
                'total' => $published + $drafts,
                'publication' => $type->supports('publication'),
            ];
        }

        return view('hata::livewire.admin.widgets.content', ['rows' => $rows]);
    }

    private function user(): HataUser
    {
        /** @var HataUser */
        return auth()->user();
    }
}
