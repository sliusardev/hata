<?php

namespace Hata\Rules;

use Hata\Content\ContentType;
use Hata\Models\Entry;
use Hata\Support\Content\EntryPaths;
use Illuminate\Database\Eloquent\Model;

/**
 * A slug typed for a record (`PublicSlug`'s checks): not reserved or a type's base when it sits at the top of the
 * address, not taken by another record of the type and language (trashed ones count).
 */
class EntrySlug extends PublicSlug
{
    public function __construct(
        private readonly ContentType $type,
        private readonly string $locale,
        private readonly ?Entry $parent = null,
        private readonly ?Entry $ignore = null,
    ) {}

    protected function messages(): string
    {
        return 'hata::content.slug';
    }

    protected function isReserved(string $slug): bool
    {
        return app(EntryPaths::class)->isReserved($this->type, $this->locale, $this->parent, $slug);
    }

    protected function pathFor(string $slug): string
    {
        return app(EntryPaths::class)->pathFor($this->type, $this->parent, $slug);
    }

    protected function holder(string $path): ?Model
    {
        return app(EntryPaths::class)->scope($this->type, $this->locale, $this->ignore)->where('path', $path)->first(['id', 'deleted_at']);
    }
}
