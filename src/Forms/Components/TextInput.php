<?php

namespace Hata\Forms\Components;

use Closure;
use Hata\Blocks\MenuLink;
use Hata\Forms\Components\Concerns\HasPlaceholder;
use Hata\Forms\FormPlace;
use InvalidArgumentException;

/**
 * A line of text (`TextInput::make('title')`), with `numeric()` a number (`->integer()` for a whole one), or with
 * `password()` a masked password.
 */
class TextInput extends Field
{
    use HasPlaceholder;

    /**
     * What the text must be besides a line of at most `$maxLength` characters: null (anything), `email` or `url`.
     */
    public ?string $format = null;

    /**
     * The most characters a text may have (`maxLength()`).
     */
    public int $maxLength = 255;

    /**
     * Whether the value is a number (`numeric()`): stored as an int or a float, drawn as a number input.
     */
    public bool $isNumeric = false;

    /**
     * Whether the number must be whole (`integer()`).
     */
    public bool $isInteger = false;

    /**
     * In a resource's form: no other record of the model may hold the same value (the record itself excepted).
     */
    public bool $isUnique = false;

    /**
     * Whether the input is a password (`password()`): masked, never filled with the stored value.
     */
    public bool $isPassword = false;

    /**
     * Whether a password input has a button that shows what was typed (`revealable()`).
     */
    public bool $isRevealable = false;

    /**
     * Whether the value is typed twice (`confirmed()`): a second input at `data.<name>_confirmation`.
     */
    public bool $isConfirmed = false;

    /**
     * The input's `autocomplete` hint (`autocomplete()`), or null: then a password input's is `new-password`, any
     * other input has none.
     */
    public ?string $autocomplete = null;

    /**
     * A password (Filament's name): a masked input (`autocomplete="new-password"`) that never shows the stored value
     * (the form starts empty), stored as typed (not trimmed; empty → null), and written only when something was typed:
     * it is `dehydrated(fn (?string $state) => filled($state))` unless a `dehydrated()` of a condition of its own was
     * called before, or one is called after, so an empty input never wipes the stored one. Hash it in the model (the `hashed` cast) or with
     * `dehydrateStateUsing()`. A resource's, a page's and an action's field only (an action's `$data` has no key for an
     * empty one).
     */
    public function password(bool $condition = true): static
    {
        $this->isPassword = $condition;

        if ($condition && $this->dehydratedCondition === true) {
            $this->dehydratedCondition = static fn (mixed $state): bool => filled($state);
        }

        return $this;
    }

    /**
     * A button in the password input that shows and hides what was typed (Filament's name).
     */
    public function revealable(bool $condition = true): static
    {
        $this->isRevealable = $condition;

        return $this;
    }

    /**
     * The value must be typed twice (Laravel's `confirmed` rule): a second input, labelled "<label> again", binds
     * `data.<name>_confirmation`, which is never stored; the error shows under the first input. A resource's and a
     * page's field only, not `translatable()`.
     */
    public function confirmed(bool $condition = true): static
    {
        $this->isConfirmed = $condition;

        return $this;
    }

    /**
     * The browser's autofill hint for the input (Filament's name, HTML's `autocomplete`): `'name'`, `'email'`,
     * `'current-password'`, `'off'`. Null (the default) leaves a password input at `new-password` and any other
     * input without one. Only drawn: it applies wherever the field does.
     */
    public function autocomplete(?string $value): static
    {
        $this->autocomplete = $value;

        return $this;
    }

    /**
     * The `autocomplete` the input is drawn with: `autocomplete()`'s, else `new-password` for a password, else none.
     */
    public function getAutocomplete(): ?string
    {
        return $this->autocomplete ?? ($this->isPassword ? 'new-password' : null);
    }

    public function unique(): static
    {
        $this->isUnique = true;

        return $this;
    }

    /**
     * The most characters the text may have (Filament's name), instead of 255: what stores it must have the room. A
     * number has no length.
     */
    public function maxLength(int $length): static
    {
        if ($length < 1) {
            throw new InvalidArgumentException("The field [{$this->name}] has maxLength({$length}): at least 1 character is needed.");
        }

        $this->maxLength = $length;

        return $this;
    }

