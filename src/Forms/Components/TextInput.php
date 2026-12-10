<?php

namespace Hata\Forms\Components;

use Closure;
use Hata\Blocks\MenuLink;
use Hata\Forms\Components\Concerns\HasPlaceholder;
use Hata\Forms\FormPlace;

/**
 * A line of text (`TextInput::make('title')`), or with `numeric()` a number (`->integer()` for a whole one).
 */
class TextInput extends Field
{
    use HasPlaceholder;

    /**
     * What the text must be besides a line of at most 255 characters: null (anything), `email` or `url`.
     */
    public ?string $format = null;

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

    public function unique(): static
    {
        $this->isUnique = true;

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

        return ['string', 'max:255', ...match ($this->format) {
            'email' => ['email'],
            'url' => [self::webUrlRule()],
            default => [],
        }];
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

        return is_string($formValue) && trim($formValue) !== '' ? trim($formValue) : null;
    }

    public function toForm(mixed $stored): mixed
    {
        if ($this->isNumeric) {
            return is_numeric($stored) ? $stored : '';
        }

        return is_string($stored) ? $stored : '';
    }

    /**
     * The field's own rules, then `unique()`, which only a resource's field may use (it checks the resource's table).
     */
    public function problemIn(FormPlace $place): ?string
    {
        if ($this->isUnique && $place !== FormPlace::Resource) {
            return "uses unique(): only a resource's field may (it checks the resource's table). Remove unique().";
        }

        return parent::problemIn($place);
    }

    public function problemInRow(): ?string
    {
        return $this->isUnique ? 'uses unique() (only a resource\'s own field checks its table). Remove unique()' : parent::problemInRow();
    }

    public function view(): string
    {
        return $this->isNumeric ? 'number' : 'text';
    }
}
