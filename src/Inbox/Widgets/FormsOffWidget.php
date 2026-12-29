<?php

namespace Hata\Inbox\Widgets;

use Hata\Features\FeatureOffWidget;

/**
 * Over the forms, messages and channels while the feature `forms` is off: the site takes no messages.
 */
final class FormsOffWidget extends FeatureOffWidget
{
    protected ?string $heading = 'hata::features.forms.off_heading';

    protected ?string $message = 'hata::features.forms.off_message';

    protected static function feature(): string
    {
        return 'forms';
    }
}
