<?php

namespace Hata\Actions\Resources;

use Closure;
use Hata\Contracts\AdminUser;
use Hata\Exceptions\FormCardFailed;
use Hata\Models\MediaUsage;
use Hata\Resources\Concerns\Searchable;
use Hata\Resources\Fields\HasMany;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Creates or updates one record of a resource from its form's data: the only way a resource's form writes. Only the
 * attributes of the resource's declared fields reach the model (`forceFill` of their stored values), whatever else
 * the data carries; likewise only the declared sub-fields of a `HasMany` reach a child.
 */
class SaveRecord
{
    /**
     * Authorizes `create` (no record) or `edit`, validates the data and the rows against the form's rules (errors
     * keyed `data.<name>` and `children.<relation>.<index>.<sub>`), then in one transaction: the resource's
     * `saving()`, the declared fields that the data holds written in their stored form, the search index (a
     * `Searchable` model), `save()`, the rows of each `HasMany` that `$children` holds (`writeRows()`), the media
     * usages of the fields holding media, `$alsoSave` (the form cards, a failure comes out as `FormCardFailed`) and
     * `saved()`. Anything thrown rolls the whole save back.
     *
     * @param  array<string, mixed>  $data  field name → form value
     * @param  (Closure(Model): void)|null  $alsoSave
     * @param  array<string, mixed>  $children  relation → list of rows (`id` and the sub-fields' form values); a
     *                                          relation left out keeps its rows as they are
     *
     * @throws AuthorizationException when the user may not create or edit the record
     * @throws ValidationException when the data breaks a field's rules
     * @throws FormCardFailed when `$alsoSave` throws
     */
    public function handle(AdminUser $actor, Resource $resource, ?Model $record, array $data, ?Closure $alsoSave = null, array $children = []): Model
    {
        if ($record !== null && ! $record instanceof $resource::$model) {
            throw new InvalidArgumentException('The record ['.$record::class."] is not a [{$resource::$model}] of the resource [{$resource->key()}].");
        }

        if (! $resource->can($record === null ? 'create' : 'edit', $actor, $record)) {
            throw new AuthorizationException;
        }

        $form = ResourceForm::for($resource);
        $validated = Validator::make(['data' => $data, 'children' => $children], $form->rules($record), [], $form->attributeLabels())->validate();
        $values = is_array($validated['data'] ?? null) ? $validated['data'] : [];
        $rows = is_array($validated['children'] ?? null) ? $validated['children'] : [];

        return DB::transaction(function () use ($resource, $form, $record, $values, $rows, $alsoSave): Model {
            $isNew = $record === null;
            $record ??= $resource->newModel();
            $resource->saving($record, $values);

            $stored = [];

            foreach ($form->plain() as $field) {
                if (array_key_exists($field->name, $values)) {
                    $stored[$field->name] = $field->toStorage($values[$field->name]);
                }
            }

            $record->forceFill($stored);
            $this->fillSearchIndex($resource, $form, $record, $stored);
            $record->save();

            foreach ($form->inlineChildren() as $field) {
                if (is_array($rows[$field->relation] ?? null)) {
                    $this->writeRows($form, $field, $record, $isNew, array_values($rows[$field->relation]));
                }
            }

            foreach ($form->plain() as $field) {
                if ($field->holdsMedia() && array_key_exists($field->name, $stored)) {
                    MediaUsage::sync($record, $field->name, $field->mediaIds($stored[$field->name]));
                }
            }

            if ($alsoSave !== null) {
                FormCardFailed::guard(fn () => $alsoSave($record));
            }

            $resource->saved($record);

            return $record;
        });
    }

    /**
     * Makes the record's children through the relation what the validated rows say, in their order: a row with an id
     * updates that child (written only when a value changed), a row without one inserts a new child, and the children
     * no row names are deleted in one query. Only the declared sub-fields reach a child; the foreign key comes from
     * the relation and the order column (`orderedBy()`) from the row's place. A saved record's children are read once,
     * locked, and an id that is not among them (taken away since the form was validated) is a validation error.
     *
     * @param  list<mixed>  $rows
     *
     * @throws ValidationException
     */
    private function writeRows(ResourceForm $form, HasMany $field, Model $record, bool $isNew, array $rows): void
    {
        $relation = $field->relationOf($record);
        $existing = [];

        if (! $isNew) {
            foreach ($relation->getQuery()->lockForUpdate()->get() as $child) {
                $existing[(int) $child->getKey()] = $child;
            }
        }

        $kept = [];

        foreach ($rows as $index => $row) {
            $row = is_array($row) ? $row : [];
            $id = isset($row['id']) && is_numeric($row['id']) ? (int) $row['id'] : null;

            if ($id !== null && ! isset($existing[$id])) {
                throw ValidationException::withMessages([
                    "children.{$field->relation}.{$index}.id" => __('validation.exists', ['attribute' => $form->labelFor($field)]),
                ]);
            }

            $child = $id !== null ? $existing[$id] : $relation->make();
            $stored = [];

            foreach ($field->subFields as $subField) {
                if (array_key_exists($subField->name, $row)) {
                    $stored[$subField->name] = $subField->toStorage($row[$subField->name]);
                }
            }

            if ($field->orderColumn !== null) {
                $stored[$field->orderColumn] = $index;
            }

            $child->forceFill($stored);
            $child->setAttribute($relation->getForeignKeyName(), $relation->getParentKey());
            $child->save();

            $kept[] = (int) $child->getKey();
        }

        $removed = array_values(array_diff(array_keys($existing), $kept));

        if ($removed !== []) {
            $relation->getQuery()->whereKey($removed)->delete();
        }
    }

    /**
     * On a `Searchable` model, the lowercased text of the `searchable()` fields and of the `searchable()` columns
     * that are the record's own attributes.
     *
     * @param  array<string, mixed>  $stored
     */
    private function fillSearchIndex(Resource $resource, ResourceForm $form, Model $record, array $stored): void
    {
        if (! in_array(Searchable::class, class_uses_recursive($record), true) || ! method_exists($record, 'fillSearchIndex')) {
            return;
        }

        $texts = [];

        foreach ($form->plain() as $field) {
            if ($field->isSearchable) {
                $value = array_key_exists($field->name, $stored) ? $stored[$field->name] : $record->getAttribute($field->name);
                $texts[$field->name] = $field->searchText($value);
            }
        }

        $attributes = $record->getAttributes();

        foreach ($resource->table() as $column) {
            if ($column->isSearchable() && ! $column->isRelated() && ! isset($texts[$column->name]) && array_key_exists($column->name, $attributes)) {
                $texts[$column->name] = $record->getAttribute($column->name);
            }
        }

        $record->fillSearchIndex($texts);
    }
}
