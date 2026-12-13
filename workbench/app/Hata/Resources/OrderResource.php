<?php

namespace App\Hata\Resources;

use App\Models\Order;
use Hata\Forms\Components\TextInput;
use Hata\Resources\Resource;
use Hata\Tables\Columns\TextColumn;

/**
 * The orders, in the partner panel only (`App\Hata\Panels\PartnerPanelProvider`).
 */
class OrderResource extends Resource
{
    public static string $model = Order::class;

    /**
     * The menu group (a test moves it into a group the partner panel never declared).
     */
    public static string $group = 'data';

    public function navigationGroup(): string
    {
        return self::$group;
    }

    public function form(): array
    {
        return [TextInput::make('title')->required()];
    }

    public function table(): array
    {
        return [TextColumn::make('title')];
    }
}
