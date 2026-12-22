<?php

namespace Hata\Content\Types;

use Hata\Content\ContentType;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Gallery;

class PostsType extends ContentType
{
    public function translationPrefix(): string
    {
        return 'hata::';
    }

    public function key(): string
    {
        return 'posts';
    }

    public function navigationIcon(): string
    {
        return 'newspaper';
    }

    public function hierarchical(): bool
    {
        return false;
    }

    /**
     * The first segment of the public address. Return another slug for a language to translate it
     * (`$locale === 'uk' ? 'blog' : 'news'`).
     */
    public function base(string $locale): ?string
    {
        return 'posts';
    }

    public function schemaType(): ?string
    {
        return 'BlogPosting';
    }

    /**
     * The type's extra fields, from `Hata\Forms\Components` (`TextInput::make('subtitle')`); `->shared()`
     * keeps one value for every language. Each label is `hata_content.fields.<name>` in the language files.
     *
     * @return list<Field>
     */
    public function fields(): array
    {
        return [
            // Images of the post, shown under its text. One gallery per language, as the photos can differ.
            Gallery::make('gallery'),
        ];
    }
}
