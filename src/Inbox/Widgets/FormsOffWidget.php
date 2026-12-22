<?php

namespace Hata\Inbox\Widgets;

use Hata\Actions\Action;
use Hata\Hata;
use Hata\Widgets\NoticeWidget;
use Illuminate\Support\Facades\Route;

/**
 * The notice over the forms, messages and channels while the feature `forms` is off: the pages stay open, but the site
 * takes no messages. Links to the switch for who may see it.
 */
final class FormsOffWidget extends NoticeWidget
{
    protected ?string $heading = 'hata::features.forms.off_heading';

    protected ?string $message = 'hata::features.forms.off_message';

    protected string $color = 'warning';

    /**
     * What the pages of the forms list as header widgets: this notice while forms are off, else nothing.
     *
     * @return list<class-string<self>>
     */
    public static function whileOff(): array
    {
        return Hata::features()->inactive('forms') ? [self::class] : [];
    }

    public function getActions(): array
    {
        // a site may remove the Features page
        if (! Route::has('admin.pages.features')) {
            return [];
        }

        return [
            Action::make('features')
                ->label('hata::features.forms.off_link')
                ->authorize('features.view')
                ->url(route('admin.pages.features')),
        ];
    }
}
