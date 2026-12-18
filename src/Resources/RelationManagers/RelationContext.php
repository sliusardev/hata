<?php

namespace Hata\Resources\RelationManagers;

use Hata\Resources\Resource;
use Illuminate\Database\Eloquent\Model;

/**
 * Where a list is drawn when it is a relation manager's (`ListContext::$relation`): the parent record, its resource and
 * the relationship the manager lists. The list's own `resource` is then the related resource.
 */
final readonly class RelationContext
{
    public function __construct(
        public Model $owner,
        public Resource $ownerResource,
        public string $relationship,
    ) {}
}
