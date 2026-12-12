<?php

namespace Hata\Support\Admin\Forms;

use Hata\Content\ContentType;
use Hata\Contracts\HataUser;
use Hata\Resources\Resource;

/**
 * What a form card is told about the form it is drawn in: its target (`content.posts`, `resources.users`, `profile`,
 * `register`, `resources.machines`), the content type (null outside the entry form), the signed-in actor (null for
 * a guest on registration), whether the form creates a record, the resource of a resource's form (null
 * elsewhere) and the record's language on the entry form (null on the forms that have none).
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
    ) {}

    public function isCreate(): bool
    {
        return $this->creating;
    }
}
