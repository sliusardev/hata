<?php

namespace Acme\Reviews\Pages;

use Acme\Reviews\Models\Review;
use Hata\Pages\Page;
use Hata\Tables\Columns\TextColumn;

class ReviewsReportPage extends Page
{
    public function translationPrefix(): string
    {
        return 'acme-reviews::';
    }

    public function navigationGroup(): string
    {
        return 'reviews';
    }

    public function table(): array
    {
        return [TextColumn::make('rating'), TextColumn::make('total')];
    }

    public function records(): array
    {
        return Review::query()->selectRaw('rating, count(*) as total')->groupBy('rating')->orderBy('rating')->get()
            ->mapWithKeys(fn (Review $row): array => ["rating-{$row->rating}" => ['rating' => $row->rating, 'total' => (int) $row->getAttribute('total')]])
            ->all();
    }
}
