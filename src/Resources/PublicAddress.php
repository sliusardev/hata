<?php

namespace Hata\Resources;

use Closure;
use Hata\Support\Localization\LanguageCatalog;
use Illuminate\Support\Traits\Macroable;

/**
 * How a resource's records are addressed on the public site, returned by `Resource::publicAddress()`: flat at a base
 * (`base('dealers')` → `/dealers/<slug>`), a tree in itself (`->nestedIn('parent')` → `/<base>/<parent…>/<slug>`), or
 * under another resource's records, sharing its base (`under(CategoryResource::class, 'category')` →
 * `/<category's base>/<category's path>/<slug>`). A base is one slug per language (`base(['en' => 'catalog', 'uk' =>
 * 'kataloh'])`, or one string for every language, or a callback that gives it per language); a language missing from the
 * array, or one the callback answers null for, has no pages. A base of `''`
 * puts the records at the site's root (`root()`, or `''` for a language in the array: `/<slug>`), one address space
 * shared by every root owner of the language, whatever its table (content's pages among them). An `under()` address has
 * no base of its own: `Resources` resolves it to the parent's.
 *
 * Immutable: every method returns a new address. Checked when the resource registers (`Resources::register()`).
 */
final class PublicAddress
{
    use Macroable;

    /**
     * @param  string|array<string, string>|(Closure(string): ?string)|null  $base
     * @param  class-string<\Hata\Resources\Resource>|null  $parentResource
     * @param  list<string>  $fields
     */
    private function __construct(
        private readonly string|array|Closure|null $base = null,
        private readonly ?string $parentResource = null,
        private readonly ?string $parentRelation = null,
        private readonly ?string $treeRelation = null,
        private readonly array $fields = [],
        private readonly ?string $description = null,
        private readonly ?string $image = null,
    ) {}

    /**
     * A callback base's answers, by language (baseFor()).
     *
     * @var array<string, ?string>
     */
    private array $resolved = [];

    /**
     * Records at their own base: one slug for every language, `locale => slug`, or a callback that gives the base in a
     * language (null: no pages there; `''`: the root), asked once per language when an address first needs it, so
     * building the address costs nothing per language (content's types: `ContentType::base()`). A resource with a
     * callback base has it asked for every catalogue language when it registers (the bases' checks); a content type's
     * is not (its checks are content's).
     *
     * @param  string|array<string, string>|(Closure(string): ?string)  $base
     */
    public static function base(string|array|Closure $base): self
    {
        return new self(base: $base);
    }

    /**
     * Records at the site's root in every language (`/<slug>`, a tree with `nestedIn()`): a base of `''`. The root is
     * one address space: a path there is held once across every root owner, and the first segment of a root record
     * may not be a reserved name nor any public base of the language.
     */
    public static function root(): self
    {
        return new self(base: '');
    }

    /**
     * Whether the records sit at the site's root in the language (a base of `''`). In memory.
     */
    public function isRootIn(string $locale): bool
    {
        return $this->baseFor($locale) === '';
    }

    /**
     * Records filed under the records of another resource (through `$relation`, a `BelongsTo` to its model), at
     * their parent's address and sharing its base.
     *
     * @param  class-string<\Hata\Resources\Resource>  $resourceClass
     */
    public static function under(string $resourceClass, string $relation): self
    {
        return new self(parentResource: $resourceClass, parentRelation: $relation);
    }

    /**
     * Records in a tree of their own, through `$relation`, a `BelongsTo` to the same model: a record without a
     * parent is a root.
     */
    public function nestedIn(string $relation): self
    {
        return $this->with(['treeRelation' => $relation]);
    }

    /**
     * The form's fields a record's page prints (`fields`), in this order; none unless named, since an admin form
     * may hold internal ones.
     *
     * @param  list<string>  $names
     */
    public function fields(array $names): self
    {
        return $this->with(['fields' => $names]);
    }

    /**
     * The column that gives the head's description.
     */
    public function description(string $column): self
    {
        return $this->with(['description' => $column]);
    }

    /**
     * The media column that gives the head's image and the list's picture.
     */
    public function image(string $mediaColumn): self
    {
        return $this->with(['image' => $mediaColumn]);
    }

    /**
     * The base in the language (`''` at the root), or null: an `under()` address has none of its own, and a language
     * missing from the array has no pages.
     */
    public function baseFor(string $locale): ?string
    {
        if ($this->base instanceof Closure) {
            return array_key_exists($locale, $this->resolved) ? $this->resolved[$locale] : $this->resolved[$locale] = ($this->base)($locale);
        }

        return is_array($this->base) ? ($this->base[$locale] ?? null) : $this->base;
    }

    /**
     * The base as declared: one slug, `locale => slug` (a callback's answers over every language of the catalogue,
     * those with a base), or null for an `under()` address.
     *
     * @return array<string, string>|string|null
     */
    public function bases(): array|string|null
    {
        if (! $this->base instanceof Closure) {
            return $this->base;
        }

        $bases = [];

        foreach (app(LanguageCatalog::class)->codes() as $locale) {
            $base = $this->baseFor($locale);

            if ($base !== null) {
                $bases[$locale] = $base;
            }
        }

        return $bases;
    }

    /**
     * @return class-string<\Hata\Resources\Resource>|null
     */
    public function parentResource(): ?string
    {
        return $this->parentResource;
    }

    public function parentRelation(): ?string
    {
        return $this->parentRelation;
    }

    public function treeRelation(): ?string
    {
        return $this->treeRelation;
    }

    /**
     * @return list<string>
     */
    public function publicFields(): array
    {
        return $this->fields;
    }

    public function descriptionColumn(): ?string
    {
        return $this->description;
    }

    public function imageColumn(): ?string
    {
        return $this->image;
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function with(array $changes): self
    {
        $values = get_object_vars($this);
        unset($values['resolved']);

        return new self(...[...$values, ...$changes]);
    }
}
