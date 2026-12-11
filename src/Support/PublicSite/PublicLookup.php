<?php

namespace Hata\Support\PublicSite;

/**
 * What a public address holds, before anything is known about the viewer (ContentRouter::lookup()): the source that
 * claimed it and the record at that path, whatever its status, or (`redirect`) the record an old path points to, or
 * the list the source shows at its bare base (`list`, with no record; its type is the source's own: a `ContentType`
 * for content). Whether the viewer may see a record is decided later, by the source's resolve(); a list is public.
 */
final readonly class PublicLookup
{
    public function __construct(
        public PublicSource $source,
        public ?PublicRecord $record,
        public bool $redirect,
        public mixed $list = null,
    ) {}

    /**
     * Whether everyone may see what the address holds: a list, or a public record.
     */
    public function isPublic(): bool
    {
        return $this->list !== null || ($this->record?->isPublic() ?? false);
    }
}
