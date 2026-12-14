<?php

namespace Hata\Support\Admin\Forms;

use Hata\Content\ContentType;
use Hata\Contracts\HataUser;
use Hata\Resources\Resource;
use Illuminate\Database\Eloquent\Model;

/**
 * What a form card is told about the form it is drawn in: its target (`content.posts`, `resources.users`, `profile`,
 * `register`, `resources.machines`), the content type (null outside a content type's form), the signed-in actor (null
 * for a guest on registration), whether the form creates a record, the resource of a resource's form (null
 * elsewhere), the record's language on a translatable resource's form (null on the forms that have none) and the
 * saved record of a resource's form (null on a new record and elsewhere), and a new translation's source (null
 * elsewhere).
 */
final readonly class FormContext
{
    public function __construct(
        public string $target,
        public ?ContentType $type,
        public ?HataUser $actor,
        public bool $creating,
        public ?Resource $resource = null,
        public ?string $locale = null,
        public ?Model $record = null,
        public ?Model $source = null,
    ) {}

    public function isCreate(): bool
    {
        return $this->creating;
    }
}
