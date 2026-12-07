<?php

namespace Hata\Support\Admin\Forms;

use Hata\Contracts\AdminUser;
use Hata\Resources\Resource;
use Hata\Support\Content\ContentType;

/**
 * What a form card is told about the form it is drawn in: its target (`content.posts`, `users`, `profile`,
 * `register`, `resources.machines`), the content type (null outside the entry form), the signed-in actor (null for
 * a guest on registration), whether the form creates a record and the resource of a resource's form (null
 * elsewhere).
 */
final readonly class FormContext
{
    public function __construct(
        public string $target,
        public ?ContentType $type,
        public ?AdminUser $actor,
        public bool $creating,
        public ?Resource $resource = null,
    ) {}

    public function isCreate(): bool
    {
        return $this->creating;
    }
}
