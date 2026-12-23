<?php

namespace Hata\Resources;

use Hata\Forms\Components\Relationships\BelongsToSelect;
use Hata\Forms\Components\Terms;
use Hata\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * The form state a new translation of a resource's record opens with (the create page's `?from=<id>&locale=<code>`).
 */
final class TranslationState
{
    /**
     * As an empty form: the `shared()` fields hold the source's (the group's) values, a relationship `Select` to a
     * `Translatable` model the translation, in `$locale`, of the record the source points at (else nothing), and every
     * other field its `default()` or nothing. As a copy (`$copy`): every other value of the source as well, media and
     * relationship rows included (the rows without their ids, so Save inserts them). Rows shared by the translations
     * (`sharedByTranslations()`) are the group's own in both, with their ids, so Save updates them. A `unique()` field
     * starts empty in both: it names the record in its own language. No field's `afterStateHydrated()` runs. Nothing is written.
     * One query per relationship `Select` to a `Translatable` model the source points at, one per relation of shared
     * rows, and for a copy one per relationship's rows.
     *
     * @return array{data: array<string, mixed>, children: array<string, list<array<string, mixed>>>}
     */
    public static function for(Resource $resource, Model $source, string $locale, bool $copy): array
    {
        $form = ResourceForm::for($resource);
        // hook-free (`formState()`): the fields' `afterStateHydrated()` runs on the page's own fill, not on these
        $blank = $form->formState(null);
        $copied = $form->formState($source);
        $data = [];
        $carried = $resource->carriedToTranslation();

        foreach ($form->valueFields() as $field) {
            $name = $field->name;

            // hidden in the new record's form: not in its state (a JSON column's field sits nested: `fields.subtitle`),
            // unless the translation carries it (shown for its source's value)
            if (! Arr::has($blank, $name) && ! in_array($name, $carried, true)) {
                continue;
            }

            $empty = Arr::get($blank, $name);

            Arr::set($data, $name, match (true) {
                $field->isShared => Arr::get($copied, $name, $empty),
                $field instanceof BelongsToSelect && $field->followsLanguage($resource) => $field->toForm($field->translationKeyFor($resource, $source, $locale)),
                // the translations, in the language, of the terms the source is filed under
                $field instanceof Terms => $field->stateIn($field->idsOf($source), $locale),
                $field instanceof TextInput && $field->isUnique => $empty,
                $copy, in_array($name, $carried, true) => Arr::get($copied, $name, $empty),
                default => $empty,
            });
        }

        $children = [];

        foreach ($form->inlineChildren() as $field) {
            $rows = $copy || $field->isSharedByTranslations ? $form->rowsOf($field, $source) : [];

            $children[$field->relation] = $field->isSharedByTranslations ? $rows : array_map(
                fn (array $row): array => ['id' => null, ...array_diff_key($row, ['id' => true])],
                $rows,
            );
        }

        return ['data' => $data, 'children' => $children];
    }
}
