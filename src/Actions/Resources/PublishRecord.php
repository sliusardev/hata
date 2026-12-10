<?php

namespace Hata\Actions\Resources;

use Hata\Enums\EntryStatus;

/**
 * Hata's row and bulk `publish` of a publishing resource's list (`SetRecordStatus`): live at once, dated now when it
 * had no date or one still ahead.
 */
final class PublishRecord extends SetRecordStatus
{
    protected ?EntryStatus $listStatus = EntryStatus::Published;
}
