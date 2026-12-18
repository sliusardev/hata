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
 * saved record of a resource's form (null on a new record and elsewhere), a new translation's source (null
 * elsewhere), and the attributes the form may not set (`fixed`: the foreign key, or the morph pair, that ties a record
 * created or edited from a relation manager to its parent), whose fields are left out of the form.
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
        /** @var list<string> */
        public array $fixed = [],
    ) {}

    public function isCreate(): bool
    {
        return $this->creating;
    }
}
