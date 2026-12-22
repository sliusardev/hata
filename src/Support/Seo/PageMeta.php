<?php

namespace Hata\Support\Seo;

use Hata\Models\Media;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Media\MediaAcceptance;
use JsonException;

/**
 * What the head of one public page says about it (title, description, canonical address, share image, type,
 * noindex, structured data). Scoped to the request: controllers fill it, the head prints it, and each value falls back to the site's.
 */
class PageMeta
{
    public const array IMAGE_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp'];

    private const int DESCRIPTION_LENGTH = 160;

    private ?string $title = null;

    private ?string $ogTitle = null;

    private ?string $description = null;

    private ?string $canonical = null;

    private ?Media $image = null;

    private string $type = 'website';

    private bool $noindex = false;

    private bool $trackers = true;

    /**
     * The JSON-LD blocks by their key.
     *
     * @var array<string, array<array-key, mixed>>
     */
    private array $schemas = [];

    private ?Media $siteImage = null;

    private bool $siteImageLoaded = false;

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function title(): string
    {
        return $this->title ?? SiteName::current();
    }

    public function setOgTitle(?string $title): static
    {
        $this->ogTitle = $title;

        return $this;
    }

    public function ogTitle(): string
    {
        return $this->ogTitle ?? $this->title();
    }

    public function setDescription(?string $text): static
    {
        $this->description = self::normalizeDescription($text);

        return $this;
    }

    public function description(): ?string
    {
        if ($this->description !== null) {
            return $this->description;
        }

        $site = config('hata.seo.description');
        $code = app(ContentLocales::class)->current()->code;

        return is_array($site) && is_string($site[$code] ?? null)
            ? self::normalizeDescription($site[$code])
            : null;
    }

    public function setCanonical(?string $url): static
    {
        $this->canonical = $url;

        return $this;
    }

    public function canonical(): ?string
    {
        return $this->noindex ? null : $this->canonical;
    }

    public function setImage(?Media $media): static
    {
        $this->image = $media;

        return $this;
    }

    public function image(): ?Media
    {
        if ($this->image !== null && self::isShareable($this->image)) {
            return $this->image;
        }

        if (! $this->siteImageLoaded) {
            $this->siteImageLoaded = true;
            $id = config('hata.seo.image');
            $media = is_numeric($id) ? Media::query()->find((int) $id) : null;
            $this->siteImage = $media !== null && self::isShareable($media) ? $media : null;
        }

        return $this->siteImage;
    }

    /**
     * @param  'website'|'article'  $type
     */
    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function type(): string
    {
        return $this->type;
    }

    public function setNoindex(bool $noindex = true): static
    {
        $this->noindex = $noindex;

        return $this;
    }

    public function isNoindex(): bool
    {
        return $this->noindex;
    }

    /**
     * Leaves the page out of the site's analytics: no tracker loads and no banner asks (a preview, an error page).
     */
    public function withoutTrackers(): static
    {
        $this->trackers = false;

        return $this;
    }

    public function hasTrackers(): bool
    {
        return $this->trackers;
    }

    /**
     * Describes the page to search engines: a block of JSON-LD (schema.org) under a key, `['@type' => 'Product', …]`.
     * The same key again replaces the block, null removes it. Say only what the visitor sees on the page. Empty values
     * (null, '', an empty list, a nested node with nothing but its type) are left out, and so is a block without a type
     * or with nothing besides it.
     *
     * @param  array<array-key, mixed>|null  $data
     */
    public function schema(string $key, ?array $data): static
    {
        $data = $data === null ? null : self::withoutBlanks($data);

        if ($data === null || ! isset($data['@type'])) {
            unset($this->schemas[$key]);
        } else {
            $this->schemas[$key] = $data;
        }

        return $this;
    }

    /**
     * @return array<string, array<array-key, mixed>>
     */
    public function schemas(): array
    {
        return $this->schemas;
    }

    /**
     * The blocks as the head prints them, one `@graph`; null without any and on a page kept out of search results.
     * `<` and `>` are escaped, so a text holding `</script>` cannot leave the element.
     */
    public function schemaJson(): ?string
    {
        if ($this->noindex || $this->schemas === []) {
            return null;
        }

        try {
            return json_encode(
                ['@context' => 'https://schema.org', '@graph' => array_values($this->schemas)],
                JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR,
            );
        } catch (JsonException $e) {
            // a value JSON has no word for (NAN): the page still opens, and the log says why it describes nothing
            report($e);

            return null;
        }
    }

    /**
     * Put back what a copy taken earlier (`clone`) held, e.g. after a theme view changed the head and then failed.
     */
    public function restore(self $snapshot): void
    {
        foreach (get_object_vars($snapshot) as $property => $value) {
            $this->{$property} = $value;
        }
    }

    /**
     * Plain text of at most 160 characters: tags stripped, entities decoded, whitespace collapsed, cut on a word
     * boundary with an ellipsis. Null when nothing is left.
     */
    public static function normalizeDescription(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $plain = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain = trim((string) preg_replace('/\s+/u', ' ', $plain));

        if ($plain === '') {
            return null;
        }

        if (mb_strlen($plain) <= self::DESCRIPTION_LENGTH) {
            return $plain;
        }

        $head = mb_substr($plain, 0, self::DESCRIPTION_LENGTH - 1);
        $space = mb_strrpos($head, ' ');

        if ($space !== false) {
            $head = mb_substr($head, 0, $space);
        }

        return rtrim($head).'…';
    }

    public static function isShareable(Media $media): bool
    {
        return (new MediaAcceptance('image', self::IMAGE_EXTENSIONS))->allows($media);
    }

    /**
     * The array without its empty values, all the way down; null when only its type is left.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>|null
     */
    private static function withoutBlanks(array $data): ?array
    {
        $kept = [];

        foreach ($data as $key => $value) {
            $value = is_array($value) ? self::withoutBlanks($value) : $value;

            if ($value !== null && $value !== '') {
                $kept[$key] = $value;
            }
        }

        if (array_is_list($data)) {
            return $kept === [] ? null : array_values($kept);
        }

        return array_diff_key($kept, ['@type' => true]) === [] ? null : $kept;
    }
}
