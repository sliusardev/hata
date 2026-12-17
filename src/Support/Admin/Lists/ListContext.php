<?php

namespace Hata\Support\Admin\Lists;

use Hata\Content\ContentType;
use Hata\Resources\RelationManagers\RelationContext;
use Hata\Resources\Resource;

/**
 * What a list extension is told about the list it is drawn for: its target (`resources.users`, `content.posts`,
 * `content.@blocks`, `resources.machines`), the content type (null for users, a resource, and a list of several
 * types: the Blocks list), the content types whose records the list holds in its current view (one for a content
 * type's list, the block types the Blocks list shows, none for users and a resource), the open tab's key (`all`,
 * `trash`, a site's `vip`, …) and whether that tab is a trash (`$trash`, `Tab::trash()`, whatever its key), the
 * resource of a resource's list (null elsewhere; a relation manager's related resource), the one language the list
 * shows (`$locale`, a code of the site; null for every language, or a list without languages) and, on a relation
 * manager's list (`relations.<resource key>.<relationship>`), the parent record, its resource and the relationship
 * (`$relation`; null on every other list).
 */
final readonly class ListContext
{
    /**
     * @var list<ContentType>
     */
    public array $types;

    /**
     * @param  list<ContentType>  $types  Left empty, the list holds `$type` alone (or nothing typed).
     */
    public function __construct(
        public string $target,
        public ?ContentType $type,
        public string $tab = 'all',
        array $types = [],
        public ?Resource $resource = null,
        public ?string $locale = null,
        public bool $trash = false,
        public ?RelationContext $relation = null,
    ) {
        $this->types = $types === [] && $type !== null ? [$type] : $types;
    }

    /**
     * Whether the open tab is a trash (`Tab::trash()`).
     */
    public function isTrash(): bool
    {
        return $this->trash;
    }

    public function isTaxonomy(): bool
    {
        return $this->type?->isTaxonomy() ?? false;
    }

    /**
     * Whether at least one of the listed types has the form part (`publication`, `author`, `image`, …): a column of
     * that part has something to show.
     */
    public function supports(string $part): bool
    {
        return array_any($this->types, fn (ContentType $type): bool => $type->supports($part));
    }
}
