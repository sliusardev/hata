<?php

namespace Hata\Support\Content;

use Hata\Models\Entry;
use Hata\Support\Content\Fields\Color;
use Hata\Support\Content\Fields\Date;
use Hata\Support\Content\Fields\Field;
use Hata\Support\Content\Fields\Gallery;
use Hata\Support\Content\Fields\Link;
use Hata\Support\Content\Fields\MediaFile;
use Hata\Support\Content\Fields\MenuItems;
use Hata\Support\Content\Fields\Repeater;
use Hata\Support\Content\Fields\RichText;
use Hata\Support\Content\Fields\Select;
use Hata\Support\Content\Fields\Textarea;
use Hata\Support\Content\Fields\Toggle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A record's own fields as rows a public view prints without knowing the field classes (`Entry::displayFields()`).
 * Each row has the field's `name`, its `label`, a `kind` the view switches on and the `value` in the shape of that
 * kind:
 *
 * - `text`: a string (a toggle is Yes or No, a select is its option's label);
 * - `multiline`: a string with line breaks, to print escaped with `white-space: pre-line`;
 * - `html`: an `HtmlString`, cleaned when saved, with its images' addresses;
 * - `date`: a string in words, with the stored date in the row's `iso`;
 * - `color`: `#rrggbb`.
 *
 * Empty fields are left out, and so are the kinds that are not one value: files and galleries (the page places them),
 * links, menus and repeaters.
 */
class DisplayFields
{
    public function __construct(private readonly BodyRenderer $renderer) {}

    /**
     * @return list<array{name: string, label: string, kind: string, value: mixed, iso?: string}>
     */
    public function of(Entry $entry): array
    {
        $rows = [];

        foreach ($entry->type()->fields() as $field) {
            $value = $entry->fieldValue($field->name);

            if ($this->isSkipped($field) || $value === null || $value === '' || $value === []) {
                continue;
            }

            $rows[] = ['name' => $field->name, 'label' => $this->label($field), ...$this->present($field, $value)];
        }

        return $rows;
    }

    private function isSkipped(Field $field): bool
    {
        return $field instanceof MediaFile
            || $field instanceof Gallery
            || $field instanceof Link
            || $field instanceof MenuItems
            || $field instanceof Repeater;
    }

    /**
     * A field without a translated label shows its name in words ("released_on" becomes "Released on").
     */
    private function label(Field $field): string
    {
        $label = $field->labelText();

        return str_contains($label, 'content.fields.') || $label === $field->labelKey
            ? Str::ucfirst(str_replace('_', ' ', $field->name))
            : $label;
    }

    /**
     * @return array{kind: string, value: mixed, iso?: string}
     */
    private function present(Field $field, mixed $value): array
    {
        return match (true) {
            $field instanceof Toggle => ['kind' => 'text', 'value' => __($value ? 'hata::content.public.yes' : 'hata::content.public.no')],
            $field instanceof Select => ['kind' => 'text', 'value' => __($field->options[(string) $value] ?? (string) $value)],
            // a malformed stored date is printed as it is, never an error
            $field instanceof Date => ['kind' => 'date', 'value' => rescue(fn (): string => Carbon::parse((string) $value)->isoFormat('LL'), (string) $value, false), 'iso' => (string) $value],
            $field instanceof Color && preg_match('/^#[0-9a-fA-F]{6}$/', (string) $value) === 1 => ['kind' => 'color', 'value' => strtolower((string) $value)],
            $field instanceof RichText => ['kind' => 'html', 'value' => $this->renderer->render((string) $value)],
            $field instanceof Textarea => ['kind' => 'multiline', 'value' => (string) $value],
            default => ['kind' => 'text', 'value' => is_scalar($value) ? (string) $value : ''],
        };
    }
}
