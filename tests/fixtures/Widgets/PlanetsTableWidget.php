<?php

namespace Tests\Fixtures\Widgets;

use Hata\Tables\Columns\TextColumn;
use Hata\Widgets\TableWidget;

/**
 * Test-only table widget of records that are not rows (`records()`), with its own empty state.
 */
class PlanetsTableWidget extends TableWidget
{
    /**
     * @var array<string, array<string, mixed>>
     */
    public static array $rows = [];

    public function table(): array
    {
        return [TextColumn::make('name')->label('Planet-Name'), TextColumn::make('moons')->label('Moons')];
    }

    public function records(): array
    {
        return self::$rows;
    }

    public function emptyStateHeading(): ?string
    {
        return 'No-Planets-Heading';
    }

    public function emptyStateDescription(): ?string
    {
        return 'No-Planets-Text';
    }

    public function emptyStateIcon(): ?string
    {
        return 'globe-alt';
    }
}
