<?php

namespace Hata\Forms;

use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\ColorPicker;
use Hata\Forms\Components\DatePicker;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Gallery;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Support\Content\BodySanitizer;

/**
 * A value stored for a field declared in code, read again later: the code may have changed the field's kind since. Shared
 * by the settings of a theme (`ThemeSettings`) and the site's global fields (`GlobalFieldValues`). No query.
 */
final class StoredValue
{
    /**
     * A stored value as its field may hold it, or null when its shape no longer fits (the field changed its kind, or
     * became translatable or plain): such a value counts as not stored, so a template never receives
     * an array where it prints text. A translatable field holds a map `code => value` (a plain value stored before
     * counts as not stored), keeping only the languages whose value fits.
     */
    public static function fitted(Field $field, mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        if (! $field->isTranslatable) {
            return self::fits($field, $value) ? self::safe($field, $value) : null;
        }

        if (! is_array($value) || array_is_list($value)) {
            return null;
        }

        $kept = [];

        foreach ($value as $code => $one) {
            $one = is_string($code) && self::fits($field, $one) ? self::safe($field, $one) : null;

            if ($one !== null) {
                $kept[$code] = $one;
            }
        }

        return $kept === [] ? null : $kept;
    }

    /**
     * A rich text value through the body sanitizer again, as it is printed unescaped: text stored while the field was
     * another kind (a TextInput became a RichEditor) must never reach the page raw. Stored rich text is already clean,
     * so it comes back as it was (less the markup of a button the field has since lost); the cost is one sanitizer pass
     * per rich text value read.
     */
    public static function safe(Field $field, mixed $value): mixed
    {
        return $field instanceof RichEditor && is_string($value) ? app(BodySanitizer::class)->clean($value, $field->allowedButtons()) : $value;
    }

    /**
     * Whether one plain value has the shape the field stores: a list for rows and checkboxes, a list of ids for a
     * gallery, an id for a file, a number, a yes/no, a `#rrggbb` colour, text for the text kinds, and anything but an
     * array for a field class Hata does not know.
     */
    public static function fits(Field $field, mixed $value): bool
    {
        return match (true) {
            $field->holdsRows(), $field instanceof CheckboxList => is_array($value) && array_is_list($value),
            $field instanceof Gallery => is_array($value) && array_is_list($value) && array_filter($value, fn (mixed $id): bool => ! is_int($id)) === [],
            $field instanceof MediaFile => is_int($value),
            $field instanceof TextInput && $field->isNumeric => is_int($value) || is_float($value),
            $field instanceof Toggle => is_bool($value),
            $field instanceof ColorPicker => is_string($value) && preg_match(ColorPicker::PATTERN, $value) === 1,
            $field instanceof TextInput, $field instanceof Textarea, $field instanceof RichEditor, $field instanceof DatePicker,
            $field instanceof Select => is_string($value),
            default => ! is_array($value),
        };
    }

    public static function filled(mixed $value): bool
    {
        return $value !== null && $value !== '' && $value !== [];
    }

    /**
     * The stored value once a file is deleted: the field takes it out itself; without its field (no longer declared)
     * a number equal to the id becomes null and is taken out of a list or a map.
     */
    public static function withoutMedia(?Field $field, mixed $value, int $mediaId): mixed
    {
        if ($field === null || ! $field->holdsMedia() || ($field->isTranslatable && ! is_array($value))) {
            return self::withoutId($value, $mediaId);
        }

        return $field->isTranslatable
            ? array_filter(array_map(fn (mixed $one): mixed => $field->withoutMedia($one, $mediaId), $value), self::filled(...))
            : $field->withoutMedia($value, $mediaId);
    }

    private static function withoutId(mixed $value, int $mediaId): mixed
    {
        if (! is_array($value)) {
            return is_numeric($value) && (int) $value === $mediaId ? null : $value;
        }

        $kept = [];

        foreach ($value as $index => $one) {
            $one = self::withoutId($one, $mediaId);

            if (self::filled($one)) {
                $kept[$index] = $one;
            }
        }

        return array_is_list($value) ? array_values($kept) : $kept;
    }
}
