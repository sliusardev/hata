<?php

namespace Hata\Widgets;

use Hata\Contracts\HataUser;
use Hata\Models\Entry;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\ContentLocales;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Columns\ViewColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Dashboard widget: a table of the 8 records edited last among the types the user may list, each linked to its edit
 * page; the title after its type's icon, the type, the language on a site with several, the status and when it was
 * edited. One query on `entries`, no author.
 */
class RecentChangesWidget extends TableWidget
{
    use VisibleContentTypes;

    /**
     * How many records it lists.
     */
    public const int LIMIT = 8;

    public static string $model = Entry::class;

    protected ?string $heading = 'hata::dashboard.widgets.recent_changes.title';

    protected static ?int $sort = 20;

    protected static bool $reactsToFilters = false;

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

    public function table(): array
    {
        $label = fn (string $column): string => "hata::dashboard.widgets.recent_changes.columns.{$column}";
        $views = 'hata::partials.admin.widgets.recent-changes.';

        return [
            ViewColumn::make('title')->view($views.'title')->label($label('title')),
            TextColumn::make('type')
                ->label($label('type'))
                ->formatStateUsing(fn (string $state): ?string => app(ContentTypes::class)->find($state)?->modelLabel())
                ->visibleFrom('md'),
            new TableColumn(
                'locale',
                $label('locale'),
                fn (Model $record): string => mb_strtoupper((string) $record->getAttribute('locale')),
                visibleIn: fn (): bool => count(app(ContentLocales::class)->active()) > 1,
                visibleFrom: 'lg',
                class: 'text-xs font-medium text-zinc-500 dark:text-zinc-400',
            ),
            ViewColumn::make('status')->view($views.'status')->label($label('status')),
            new TableColumn('updated_at', $label('updated_at'), $views.'edited', align: 'end'),
        ];
    }

    /**
     * The visible types' records, the latest few, with the attributes the columns read.
     *
     * @return Builder<Model>
     */
    public function getEloquentQuery(): Builder
    {
        /** @var HataUser $user */
        $user = auth()->user();

        return parent::getEloquentQuery()
            ->whereIn('type', array_keys(self::visibleTypesFor($user)))
            ->select(['id', 'type', 'locale', 'title', 'status', 'updated_at'])
            ->limit(self::LIMIT);
    }

    public function defaultSort(): array
    {
        return ['updated_at', 'desc'];
    }

    public function perPage(): int|false
    {
        return false;
    }

    public function getRecordUrl(Model $record): ?string
    {
        return $record instanceof Entry ? $record->editUrl() : null;
    }

    public function emptyStateHeading(): string
    {
        return 'hata::dashboard.widgets.recent_changes.empty.heading';
    }

    public function emptyStateDescription(): string
    {
        return 'hata::dashboard.widgets.recent_changes.empty.description';
    }

    public function emptyStateIcon(): string
    {
        return 'clock';
    }
}
