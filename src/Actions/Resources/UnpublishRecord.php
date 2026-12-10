<?php

namespace Hata\Actions\Resources;

use Hata\Enums\EntryStatus;

/**
 * Hata's row and bulk `unpublish` of a publishing resource's list (`SetRecordStatus`): back to a draft, its date kept.
 */
final class UnpublishRecord extends SetRecordStatus
{
    protected ?EntryStatus $listStatus = EntryStatus::Draft;
}
