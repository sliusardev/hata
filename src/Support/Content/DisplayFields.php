<?php

namespace Hata\Support\Content;

use BackedEnum;
use DateTimeInterface;
use Hata\Forms\Components\ColorPicker;
use Hata\Forms\Components\DatePicker;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Gallery;
use Hata\Forms\Components\Link;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\MenuItems;
use Hata\Forms\Components\Relationships\BelongsToSelect;
use Hata\Forms\Components\Relationships\HasManyRepeater;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\RowsField;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\Toggle;
use Hata\Forms\Form;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Resources\ResourceForm;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A record's own fields as rows a public view prints without knowing the field classes: a content record's
 * (`Entry::displayFields()`, `of()`) and the fields a resource names public (`PublicAddress::fields()`, `forForm()`).
 * Each row has the field's `name`, its `label`, a `kind` the view switches on and the `value` in the shape of that
 * kind:
 *
 * - `text`: a string (a toggle is Yes or No, a select is its option's label);
 * - `multiline`: a string with line breaks, to print escaped with `white-space: pre-line`;
 * - `html`: an `HtmlString`, cleaned when saved, with its images' addresses;
 * - `date`: a string in words, with the stored date in the row's `iso`;
 * - `color`: `#rrggbb`;
 * - `rows` (a resource's relationship repeater): a list of rows, each a list of these rows for its sub-fields;
 * - `image` (a resource's `MediaFile`): the `Media` image;
 * - `gallery` (a resource's `Gallery`): a list of the `Media` images, in the order they were picked.
 *
 * A resource's relationship select is `text`, the chosen record's title attribute. Empty fields are left out (a file
 * that is gone or not an image too), and so are the kinds that are not one value: a content record's files and
 * galleries (its page places them), links, menus and plain repeaters.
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

        foreach ($entry->type()->valueFields() as $field) {
            $value = $entry->fieldValue($field->name);

            if ($this->isSkipped($field) || $value === null || $value === '' || $value === []) {
                continue;
            }

            $rows[] = ['name' => $field->name, 'label' => $this->label($field), ...$this->present($field, $value)];
        }

        return $rows;
    }

    /**
     * The fields of a form named in `$names`, in that order, with the record's values: a relationship select prints
     * the related record's title, a relationship repeater its rows' sub-fields, and a rich text field is cleaned by
     * `BodySanitizer` with its own buttons (one `clean()` per rich field shown) before it is rendered. The relations those two read are
     * loaded here (one query each, only for the relations not loaded yet); every other value is the record's own. A
     * `MediaFile` and a `Gallery` print their images from `$files`, read by the caller with `mediaIds()` (the page
     * loads them in the query of its pictures); without `$files` they are left out.
     *
     * @param  list<string>  $names
     * @param  array<int, Media>|null  $files
     * @return list<array{name: string, label: string, kind: string, value: mixed, iso?: string}>
     */
    public function forForm(Form $form, Model $record, array $names, ?array $files = null): array
    {
        $fields = [];

        foreach ($this->namedFields($form, $names) as $field) {
            if (! $this->isSkipped($field) || ($files !== null && $this->isMedia($field))) {
                $fields[] = $field;
            }
        }

        $this->loadRelations($record, $fields);
        $rows = [];

        foreach ($fields as $field) {
            $row = match (true) {
                $field instanceof BelongsToSelect => $this->related($field, $record),
                $field instanceof HasManyRepeater => $this->children($form, $field, $record),
                $field instanceof MediaFile, $field instanceof Gallery => $this->images($field, $record->getAttribute($field->name), $files ?? []),
                // a resource's table is the site's own, often written outside Hata's form (an import, an API): its rich
                // text is cleaned again here, with the field's own allowlist, as a save through the form would
                $field instanceof RichEditor => $this->valueOf($field, $this->cleaned($field, $record->getAttribute($field->name))),
                default => $this->valueOf($field, $record->getAttribute($field->name)),
            };

            if ($row !== null) {
                $rows[] = ['name' => $field->name, 'label' => $form->labelFor($field), ...$row];
            }
        }

        return $rows;
    }

    /**
     * The files the form's `MediaFile` and `Gallery` fields named in `$names` hold for the record, for `forForm()`.
     * No query.
     *
     * @param  list<string>  $names
     * @return list<int>
     */
    public function mediaIds(Form $form, Model $record, array $names): array
    {
        $ids = [];

        foreach ($this->namedFields($form, $names) as $field) {
            if ($this->isMedia($field)) {
                $ids = [...$ids, ...$field->mediaIds($record->getAttribute($field->name))];
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  list<string>  $names
     * @return list<Field>
     */
    private function namedFields(Form $form, array $names): array
    {
        $fields = [];

        foreach ($names as $name) {
            $field = $form->field($name);

            if ($field !== null && $field->holdsValue()) {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    private function isMedia(Field $field): bool
    {
        return $field instanceof MediaFile || $field instanceof Gallery;
    }

    /**
     * A file field's images: `image` for a `MediaFile`, `gallery` for a `Gallery`; null without one.
     *
     * @param  array<int, Media>  $files
     * @return array{kind: string, value: mixed}|null
     */
    private function images(MediaFile|Gallery $field, mixed $stored, array $files): ?array
    {
        $images = [];

        foreach ($field->mediaIds($stored) as $id) {
            $file = $files[$id] ?? null;

            if ($file instanceof Media && $file->isImage()) {
                $images[] = $file;
            }
        }

        return match (true) {
            $images === [] => null,
            $field instanceof MediaFile => ['kind' => 'image', 'value' => $images[0]],
            default => ['kind' => 'gallery', 'value' => $images],
        };
    }

    private function cleaned(RichEditor $field, mixed $html): ?string
    {
        return is_string($html) ? app(BodySanitizer::class)->clean($html, $field->allowedButtons()) : null;
    }

    /**
     * Loads the relations the relationship fields read, a repeater's rows in the form's order.
     *
     * @param  list<Field>  $fields
     */
    private function loadRelations(Model $record, array $fields): void
    {
        $load = [];

        foreach ($fields as $field) {
            if ($field instanceof BelongsToSelect && ! $record->relationLoaded($field->relation)) {
                $load[$field->relation] = fn (Relation $query) => $query;
            } elseif ($field instanceof HasManyRepeater && ! $record->relationLoaded($field->relation)) {
                $load[$field->relation] = function (Relation $query) use ($field): void {
                    $related = $query->getRelated();

                    if ($field->orderColumn !== null) {
                        $query->orderBy($related->qualifyColumn($field->orderColumn));
                    }

                    $query->orderBy($related->getQualifiedKeyName());
                };
            }
        }

        if ($load !== []) {
            $record->load($load);
        }
    }

    /**
     * @return array{kind: string, value: mixed}|null
     */
    private function related(BelongsToSelect $field, Model $record): ?array
    {
        $related = $record->getRelation($field->relation);
        $title = $related instanceof Model ? $related->getAttribute($field->titleAttribute) : null;

        return $title === null || $title === '' ? null : ['kind' => 'text', 'value' => (string) $title];
    }

    /**
     * @return array{kind: string, value: list<list<array{name: string, label: string, kind: string, value: mixed, iso?: string}>>}|null
     */
    private function children(Form $form, HasManyRepeater $field, Model $record): ?array
    {
        $children = $record->getRelation($field->relation);
        $rows = [];

        foreach ($children instanceof Collection ? $children : [] as $child) {
            $row = [];

            foreach ($field->subFields as $subField) {
                $value = $this->valueOf($subField, $child->getAttribute($subField->name));

                if ($value !== null) {
                    $row[] = ['name' => $subField->name, 'label' => $form instanceof ResourceForm ? $form->rowLabelFor($field, $subField) : $form->labelFor($subField), ...$value];
                }
            }

            if ($row !== []) {
                $rows[] = $row;
            }
        }

        return $rows === [] ? null : ['kind' => 'rows', 'value' => $rows];
    }

    /**
     * @return array{kind: string, value: mixed, iso?: string}|null
     */
    private function valueOf(Field $field, mixed $value): ?array
    {
        if ($value instanceof BackedEnum) {
            $value = $value->value;
        } elseif ($value instanceof DateTimeInterface) {
            $value = $value->format('Y-m-d');
        }

        return $value === null || $value === '' || $value === [] ? null : $this->present($field, $value);
    }

    private function isSkipped(Field $field): bool
    {
        return $field instanceof MediaFile
            || $field instanceof Gallery
            || $field instanceof Link
            || $field instanceof MenuItems
            || $field instanceof RowsField;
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
            $field instanceof DatePicker => ['kind' => 'date', 'value' => rescue(fn (): string => Carbon::parse((string) $value)->isoFormat('LL'), (string) $value, false), 'iso' => (string) $value],
            $field instanceof ColorPicker && preg_match('/^#[0-9a-fA-F]{6}$/', (string) $value) === 1 => ['kind' => 'color', 'value' => strtolower((string) $value)],
            $field instanceof RichEditor => ['kind' => 'html', 'value' => $this->renderer->render((string) $value)],
            $field instanceof Textarea => ['kind' => 'multiline', 'value' => (string) $value],
            default => ['kind' => 'text', 'value' => is_scalar($value) ? (string) $value : ''],
        };
    }
}
