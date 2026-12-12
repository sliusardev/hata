<?php

namespace Hata\Resources;

use Hata\Forms\Components\Relationships\BelongsToSelect;
use Hata\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;

/**
 * The form state a new translation of a resource's record opens with (the create page's `?from=<id>&locale=<code>`).
 */
final class TranslationState
{
    /**
     * As an empty form: the `shared()` fields hold the source's (the group's) values, a relationship `Select` to a
     * `Translatable` model the translation, in `$locale`, of the record the source points at (else nothing), and every
     * other field its `default()` or nothing. As a copy (`$copy`): every other value of the source as well, media and
     * relationship rows included (the rows without their ids, so Save inserts them). A `unique()` field starts empty
     * in both: it names the record in its own language. Nothing is written. One query per relationship `Select` to a
     * `Translatable` model the source points at, and for a copy one per relationship's rows.
     *
     * @return array{data: array<string, mixed>, children: array<string, list<array<string, mixed>>>}
     */
    public static function for(Resource $resource, Model $source, string $locale, bool $copy): array
    {
        $form = ResourceForm::for($resource);
        $blank = $form->stateFor(null);
        $copied = $form->stateFor($source);
        $data = [];

        foreach ($form->valueFields() as $field) {
            $name = $field->name;

            // hidden in the new record's form: not in its state
            if (! array_key_exists($name, $blank)) {
                continue;
            }

            $data[$name] = match (true) {
                $field->isShared => $copied[$name] ?? $blank[$name],
                $field instanceof BelongsToSelect && $field->followsLanguage($resource) => $field->toForm($field->translationKeyFor($resource, $source, $locale)),
                $field instanceof TextInput && $field->isUnique => $blank[$name],
                $copy => $copied[$name] ?? $blank[$name],
                default => $blank[$name],
            };
        }

        $children = [];
        $rows = $copy ? $form->fillChildren($source) : [];

        foreach ($form->inlineChildren() as $field) {
            $children[$field->relation] = array_map(
                fn (array $row): array => ['id' => null, ...array_diff_key($row, ['id' => true])],
                $rows[$field->relation] ?? [],
            );
        }

        return ['data' => $data, 'children' => $children];
    }
}
