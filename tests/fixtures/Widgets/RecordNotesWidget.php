<?php

namespace Tests\Fixtures\Widgets;

use App\Models\Order;
use Hata\Tables\Columns\TextColumn;
use Hata\Widgets\TableWidget;

/**
 * Test-only table widget on an edit page: its column reads the record the widget was given (`$this->record`).
 */
class RecordNotesWidget extends TableWidget
{
    public static string $model = Order::class;

    public function table(): array
    {
        return [
            TextColumn::make('title')->formatStateUsing(fn (string $state): string => $state.'@record-'.($this->record?->getKey() ?? 'none')),
        ];
    }
}
