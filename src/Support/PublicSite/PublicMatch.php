<?php

namespace Hata\Support\PublicSite;

/**
 * What a public address resolved to for the viewer: a record to show (`preview` when it is not public and only an
 * editor sees it), the source's list at its bare base (`list`), or the address it has moved to (`redirectTo`). A
 * record and a list carry the source that answers them (PublicSource::respond()).
 */
final readonly class PublicMatch
{
    private function __construct(
        public ?PublicSource $source,
        public ?PublicRecord $record,
        public bool $preview,
        public ?string $redirectTo,
        public mixed $list = null,
    ) {}

    public static function record(PublicSource $source, PublicRecord $record, bool $preview = false): self
    {
        return new self($source, $record, $preview, null);
    }

    public static function redirect(string $url): self
    {
        return new self(null, null, false, $url);
    }

    public static function list(PublicSource $source, mixed $list): self
    {
        return new self($source, null, false, null, $list);
    }
}
