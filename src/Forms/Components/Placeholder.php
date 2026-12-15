<?php

namespace Hata\Forms\Components;

use Closure;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Translation\VendorTranslations;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * A block of information among a form's fields: a notice, a hint, related figures or a link. It shows either a content
 * (`Placeholder::make('stock')->content('hata_resources.machines.hints.stock')`) or a Blade view
 * (`->blade('admin.info.stock')`), which gets `$record` (the model, null on a create form) and `$context` (the form's
 * `FormContext`). The content is a translation key or a plain string (escaped), an `HtmlString` (printed as it is), or
 * a `Closure(?Model $record, ?FormContext $context)` returning either, called when the form draws (no query of its
 * own: read what the record already holds). A label set with `label()` is drawn as its heading.
 *
 * `blade()` keeps its name: `view()` is every field's getter of its input view, so a Placeholder cannot take a view
 * through it.
 *
 * It holds no value (`holdsValue()`): it has no rules and no place in the form's state, and it is never stored,
 * searched, shared, translated or copied to a translation. It cannot be in a row (a repeater) nor be a theme setting,
 * and `required()`, `rules()`, `shared()`, `searchable()` and `translatable()` refuse it. One with neither a content
 * nor a view is refused when its content type or resource registers (`ensureShowsSomething()`).
 */
class Placeholder extends Field
{
    /**
     * @var string|Htmlable|(Closure(?Model, ?FormContext): (string|Htmlable|null))|null
     */
    public string|Htmlable|Closure|null $content = null;

    public ?string $bladeView = null;

    /**
     * What the field shows: a translation key or a plain string, an `HtmlString`, or a
     * `Closure(?Model $record, ?FormContext $context)` returning either.
     *
     * @param  string|Htmlable|(Closure(?Model, ?FormContext): (string|Htmlable|null))  $content
     */
    public function content(string|Htmlable|Closure $content): static
    {
        $this->content = $content;
        $this->bladeView = null;

        return $this;
    }

    /**
     * A Blade view drawn in the field's place, given `$record` (null on a create form) and `$context`.
     */
    public function blade(string $view): static
    {
        $this->bladeView = $view;
        $this->content = null;

        return $this;
    }

    /**
     * Refuses a Placeholder given neither `content()` nor `blade()`: it would draw an empty box. Called when the
     * content type or the resource that holds it registers.
     *
     * @throws InvalidArgumentException
     */
    public function ensureShowsSomething(): static
    {
        if ($this->content === null && $this->bladeView === null) {
            throw new InvalidArgumentException("The Placeholder [{$this->name}] shows nothing: give it a content with content() or a view with blade().");
        }

        return $this;
    }

    /**
     * The content to print: a string (escaped by Blade) or an `Htmlable` (printed as it is).
     */
    public function contentFor(?Model $record = null, ?FormContext $context = null): string|Htmlable
    {
        $content = $this->content instanceof Closure ? ($this->content)($record, $context) : $this->content;

        return match (true) {
            $content instanceof Htmlable => $content,
            is_string($content) => VendorTranslations::label($content),
            default => '',
        };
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

    public function required(bool|Closure $condition = true): static
    {
        throw $this->refused('required');
    }

    public function rules(array|Closure $rules): static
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

    public function validationRules(): array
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

    public function canSitIn(RowPlace $place): bool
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
        return new InvalidArgumentException("The Placeholder [{$this->name}] only shows information and holds no value: it cannot be {$what}.");
    }
}
