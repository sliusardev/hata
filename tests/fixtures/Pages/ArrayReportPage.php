<?php

namespace Tests\Fixtures\Pages;

use Hata\Pages\Page;
use Hata\Tables\Columns\IconColumn;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Filters\DateFilter;
use Hata\Tables\Filters\SelectFilter;
use Hata\Tables\Filters\TernaryFilter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * A page whose table shows records from an array (as a theme list or an external API would give them), for the array
 * records' tests: five rows in an order that is not alphabetical, one without a name, two with the same stars. A test
 * may set `$rows`, `$paginator` and `$perPage` (the suite resets them).
 */
class ArrayReportPage extends Page
{
    public static string $model = ArrayReportRecord::class;

    /**
     * @var array<string, array<string, mixed>>
     */
    public static array $rows = [];

    /**
     * @var LengthAwarePaginator<array-key, array<string, mixed>>|null
     */
    public static ?LengthAwarePaginator $paginator = null;

    public static int $perPageCount = 25;

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function defaultRows(): array
    {
        return [
            'cedar' => ['name' => 'Cedar', 'stars' => '3', 'released' => '2026-03-01', 'featured' => true, 'kind' => 'theme'],
            'aurora' => ['name' => 'Aurora', 'stars' => '5', 'released' => '2025-06-15', 'featured' => false, 'kind' => 'theme'],
            'ember' => ['name' => 'Ember', 'stars' => '5', 'released' => null, 'featured' => true, 'kind' => 'plugin'],
            'birch' => ['name' => 'Birch', 'stars' => '1', 'released' => '2024-01-10', 'featured' => false, 'kind' => 'plugin'],
            'dune' => ['name' => null, 'stars' => '2', 'released' => '2026-11-30', 'featured' => false, 'kind' => 'theme'],
        ];
    }

    public function title(): string
    {
        return 'Array report';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function table(): array
    {
        return [
            TextColumn::make('name')->sortable(),
            TextColumn::make('stars')->sortable(),
            TextColumn::make('released')->date(),
            IconColumn::make('featured')->boolean(),
        ];
    }

    public function filters(): array
    {
        return [
            SelectFilter::make('kind')->options(['theme' => 'Theme', 'plugin' => 'Plugin']),
            TernaryFilter::make('featured'),
            DateFilter::make('released'),
        ];
    }

    public function records(): array|LengthAwarePaginator
    {
        return static::$paginator ?? static::$rows;
    }

    public function perPage(): int
    {
        return static::$perPageCount;
    }
}
