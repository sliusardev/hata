<?php

namespace Hata\Support\PublicSite;

/**
 * A record with a public address of its own, whatever source it comes from (a content entry, a resource's record, a
 * module's): what the router, LookUpContent and the controller need to treat every record alike.
 */
interface PublicRecord
{
    /**
     * Whether everyone may see it (published, its date come, not trashed); a record that is not public is shown only
     * as a preview, to a viewer its source allows.
     */
    public function isPublic(): bool;

    /**
     * The absolute public address of the record, in its own language unless the source can build it in `$locale`.
     */
    public function publicUrl(?string $locale = null): string;

    /**
     * The language of the record, or null for a record that is the same in every language.
     */
    public function publicLocale(): ?string;
}