    /**
     * The value must be an e-mail address.
     */
    public function email(): static
    {
        $this->format = 'email';

        return $this;
    }

    /**
     * The value must be a web address: `http://` or `https://` with a host, passing the links' allowlist
     * (`MenuLink::isAllowedUrl()`), so a view may print it in an `href`.
     */
    public function url(): static
    {
        $this->format = 'url';

        return $this;
    }

    /**
     * The value is a number: the `numeric` rule, stored as an int or a float (null when empty), drawn as a number
     * input.
     */
    public function numeric(): static
    {
        $this->isNumeric = true;

        return $this;
    }

    /**
     * The value is a whole number: `numeric()` with the `integer` rule.
     */
    public function integer(): static
    {
        $this->isNumeric = true;
        $this->isInteger = true;

        return $this;
    }

    protected function typeRules(): array
    {
        if ($this->isNumeric) {
            return $this->isInteger ? ['numeric', 'integer'] : ['numeric'];
        }

        return ['string', 'max:'.$this->maxLength, ...match ($this->format) {
            'email' => ['email'],
            'url' => [self::webUrlRule()],
            default => [],
        }, ...($this->isConfirmed ? ['confirmed'] : [])];
    }

    private static function webUrlRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $url = is_string($value) ? trim($value) : '';

            if (preg_match('~^https?://~i', $url) !== 1 || ! MenuLink::isAllowedUrl($url)) {
                $fail('hata::content.form.web_url_invalid')->translate();
            }
        };
    }

    public function toStorage(mixed $formValue): mixed
    {
        if ($this->isNumeric) {
            return is_numeric($formValue) ? $formValue + 0 : null;
        }

        if ($this->isPassword) {
            return is_string($formValue) && $formValue !== '' ? $formValue : null;
        }

        return is_string($formValue) && trim($formValue) !== '' ? trim($formValue) : null;
    }

    public function toForm(mixed $stored): mixed
    {
        if ($this->isNumeric) {
            return is_numeric($stored) ? $stored : '';
        }

        if ($this->isPassword) {
            return '';
        }

        return self::shownText($stored);
    }

    /**
     * The field's own rules, then `unique()`, which only a resource's field may use (it checks the resource's table).
     */
    public function problemIn(FormPlace $place): ?string
    {
        if ($this->isUnique && $place !== FormPlace::Resource) {
            return "uses unique(): only a resource's field may (it checks the resource's table). Remove unique().";
        }

        $formOnly = $place === FormPlace::Resource || $place === FormPlace::Page || $place === FormPlace::RelationManager;

        if ($this->isPassword && ! $formOnly && $place !== FormPlace::Action) {
            return "uses password(): only a resource's, a page's or an action's field may (a stored password is never shown, so only a form that keeps a value it does not write may hold one). Remove password().";
        }

        if ($this->isConfirmed && (! $formOnly || $this->isTranslatable)) {
            return $this->isTranslatable
                ? 'uses confirmed() with translatable(): a value per language has no second input. Remove one of them.'
                : "uses confirmed(): only a resource's or a page's field may (its second input lives in the form's data). Remove confirmed().";
        }

        return parent::problemIn($place);
    }

    public function problemInRow(RowPlace $place = RowPlace::Row): ?string
    {
        $item = self::itemNoun($place);

        return match (true) {
            $this->isUnique => 'uses unique() (only a resource\'s own field and the rows of a relationship() check their table). Remove unique()',
            $this->isPassword => "uses password() (a {$item} is stored as it is, so a password would be kept in plain text). Remove password()",
            $this->isConfirmed => "uses confirmed() (a {$item} has no second input). Remove confirmed()",
            default => parent::problemInRow($place),
        };
    }

    public function view(): string
    {
        return $this->isNumeric ? 'number' : 'text';
    }

    protected function hasSuffixSlot(): bool
    {
        return true;
    }
}
