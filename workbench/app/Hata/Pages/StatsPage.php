<?php

namespace App\Hata\Pages;

use Hata\Pages\Page;
use Hata\Tables\Columns\TextColumn;

/**
 * A page of the partner panel only, open to every user of the panel.
 */
class StatsPage extends Page
{
    public function title(): string
    {
        return 'Partner stats';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function table(): array
    {
        return [TextColumn::make('name')];
    }

    public function records(): array
    {
        return ['orders' => ['name' => 'Orders this month']];
    }
}
