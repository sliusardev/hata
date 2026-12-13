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

    public function form(): array
    {
        return [TextInput::make('title')->required()];
    }

    public function table(): array
    {
        return [TextColumn::make('title')];
    }
}
