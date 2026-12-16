<?php

namespace Hata\Widgets;

use Hata\Contracts\HataUser;
use Hata\Models\Entry;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Contracts\View\View;

/**
 * Dashboard widget: the records edited last among the visible types. One query on `entries`, no author.
 */
class RecentChangesWidget extends Widget
{
    use VisibleContentTypes;

    protected ?string $heading = 'hata::dashboard.widgets.recent_changes.title';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 20;

    /**
     * Its own requests are refused for a user who may list no active content type (`mayViewAnyType()`).
     */
    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof HataUser && self::mayViewAnyType($user);
    }

    public function icon(): string
    {
        return 'clock';
    }

    protected function body(): View
    {
        /** @var HataUser $user */
        $user = auth()->user();
        $types = self::visibleTypesFor($user);
        $entries = $types === [] ? collect() : Entry::query()
            ->whereIn('type', array_keys($types))
            ->latest('updated_at')
            ->limit(8)
            ->get(['id', 'type', 'locale', 'title', 'status', 'updated_at']);

        return view('hata::livewire.admin.widgets.recent-changes', [
            'entries' => $entries,
            'types' => $types,
            'showLocale' => count(app(ContentLocales::class)->active()) > 1,
            'timezone' => config('hata.panel.timezone'),
        ]);
    }
}
