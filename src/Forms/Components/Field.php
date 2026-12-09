<?php

namespace Hata\Forms\Components;

use Hata\Support\Translation\VendorTranslations;
use Illuminate\Support\Facades\Lang;

/**
 * An extra field of a content type. Converts between the form value and the stored value.
 */
abstract class Field
{
    public bool $isShared = false;

    public bool $isRequired = false;

    public bool $isSearchable = false;

    public bool $isTranslatable = false;

    /**
     * Drawn in the side column of a resource's form.
     */
    public bool $isAside = false;

    public ?string $labelKey = null;

    public ?string $helperTextKey = null;

    /**
     * Rules added with `rules()`, checked after the field's own.
     *
     * @var list<mixed>
     */
    protected array $addedRules = [];

    final public function __construct(public readonly string $name) {}

    public static function make(string $name): static
    {
        return new static($name);
    }

    /**
     * A translation key for the field's label.
     */
    public function label(string $key): static
    {
        $this->labelKey = $key;

        return $this;
    }

    public function labelText(): string
    {
        if ($this->labelKey !== null) {
            return VendorTranslations::label($this->labelKey);
        }

        $siteKey = "hata_content.fields.{$this->name}";

        return Lang::has($siteKey) ? __($siteKey) : __("hata::content.fields.{$this->name}");
    }

    /**
     * A translation key for a short hint drawn under the field's label (`One number per line`).
     */
    public function helperText(string $key): static
    {
        $this->helperTextKey = $key;

        return $this;
    }

    public function getHelperText(): ?string
    {
        $text = $this->helperTextKey !== null ? __($this->helperTextKey) : null;

        return is_string($text) ? $text : null;
    }

    /**
     * Same value in every language of a record group.
     */
    public function shared(): static
    {
        $this->isShared = true;

        return $this;
    }

    /**
     * The admin list's search also finds a record by this field's value: it is kept in the record's `search_index`
     * with the title and the slug, so searching costs no more than before. Records stored earlier get it on their
     * next save, or all at once with `php artisan hata:content-reindex-search`.
     */
    public function searchable(): static
    {
        $this->isSearchable = true;

        return $this;
    }

    /**
     * What a stored value adds to the search index: text and numbers as they are, nothing for other kinds.
     */
    public function searchText(mixed $stored): string
    {
        return is_string($stored) || is_int($stored) || is_float($stored) ? (string) $stored : '';
    }

    /**
     * A value per content language, answering the current language's and falling back to the default language's.
     * For theme settings only: a content type's record is already one per language, so a content type's field that
     * calls it is a registration mistake.
     */
    public function translatable(): static
    {
        $this->isTranslatable = true;

        return $this;
    }

    public function required(): static
    {
        $this->isRequired = true;

        return $this;
    }

    /**
     * Sends the field to the side column of a resource's form (a content type's form ignores it).
     */
    public function aside(): static
    {
        $this->isAside = true;

        return $this;
    }

    /**
     * Adds validation rules, checked after the field's own (`['max:5']`, a rule object).
     *
     * @param  list<mixed>  $rules
     */
    public function rules(array $rules): static
    {
        $this->addedRules = [...$this->addedRules, ...$rules];

        return $this;
    }

    /**
     * Validation rules for the field's value: required or nullable, the kind's own, then the added ones.
     *
     * @return list<mixed>
     */
    public function validationRules(): array
    {
        return [$this->isRequired ? 'required' : 'nullable', ...$this->typeRules(), ...$this->addedRules];
    }

    /**
     * Validation rules of the value at an attribute (e.g. `fields.slides`), keyed by attribute: the field's own
     * rules, and the rules of the values inside it for a field that holds rows.
     *
     * @return array<string, list<mixed>>
     */
    public function rulesAt(string $attribute): array
    {
        return [$attribute => $this->validationRules()];
    }

    /**
     * Whether the field holds a value. One that does not (`Placeholder`) is only drawn: it has no place in the form's state
     * and is never validated, stored, searched, shared or copied to a translation; every path that reads or writes
     * values goes through the fields that hold one (`ContentType::valueFields()`, `ResourceForm::plain()`).
     */
    public function holdsValue(): bool
    {
        return true;
    }

    /**
     * Whether the field may be declared `shared()`. A field holding a list (a repeater's rows) belongs to each
     * translation, so `ContentTypes::register()` refuses it shared.
     */
    public function canBeShared(): bool
    {
        return true;
    }

    /**
     * Whether the field may be a sub-field of a repeater's rows. A field holding rows may not (one level), nor one
     * whose input binds once and would not follow its row when the rows move (rich text).
     */
    public function canBeNested(): bool
    {
        return true;
    }

    /**
     * Whether the field reads a relation of a resource's model (`Select::relationship()`, `Repeater::relationship()`),
     * so only a resource's form can hold it: a content type, a theme's settings and a repeater's rows refuse it.
     */
    public function onlyInResources(): bool
    {
        return false;
    }

    /**
     * Whether a theme may declare the field among its settings. The theme settings page validates a field with
     * `validationRules()` and has no row actions or record picker, so a field holding rows or links may not be one;
     * `ThemeRepository` marks a manifest declaring it broken.
     */
    public function usableInThemeSettings(): bool
    {
        return true;
    }

    /**
     * Whether the field holds links (`Link`, `MenuItems`, or a repeater with a link in its rows), so the form mounts
     * the record picker and loads the linked records' titles.
     */
    public function holdsLinks(): bool
    {
        return false;
    }

    /**
     * The groups of the records a value (stored or form) links to, so the form loads their titles in one query.
     *
     * @return list<int>
     */
    public function linkGroups(mixed $value): array
    {
        return [];
    }

    /**
     * @return list<mixed>
     */
    protected function typeRules(): array
    {
        return [];
    }

    public function toStorage(mixed $formValue): mixed
    {
        return $formValue;
    }

    public function toForm(mixed $stored): mixed
    {
        return $stored;
    }

    /**
     * The Blade view that renders the input: the name of one of Hata's partials under
     * `partials.admin.content.fields`, or a view of the site or a namespace (`admin.fields.rating`,
     * `shop::fields.price`).
     */
    abstract public function view(): string;

    /**
     * The full name of the input's view: `view()` as it is when it has a namespace or a dot, else Hata's partial.
     */
    public function viewName(): string
    {
        $view = $this->view();

        return str_contains($view, '::') || str_contains($view, '.') ? $view : 'hata::partials.admin.content.fields.'.$view;
    }

    /**
     * Media ids a stored value refers to.
     *
     * @return list<int>
     */
    public function mediaIds(mixed $stored): array
    {
        return [];
    }

    /**
     * Whether the field refers to media files, so its usages are recorded.
     */
    public function holdsMedia(): bool
    {
        return false;
    }

    /**
     * The stored value without a media file that is being deleted.
     */
    public function withoutMedia(mixed $stored, int $mediaId): mixed
    {
        return $stored;
    }
}
