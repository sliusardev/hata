<?php

namespace Hata\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;

/**
 * A slug typed for a record with a public address, the rule content's records (`EntrySlug`) and the records of
 * resources with public pages (`ResourceSlug`) share: the slug format, not reserved where it sits, a resulting path of
 * at most `MAX_PATH` characters, and not held by another record (a holder in the trash is named, so the user knows to
 * restore it or delete it for good). Each failure is `<messages()>.<format|reserved|too_long|taken|taken_trashed>`.
 */
abstract class PublicSlug implements ValidationRule
{
    /**
     * `\z`, not `$`, which would accept a trailing newline.
     */
    public const FORMAT = '/\A[a-z0-9]+(-[a-z0-9]+)*\z/';

    public const MAX_PATH = 255;

    /**
     * The translation group of the messages (`hata::content.slug`).
     */
    abstract protected function messages(): string;

    /**
     * Whether the slug may not be used where it sits (a reserved name at the top of the address).
     */
    abstract protected function isReserved(string $slug): bool;

    /**
     * The path the slug gives the record.
     */
    abstract protected function pathFor(string $slug): string;

    /**
     * The other record that holds the path, trashed or not, or null. One query.
     */
    abstract protected function holder(string $path): ?Model;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $slug = is_string($value) ? $value : '';
        $messages = $this->messages();

        if (preg_match(self::FORMAT, $slug) !== 1) {
            $fail("{$messages}.format")->translate();

            return;
        }

        if ($this->isReserved($slug)) {
            $fail("{$messages}.reserved")->translate();

            return;
        }

        $path = $this->pathFor($slug);

        if (strlen($path) > self::MAX_PATH) {
            $fail("{$messages}.too_long")->translate(['max' => self::MAX_PATH]);

            return;
        }

        $holder = $this->holder($path);

        if ($holder !== null) {
            $fail(method_exists($holder, 'trashed') && $holder->trashed() ? "{$messages}.taken_trashed" : "{$messages}.taken")->translate();
        }
    }
}
