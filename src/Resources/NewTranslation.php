<?php

namespace Hata\Resources;

use Illuminate\Database\Eloquent\Model;

/**
 * What `SaveRecord` needs to create a record of a translatable resource: its language and, for a translation of an
 * existing record, that record (`$source`), whose group the new one joins. Without a source the record starts a group
 * of its own.
 */
final readonly class NewTranslation
{
    public function __construct(public string $locale, public ?Model $source = null) {}
}
