<?php

namespace Hata\Actions\Resources;

use Closure;
use Hata\Contracts\AdminUser;
use Hata\Exceptions\FormCardFailed;
use Hata\Models\MediaUsage;
use Hata\Resources\Concerns\Searchable;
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
 * the data carries.
 */
class SaveRecord
{
    /**
     * Authorizes `create` (no record) or `edit`, validates the data against the form's rules (errors keyed
     * `data.<name>`), then in one transaction: the resource's `saving()`, the declared fields that the data holds
     * written in their stored form, the search index (a `Searchable` model), `save()`, the media usages of the
     * fields holding media, `$alsoSave` (the form cards, a failure comes out as `FormCardFailed`) and `saved()`.
     * Anything thrown rolls the whole save back.
     *
     * @param  array<string, mixed>  $data  field name → form value
     * @param  (Closure(Model): void)|null  $alsoSave
     *
     * @throws AuthorizationException when the user may not create or edit the record
     * @throws ValidationException when the data breaks a field's rules
     * @throws FormCardFailed when `$alsoSave` throws
     */
    public function handle(AdminUser $actor, Resource $resource, ?Model $record, array $data, ?Closure $alsoSave = null): Model
    {
        if ($record !== null && ! $record instanceof $resource::$model) {
            throw new InvalidArgumentException('The record ['.$record::class."] is not a [{$resource::$model}] of the resource [{$resource->key()}].");
        }

        if (! $resource->can($record === null ? 'create' : 'edit', $actor, $record)) {
            throw new AuthorizationException;
        }

        $form = ResourceForm::for($resource);
        $labels = [];

        foreach ($form->plain() as $field) {
            $labels["data.{$field->name}"] = $form->labelFor($field);
        }

        $validated = Validator::make(['data' => $data], $form->rules($record), [], $labels)->validate();
        $values = is_array($validated['data'] ?? null) ? $validated['data'] : [];

        return DB::transaction(function () use ($resource, $form, $record, $values, $alsoSave): Model {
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
