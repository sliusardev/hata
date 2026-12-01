<?php

namespace Hata\Livewire\Admin\Widgets;

use Hata\Contracts\AdminUser;
use Hata\Enums\EntryStatus;
use Hata\Livewire\Admin\Widget;
use Hata\Models\Entry;
use Hata\Support\Content\ContentType;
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
    public static function mayViewAnyRoutableType(AdminUser $user): bool
    {
        return array_any(self::visibleTypesFor($user), fn (ContentType $type): bool => $type->routable());
    }

    public function title(): string
    {
        return __('hata::dashboard.widgets.content.title');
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
            ->get()
            ->groupBy('type');

        $rows = [];
        foreach ($types as $key => $type) {
            $published = $drafts = 0;
            foreach ($counts[$key] ?? [] as $row) {
                match ($row->status) {
                    EntryStatus::Published => $published = (int) $row->total,
                    EntryStatus::Draft => $drafts = (int) $row->total,
                    default => null,
                };
            }
            $rows[] = [
                'label' => $type->pluralLabel(),
                'icon' => $type->icon(),
                'url' => route('admin.content.index', $key),
                'published' => $published,
                'drafts' => $drafts,
                'total' => $published + $drafts,
                'publication' => $type->supports('publication'),
            ];
        }

        return view('hata::livewire.admin.widgets.content', ['rows' => $rows]);
    }

    private function user(): AdminUser
    {
        /** @var AdminUser */
        return auth()->user();
    }
}
