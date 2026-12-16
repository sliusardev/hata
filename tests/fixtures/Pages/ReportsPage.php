<?php

namespace Tests\Fixtures\Pages;

use Hata\Pages\Page;
use Hata\Tables\Columns\IconColumn;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Filters\Filter;
use Hata\Tables\Filters\SelectFilter;
use Hata\Tables\Filters\TernaryFilter;
use Illuminate\Database\Eloquent\Builder;
use Tests\Fixtures\Resources\Machine;

/**
 * A site's page for the pages' tests (listed in the suite's `hata.pages`), declared as a resource is: a table of the
 * machines that have a power, with a filter of each kind it needs, drawn by the page's own view.
 */
class ReportsPage extends Page
{
    public static string $model = Machine::class;

    /**
     * The empty state a test gives the page (heading, description, icon); null for Hata's. A test resets it.
     *
     * @var array{0: ?string, 1: ?string, 2: ?string}|null
     */
    public static ?array $emptyState = null;

    public function emptyStateHeading(): ?string
    {
        return self::$emptyState[0] ?? null;
    }

    public function emptyStateDescription(): ?string
    {
        return self::$emptyState[1] ?? null;
    }

    public function emptyStateIcon(): ?string
    {
        return self::$emptyState[2] ?? null;
    }

    public function table(): array
    {
        return [
            TextColumn::make('name')->sortable(),
            TextColumn::make('maker.name'),
            TextColumn::make('power')->sortable(),
            IconColumn::make('featured')->boolean(),
        ];
    }

    public function filters(): array
    {
        return [
            TernaryFilter::make('featured'),
            SelectFilter::make('maker')->relationship('maker', 'name'),
        ];
    }

    public function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereNotNull('power');
    }

    public function defaultSort(): array
    {
        return ['name', 'asc'];
    }
}
