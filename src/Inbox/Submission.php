<?php

namespace Hata\Inbox;

use Illuminate\Http\Request;

/**
 * What a form sent, read from the body alone (never the address, never files): the fields as they were typed, without
 * Hata's own (`_gotcha`, `_token`, any name starting with `_`). Text that is not valid UTF-8 is read as windows-1251,
 * and a value a script sent as a number, a boolean or null becomes the text a browser's form would send.
 */
final class Submission
{
    public const string TRAP = '_gotcha';

    public const int MAX_FIELDS = 50;

    public const int MAX_VALUE_BYTES = 10 * 1024;

    /**
     * Names and values together.
     */
    public const int MAX_BYTES = 64 * 1024;

    /**
     * How many names deep a field may go below its own: `a[b][c]`.
     */
    public const int MAX_NESTING = 2;

    private int $bytes = 0;

    /**
     * @var array<string, string|list<mixed>|array<string, mixed>>
     */
    public readonly array $data;

    /**
     * Whether the field no person sees was filled in.
     */
    public readonly bool $trapped;

    /**
     * What the form says it is about (`MessageSubject`), as it came: not checked here.
     */
    public readonly ?string $record;

    /**
     * @param  array<array-key, mixed>  $body
     */
    private function __construct(array $body)
    {
        $data = [];
        $trapped = false;

        foreach ($body as $name => $value) {
            $name = self::utf8((string) $name);

            if (str_starts_with($name, '_')) {
                $trapped = $trapped || ($name === self::TRAP && self::isFilled($value));

                continue;
            }

            if (count($data) === self::MAX_FIELDS) {
                throw self::tooLarge();
            }

            $data[$name] = $this->clean($name, $value, 0);
        }

        $this->data = $data;
        $this->trapped = $trapped;
        $this->record = is_string($record = $body[MessageSubject::FIELD] ?? null) ? $record : null;
    }

    /**
     * @throws SubmissionRefused 413 `too_large`, or 422 `invalid` for a JSON body that is not an object
     */
    public static function fromRequest(Request $request): self
    {
        return new self($request->isJson() ? self::json($request->getContent()) : $request->request->all());
    }

    public function isEmpty(): bool
    {
        return ! self::isFilled($this->data);
    }

    /**
     * Valid UTF-8, whatever came in.
     */
    public static function utf8(string $text): string
    {
        return mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1251');
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function json(string $body): array
    {
        // every byte of a value may be written as six (`\u00e8`): more than that is over the limit, whatever is in it
        if (strlen($body) > 6 * self::MAX_BYTES) {
            throw self::tooLarge();
        }

        $body = self::utf8($body);
        $data = json_decode($body, true, flags: JSON_BIGINT_AS_STRING);

        if (json_last_error() === JSON_ERROR_DEPTH) {
            throw self::tooLarge();
        }

        // an empty object and an empty list decode alike
        if (! is_array($data) || ! str_starts_with(ltrim($body), '{')) {
            throw new SubmissionRefused(422, 'invalid');
        }

        return $data;
    }

    /**
     * A value ready to store, counted against the limits on the way, so an oversized one is never walked to its end.
     *
     * @return string|array<array-key, mixed>
     */
    private function clean(string $name, mixed $value, int $nesting): string|array
    {
        $this->count($name);

        if (is_array($value)) {
            if ($nesting === self::MAX_NESTING) {
                // nothing is lost in an empty list
                return $value === [] ? [] : throw self::tooLarge();
            }

            $clean = [];

            foreach ($value as $key => $item) {
                $key = is_string($key) ? self::utf8($key) : $key;
                $clean[$key] = $this->clean((string) $key, $item, $nesting + 1);
            }

            return $clean;
        }

        $text = self::utf8(match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_scalar($value) => (string) $value,
            default => '',
        });

        if (strlen($text) > self::MAX_VALUE_BYTES) {
            throw self::tooLarge();
        }

        $this->count($text);

        return $text;
    }

    private function count(string $text): void
    {
        $this->bytes += strlen($text);

        if ($this->bytes > self::MAX_BYTES) {
            throw self::tooLarge();
        }
    }

    /**
     * Whether anything but spaces is in a value or anywhere under it.
     */
    private static function isFilled(mixed $value): bool
    {
        return is_array($value)
            ? array_any($value, self::isFilled(...))
            : is_scalar($value) && trim(is_bool($value) ? 'true' : (string) $value) !== '';
    }

    private static function tooLarge(): SubmissionRefused
    {
        return new SubmissionRefused(413, 'too_large');
    }
}
