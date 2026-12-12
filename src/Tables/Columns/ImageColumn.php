<?php

namespace Hata\Tables\Columns;

use Closure;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * A column of an image (`ImageColumn::make('photo_id')`): a media id, drawn as the file's thumbnail (the page's files
 * are read in one query), or an address as stored, a URL (`https://…`) or a site path (`/…`), drawn as a lazy
 * `<img>`. Without an image it draws `defaultImageUrl()`, else the `placeholder()`, else a quiet photo icon.
 *
 * By default a 40px square. `imageWidth()` and `imageHeight()` take pixels (an int) or a length (`'3rem'`, `'100%'`,
 * `'auto'`); `square()` and `circular()` give it the same width as height. In a card (`contentGrid()`) an image
 * `imageWidth('100%')` that is the card's first component spans the card's top edge to edge:
 *
 *     ImageColumn::make('screenshot')->imageWidth('100%')->imageHeight('auto')
 *         ->extraImgAttributes(['class' => 'aspect-[3/2] object-cover'])
 */
class ImageColumn extends Column
{
    protected string $format = 'image';

    public function imageWidth(string|int $width): static
    {
        $this->imageWidth = $this->length('imageWidth', $width);

        return $this;
    }

    public function imageHeight(string|int $height): static
    {
        $this->imageHeight = $this->length('imageHeight', $height);

        return $this;
    }

    /**
     * As wide as high.
     */
    public function square(bool $square = true): static
    {
        $this->square = $square;

        return $this;
    }

    /**
     * Round, as wide as high.
     */
    public function circular(bool $circular = true): static
    {
        $this->circular = $circular;

        return $this;
    }

    /**
     * The image drawn when the record has none: a URL or a site path.
     */
    public function defaultImageUrl(string $url): static
    {
        $this->defaultImageUrl = $url;

        return $this;
    }

    /**
     * Drawn when the record has no image and there is no default one: a Flux icon's name and a short text (a
     * translation key or a plain string), sized as the image. Either may be a `Closure(Model)` for one per record
     * (read from what the page already loaded).
     *
     * @param  string|Closure(Model): string  $icon
     * @param  string|(Closure(Model): ?string)|null  $text
     */
    public function placeholder(string|Closure $icon, string|Closure|null $text = null): static
    {
        $this->placeholder = [$icon, $text];

        return $this;
    }

    /**
     * More attributes of the `<img>` (`['class' => 'aspect-[3/2] object-cover', 'alt' => '…']`); a class is added to
     * Hata's own, and the placeholder takes it too. A site's classes must exist in its own CSS.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function extraImgAttributes(array $attributes): static
    {
        $this->extraImgAttributes = $attributes;

        return $this;
    }

    private function length(string $method, string|int $value): string
    {
        if (is_int($value) && $value > 0) {
            return "{$value}px";
        }

        if (is_string($value) && ($value === 'auto' || preg_match('/\A\d+(\.\d+)?(px|rem|em|ch|%)\z/', $value) === 1)) {
            return $value;
        }

        throw new InvalidArgumentException("An image column's {$method}() takes pixels or a length ('3rem', '100%', 'auto'), [{$value}] given.");
    }
}
