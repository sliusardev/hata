<?php

namespace Hata\Support\Content\Fields;

use Closure;
use Hata\Blocks\MenuLink;

class Text extends Field
{
    /**
     * What the text must be besides a line of at most 255 characters: null (anything), `email` or `url`.
     */
    public ?string $format = null;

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

    protected function typeRules(): array
    {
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
        return is_string($formValue) && trim($formValue) !== '' ? trim($formValue) : null;
    }

    public function toForm(mixed $stored): mixed
    {
        return is_string($stored) ? $stored : '';
    }

    public function view(): string
    {
        return 'text';
    }
}
