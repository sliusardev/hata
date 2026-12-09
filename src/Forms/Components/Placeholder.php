<?php

namespace Hata\Fields;

use Hata\Support\Translation\VendorTranslations;
use InvalidArgumentException;

/**
 * A block of information among a form's fields: a notice, a hint, related figures or a link. It shows either a
 * translated text (`Info::make('stock')->text('hata_resources.machines.hints.stock')`) or a Blade view
 * (`->blade('admin.info.stock')`), which gets `$record` (the model, null on a create form) and `$context` (the form's
 * `FormContext`). A label set with `label()` is drawn as its heading.
 *
 * It holds no value (`holdsValue()`): it has no rules and no place in the form's state, and it is never stored,
 * searched, shared, translated or copied to a translation. It cannot be in a row (a repeater, a `HasMany`) nor be a
 * theme setting, and `required()`, `withRules()`, `shared()`, `searchable()` and `translatable()` refuse it. One with
 * neither a text nor a view is refused when its content type or resource registers (`ensureShowsSomething()`).
 */
class Info extends Field
{
    public ?string $textKey = null;

    public ?string $bladeView = null;

    /**
     * A translation key or a plain string, shown as the field's text.
     */
    public function text(string $key): static
    {
        $this->textKey = $key;
        $this->bladeView = null;

        return $this;
    }

    /**
     * A Blade view drawn in the field's place, given `$record` (null on a create form) and `$context`.
     */
    public function blade(string $view): static
    {
        $this->bladeView = $view;
        $this->textKey = null;

        return $this;
    }

    /**
     * Refuses an Info given neither `text()` nor `blade()`: it would draw an empty box. Called when the content type
     * or the resource that holds it registers.
     *
     * @throws InvalidArgumentException
     */
    public function ensureShowsSomething(): static
    {
        if ($this->textKey === null && $this->bladeView === null) {
            throw new InvalidArgumentException("The Info field [{$this->name}] shows nothing: give it a text with text() or a view with blade().");
        }

        return $this;
    }

    public function textContent(): string
    {
        return $this->textKey === null ? '' : VendorTranslations::label($this->textKey);
    }

    /**
     * The heading drawn above the information: the label set with `label()`, else none.
     */
    public function heading(): ?string
    {
        return $this->labelKey === null ? null : VendorTranslations::label($this->labelKey);
    }

    public function holdsValue(): bool
    {
        return false;
    }

    public function required(): static
    {
        throw $this->refused('required');
    }

    public function withRules(array $rules): static
    {
        throw $this->refused('given rules');
    }

    public function shared(): static
    {
        throw $this->refused('shared');
    }

    public function searchable(): static
    {
        throw $this->refused('searchable');
    }

    public function translatable(): static
    {
        throw $this->refused('translatable');
    }

    public function rules(): array
    {
        return [];
    }

    public function rulesAt(string $attribute): array
    {
        return [];
    }

    public function canBeShared(): bool
    {
        return false;
    }

    public function canBeNested(): bool
    {
        return false;
    }

    public function usableInThemeSettings(): bool
    {
        return false;
    }

    public function toStorage(mixed $formValue): mixed
    {
        return null;
    }

    public function toForm(mixed $stored): mixed
    {
        return null;
    }

    public function searchText(mixed $stored): string
    {
        return '';
    }

    public function view(): string
    {
        return 'info';
    }

    private function refused(string $what): InvalidArgumentException
    {
        return new InvalidArgumentException("The Info field [{$this->name}] only shows information and holds no value: it cannot be {$what}.");
    }
}
