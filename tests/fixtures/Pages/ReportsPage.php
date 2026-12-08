<?php

namespace Tests\Fixtures\Pages;

use Hata\Pages\Page;
use Hata\Resources\Tables\Column;
use Hata\Resources\Tables\Filter;
use Illuminate\Database\Eloquent\Builder;
use Tests\Fixtures\Resources\Machine;

/**
 * A site's page for the pages' tests (listed in the suite's `hata.pages`), declared as a resource is: a table of the
 * machines that have a power, with a filter of each kind it needs, drawn by the page's own view.
 */
class ReportsPage extends Page
{
    public static string $model = Machine::class;

    public function table(): array
    {
        return [
            Column::make('name')->sortable(),
            Column::make('maker.name'),
            Column::make('power')->sortable(),
            Column::make('featured')->boolean(),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::toggle('featured'),
            Filter::relation('maker'),
        ];
    }

    public function query(Builder $query): Builder
    {
        return $query->whereNotNull('power');
    }

    public function defaultSort(): array
    {
        return ['name', 'asc'];
    }
}
