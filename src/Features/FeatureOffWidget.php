<?php

namespace Hata\Features;

use Hata\Actions\Action;
use Hata\Hata;
use Hata\Widgets\NoticeWidget;
use Illuminate\Support\Facades\Route;

/**
 * The notice over the admin's pages of a feature that is off: they stay open, but the site does none of it. Links to the
 * switch for who may see it.
 */
abstract class FeatureOffWidget extends NoticeWidget
{
    protected string $color = 'warning';

    /**
     * The key of the feature.
     */
    abstract protected static function feature(): string;

    /**
     * What the pages list as header widgets: this notice while the feature is off, else nothing.
     *
     * @return list<class-string<static>>
     */
    final public static function whileOff(): array
    {
        return Hata::features()->inactive(static::feature()) ? [static::class] : [];
    }

    public function getActions(): array
    {
        // a site may remove the Features page
        if (! Route::has('admin.pages.features')) {
            return [];
        }

        return [
            Action::make('features')
                ->label('hata::features.off_link')
                ->authorize('features.view')
                ->url(route('admin.pages.features')),
        ];
    }
}
