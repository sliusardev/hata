<?php

namespace Acme\Reviews\Widgets;

use Acme\Reviews\Models\Review;
use Hata\Widgets\StatsOverviewWidget;
use Hata\Widgets\StatsOverviewWidget\Stat;

class ReviewsCountWidget extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        return [Stat::make((string) __('acme-reviews::panel.total'), Review::query()->count())];
    }
}
