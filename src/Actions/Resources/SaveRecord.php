<?php

namespace Hata\Actions\Resources;

use Carbon\CarbonImmutable;
use Closure;
use Hata\Contracts\HataUser;
use Hata\Enums\EntryStatus;
use Hata\Exceptions\FormCardFailed;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Relationships\HasManyRepeater;
use Hata\Forms\Form;
use Hata\Models\MediaUsage;
use Hata\Resources\Concerns\HasAuthor;
use Hata\Resources\Concerns\Searchable;
use Hata\Resources\NewTranslation;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Rules\PublicSlug;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Content\EntryAuthors;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Resources\ResourcePaths;
use Hata\Support\Resources\SharedRows;
use Hata\Support\Resources\TranslationGroup;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Creates or updates one record of a resource from its form's data: the only way a resource's form writes. Only the
 * attributes of the resource's declared fields reach the model (`forceFill` of their stored values), and what the
 * resource's `mutateFormDataBeforeCreate()` / `mutateFormDataBeforeSave()` adds, whatever else the data carries;
 * likewise only the declared sub-fields of a `HasManyRepeater` reach a child.
 */
class SaveRecord
{
    /**
     * Authorizes `create` (no record) or `edit`, validates the data and the rows against the form's rules (errors
     * keyed `data.<name>` and `children.<relation>.<index>.<sub>`; the resource's `beforeValidate()` and
     * `afterValidate()` around it), then in one transaction: the declared fields that the data holds in their stored
     * form, through the resource's `mutateFormDataBeforeCreate()` / `mutateFormDataBeforeSave()` (a key it adds is
     * written), then its `beforeCreate()` / `beforeSave()`, then written (a `DatePicker` on the day the
     * record already holds is left as it is, keeping a time; a `hidden()` field is neither validated nor written; a `disabled()` field is never validated nor taken from the
     * data: a saved record keeps its value, a new one gets the field's `default()`), the search index (a `Searchable` model), `save()`,
     * the rows of each `HasManyRepeater` that `$children` holds (`writeRows()`), the related records of each
     * relationship `CheckboxList` the data holds (`CheckboxList::saveRelationship()`: `sync()` or its
     * `saveRelationshipsUsing()`, a disabled option keeping its stored state), the media usages of the fields holding
     * media, `$alsoSave` (the form cards, a failure comes out as `FormCardFailed`) and `afterCreate()` / `afterSave()`;
     * the resource's `afterCommit()` once the transaction committed. Anything thrown
     * (a `ProtectedActionException` from a hook too) rolls the whole save back. A field whose `dehydrated()` says no
     * is validated but not written; `dehydrateStateUsing()` changes what is written (`Form::dehydrate()`).
     *
     * On a `Translatable` model, a new record takes its language from `$translation` (else the site's default), which
     * must be a switched-on content language, and joins the group of `$translation->source` (a record of the resource
     * that `getEloquentQuery()` shows; the model is told, `touchTranslationGroup()`), else starts its own
     * (`newTranslationGroup()`, when it is inserted); a group that already holds the language (a trashed translation
     * too) is a `locale` error. The group column is the model's (`translationGroupColumn()`). Its language limits
     * `unique()` and the relationships' choices. The `shared()` fields are written to every record of the group
     * (trashed ones too, one `UPDATE`, with their media usages and search index, the group's rows locked in key order
     * first) by a user who may `edit`; a translation saved by one who may not takes the group's values on its own row
     * and leaves the others alone. A shared field the form does not take (`disabled()`, `hidden()`, `dehydrated()` says
     * no) keeps the group's value on a new translation, never its `default()`. A shared field in a JSON column (`shared.price`) shares the whole column: the sync,
     * the change check and the copy work on the column (`ResourceForm::storageColumn()`). The rows of a
     * `HasManyRepeater` with `sharedByTranslations()` are the group's in the same way: a new translation updates them
     * by their ids, and one saved by a user who may not edit its source leaves them as they are.
     *
     * On a `Publishable` model, `$publication` (`status`: `draft` or `published`; `published_at`: a `Y-m-d\TH:i` date
     * in the site's display timezone, or empty; `author_id` where the form shows the author, left out: a saved record keeps
     * its author, a new one is the actor's) is the record's status and date, validated with the fields (errors
     * keyed `publication.<key>`): publishing or scheduling needs `edit` (a creator saves a draft), and a record
     * published without a date is dated now. Left out (null), the status and date stay as they are (a new record:
     * the column's default, a draft). Publication is per record: a translation has its own.
     *
     * On a resource with public pages (`Resource::hasPublicPages()`, content's routable types among them), inside the
     * transaction, before anything is written: the parent's row and the record's own are locked and read fresh
     * (`ResourcePaths::lockForSave()`: the record unchanged since it was loaded, the parent still there, in the
     * record's language and not below the record), then `$address['slug']` is put on the record and checked against
     * the locked parent (`ResourcePaths::beforeSave()`, `ResourceSlug`: the format, not reserved at the base, not held
     * in the address space). An empty slug is made from the title, with `-2`, `-3`… on a clash (the `HasPublicAddress`
     * trait). Errors are keyed `address.slug`, and a parent's by its field
     * (`data.<foreign key>`, else `address.slug`). The trait then builds the path and moves the records below. Two
     * saves that take one path at once in one resource (one content type) both pass the checks; the unique index of
     * the path (`Resource::pathIndex()`) refuses the second, which comes out as the `address.slug` "taken" error. The
     * index covers one table (one type on `entries`): at a root shared by several owners the path's first segment is
     * locked before the check (`ResourcePaths::beforeSave()`, `RootPathLock`, until the transaction ends), so a save
     * of the same address from another table or type waits and then sees it (`taken`), or is refused with
     * `address.slug` "busy" after `RootPathLock::$waitSeconds`. Two saves that take one language of a group (a new
     * translation, a language move) give the second the `locale` "taken" error (`refusals()`, no query).
     *
     * @param  array<string, mixed>  $data  field name → form value
     * @param  (Closure(Model): void)|null  $alsoSave
     * @param  array<string, mixed>  $children  relation → list of rows (`id` and the sub-fields' form values); a
     *                                          relation left out keeps its rows as they are
     * @param  array{status?: mixed, published_at?: mixed, author_id?: mixed}|null  $publication  `author_id` (a resource
     *                                                                                            whose form shows the author):
     *                                                                                            left out, a saved record keeps
     *                                                                                            its author
     * @param  array{slug?: mixed}|null  $address  the Address card of a resource with public pages (null: the
     *                                             record's slug stays as it is)
     * @param  array<string, mixed>  $fixed  attributes set after `mutateFormDataBeforeCreate()`/`mutateFormDataBeforeSave()`,
     *                                       never from `$data` (a relation manager's tie to the parent: the foreign
     *                                       key, or the morph type and id); their fields are left out of the form
     * @param  array<string, string>  $rowsSeen  relation → `SharedRows::fingerprint()` of the rows
     *                                           `sharedByTranslations()` as the form read them: rows
     *                                           changed since are an error, not overwritten
     *
     * @throws AuthorizationException when the user may not create or edit the record, the resource is read-only, or the
     *                                translation's source is not a record of the resource the user may see
     * @throws ValidationException when the data breaks a field's rules, the language may not be taken, or a user who may not edit publishes
     * @throws FormCardFailed when `$alsoSave` throws
     */
    public function handle(HataUser $actor, Resource $resource, ?Model $record, array $data, ?Closure $alsoSave = null, array $children = [], ?NewTranslation $translation = null, ?array $publication = null, ?array $address = null, array $fixed = [], array $rowsSeen = []): Model
    {
        if ($record !== null && ! $record instanceof ($resource::getModel())) {
            throw new InvalidArgumentException('The record ['.$record::class.'] is not a ['.$resource::getModel()."] of the resource [{$resource->key()}].");
        }

        if (! $resource->allows($record === null ? 'create' : 'edit', $actor, $record)) {
            throw new AuthorizationException;
        }

        $isNew = $record === null;
        $translatable = $resource->isTranslatable();
        $source = null;
        $locale = null;

        if ($isNew && $translatable) {
            $source = $translation?->source !== null ? $this->source($resource, $translation->source) : null;
            $locale = $translation !== null ? $translation->locale : app(ContentLocales::class)->defaultCode();

            if (! app(ContentLocales::class)->isActive($locale)) {
                throw ValidationException::withMessages(['locale' => __('hata::resources.translations.inactive')]);
            }

            if ($source !== null && $this->groupHolds($resource, $source->getAttribute(TranslationGroup::column($source)), $locale)) {
                throw ValidationException::withMessages(['locale' => __('hata::resources.translations.taken')]);
            }
        }

        // A saved record given a language of its own: the language move (decision 63), checked before anything else.
        if (! $isNew && $translatable && $translation !== null && $translation->locale !== $record->getAttribute('locale')) {
            $this->assertMayMove($resource, $record, $translation->locale);
            $record->setAttribute('locale', $translation->locale);
        }

        $form = ResourceForm::for($resource);
        // The rows of a group of translations are the group's: a translation saved by a user who may not edit its source
        // leaves them alone, whatever the request holds.
        $sharedRows = $translatable ? array_filter($form->inlineChildren(), fn (HasManyRepeater $field): bool => $field->isSharedByTranslations) : [];

        if ($sharedRows !== [] && $source !== null && ! $resource->allows('edit', $actor, $source)) {
            $children = array_diff_key($children, array_flip(array_map(fn (HasManyRepeater $field): string => $field->relation, $sharedRows)));
            $sharedRows = [];
        }

        $context = new FormContext($resource->target(), $resource->contentType(), $actor, $isNew, $resource, $translatable ? ($record?->getAttribute('locale') ?? $locale) : null, $record, $source, array_keys($fixed));
        // A new translatable record is validated in its language (`unique()`, the relationships' choices).
        $validatedFor = $record ?? ($translatable ? $resource->newModel()->setAttribute('locale', $locale) : null);
        $publishes = $resource->publishes() && $publication !== null;
        $paths = $resource->hasPublicPages() ? app(ResourcePaths::class) : null;
        $addressed = $paths !== null && $address !== null;
        $resource->beforeValidate($record, $data);
        $validated = Validator::make(
            ['data' => $data, 'children' => $children, ...($publishes ? ['publication' => $publication] : []), ...($addressed ? ['address' => $address] : [])],
            [...$form->rules($validatedFor, $context), ...($publishes ? self::publicationRules($resource) : []), ...($addressed ? self::addressRules() : [])],
            ['address.slug.regex' => __('hata::resources.form.slug.format')],
            [...$form->attributeLabels($data), 'publication.status' => __('hata::resources.form.publication.status'), 'publication.published_at' => __('hata::resources.form.publication.date'), 'address.slug' => __('hata::resources.form.address.slug')],
        )->validate();
        $values = is_array($validated['data'] ?? null) ? $validated['data'] : [];
        $rows = is_array($validated['children'] ?? null) ? $validated['children'] : [];
        $resource->afterValidate($record, $values);
        $published = $publishes ? $this->publication($resource, $actor, $record, $validated['publication'] ?? []) : null;

        // a new record of a model with an author names one: the actor, unless an editor chose one (also where the form
        // shows no author: a term, a content type without the `author` part)
        if ($isNew && in_array(HasAuthor::class, class_uses_recursive($resource::getModel()), true) && ($published['author_id'] ?? null) === null) {
            $published = [...($published ?? []), 'author_id' => $actor->getAuthIdentifier()];
        }

        $record ??= $resource->newModel();

        // A new record without a source starts its group when it is inserted (`Translatable`'s `newTranslationGroup()`).
        if ($isNew && $translatable) {
            $record->setAttribute('locale', $locale);

            if ($source !== null) {
                $record->setAttribute(TranslationGroup::column($record), $source->getAttribute(TranslationGroup::column($source)));
            }
        }

        $shared = $translatable ? array_values(array_filter($form->valueFields(), fn (Field $field): bool => $field->isShared)) : [];
        // A translation saved by a user who may not edit the group takes its shared values; an editor's writes them.
        $takesShared = $shared !== [] && $source !== null && ! $resource->allows('edit', $actor, $source);
        $writesShared = ($shared !== [] || $sharedRows !== []) && ! $takesShared && ($isNew ? $source !== null : true);

        // A new translation joins a group that holds rows: whoever saves it, the group is locked, so that a delete of its
        // last record cannot take the rows meanwhile.
        $joinsRows = $isNew && $source !== null && SharedRows::of($resource) !== [];

        $slug = $addressed ? trim(is_string($address['slug'] ?? null) ? $address['slug'] : '') : null;

        return RecordTransaction::run($record, function () use ($resource, $form, $context, $record, $isNew, $values, $rows, $alsoSave, $shared, $source, $takesShared, $writesShared, $published, $paths, $slug, $fixed, $joinsRows, $rowsSeen): Model {
            $stored = $form->dehydrate($values, $isNew ? null : $record, $context);

            if ($published !== null) {
                $stored = [...$stored, ...$published];
            }

            // A disabled field never takes the request's value: a saved record keeps its own, a new one gets the default
            // (a shared field of a translation has the group's value below, never the default).
            if ($isNew) {
                foreach ($form->valueFields() as $field) {
                    if (! ($source !== null && $field->isShared) && $field->hasDefault() && $form->isFieldDisabled($field, null, $context) && ! $form->isFieldHidden($field, null, $context) && ! in_array($field, $form->relationshipLists(), true)) {
                        ResourceForm::putStored($stored, $field, $field->toStorage($field->formValueOf(null, false)));
                    }
                }
            }

            // A shared field the form does not take (disabled, hidden, not dehydrated) keeps the group's value; one in a
            // JSON column keeps it through `onColumnsOf()` below.
            if ($source !== null) {
                foreach ($shared as $field) {
                    if (ResourceForm::storageKey($field) === null && ! array_key_exists($field->name, $stored)) {
                        $stored[$field->name] = ResourceForm::recordValue($field, $source);
                    }
                }
            }

            // the resource's say on what is written; a key it adds is written too (a request's never reaches here)
            $stored = $isNew ? $resource->mutateFormDataBeforeCreate($stored) : $resource->mutateFormDataBeforeSave($stored, $record);

            // the tie to a parent, after the resource's say: neither the request nor a hook moves the record elsewhere
            $stored = [...$stored, ...$fixed];

            // An editor's new translation writes its shared JSON columns to the whole group: from the source's column,
            // so a key no field declares (any more) is kept on every record.
            if ($isNew && $source !== null && $writesShared) {
                $stored = ResourceForm::onColumnsOf($stored, $shared, $source);
            }

            // the group's values, a JSON column that holds a shared field whole (keys no field declares any more too)
            if ($takesShared) {
                foreach (ResourceForm::storageColumns($shared) as $column) {
                    $stored[$column] = Form::storedValue($source->getAttribute($column));
                }
            }

            $isNew ? $resource->beforeCreate($record, $values) : $resource->beforeSave($record, $values);

            $record->forceFill($stored);

            // Locks in one order for every save: an `under()` parent's row, then the record's table in key order (the
            // group's rows, the record, a parent of its own tree), all through `lockForSave()` on a public resource.
            // (a saved record that moves stores itself here: its path below a new parent, its old address in a language move)
            if ($paths !== null) {
                $this->addressErrors($resource, $form, $record, fn () => $this->refusals($resource, true, $record, fn () => $this->address($paths, $resource, $record, $slug, $writesShared || $joinsRows)));
            } elseif ($writesShared || $joinsRows) {
                $this->lockGroup($record);
            }

            if ($joinsRows && $source->newQueryWithoutScopes()->whereKey($source->getKey())->lockForUpdate()->first([$source->getKeyName()]) === null) {
                throw ValidationException::withMessages(['locale' => __('hata::resources.form.address.changed_meanwhile')]);
            }

            $this->fillSearchIndex($form, $record, $stored);
            // The trait's checks on the save (a slug moving records below past 255 characters) show in the card too.
            $paths !== null
                ? $this->addressErrors($resource, $form, $record, fn (): bool => $this->refusals($resource, true, $record, fn (): bool => $record->save()))
                : $this->refusals($resource, false, $record, fn (): bool => $record->save());

            // a new translation joined its source's group
            if ($isNew && $source !== null && method_exists($record, 'touchTranslationGroup')) {
                $record->touchTranslationGroup($record->getAttribute(TranslationGroup::column($record)));
            }

            foreach ($form->inlineChildren() as $field) {
                if (is_array($rows[$field->relation] ?? null) && ! $form->isFieldDisabled($field, $isNew ? null : $record, $context) && ! $form->isFieldHidden($field, $isNew ? null : $record, $context)) {
                    // a new translation's shared rows are there already: its group's
                    $this->writeRows($form, $field, $record, $isNew && ! ($source !== null && $field->isSharedByTranslations), array_values($rows[$field->relation]), $field->isSharedByTranslations ? ($rowsSeen[$field->relation] ?? null) : null);
                }
            }

            // A relationship `CheckboxList` the data holds (and the form neither disables nor hides) sets its pivot rows now.
            foreach ($form->relationshipLists() as $field) {
                $formRecord = $isNew ? null : $record;

                if (array_key_exists($field->name, $values) && ! $form->isFieldDisabled($field, $formRecord, $context) && ! $form->isFieldHidden($field, $formRecord, $context) && $field->isDehydrated($values[$field->name], $formRecord, $context)) {
                    $field->saveRelationship($record, $values[$field->name], $isNew, $context);
                }
            }

            foreach ($form->valueFields() as $field) {
                [$given, $value] = ResourceForm::storedValueOf($field, $stored);

                if ($field->holdsMedia() && $given) {
                    MediaUsage::sync($record, $field->name, $field->mediaIds($value));
                }
            }

            if ($writesShared && ($isNew || $record->wasChanged(ResourceForm::storageColumns($shared)))) {
                $this->writeShared($form, $record, $shared);
            }

            if ($alsoSave !== null) {
                FormCardFailed::guard(fn () => $alsoSave($record));
            }

            $isNew ? $resource->afterCreate($record, $values) : $resource->afterSave($record, $values);

            return $record;
        }, fn () => $resource->afterCommit($record, $isNew ? 'create' : 'edit'));
    }

    /**
     * @return array<string, list<mixed>>
     */
    private static function publicationRules(Resource $resource): array
    {
        return [
            'publication' => ['array'],
            'publication.status' => ['required', Rule::enum(EntryStatus::class)],
            'publication.published_at' => ['nullable', 'string', 'date'],
            ...($resource->authoredInForm() ? ['publication.author_id' => ['nullable', 'integer']] : []),
        ];
    }

    /**
     * Whether the saved record may move to the language: never for a resource that keeps its groups
     * (`allowsTranslationRegrouping()`), else a switched-on one its group has no record in (a trashed one
     * counted), and nothing filed under it (its tree's children, trashed ones too). The rest (the parent's
     * translation, a free slug, the old address as a redirect) is the form's and `ResourcePaths`'.
     *
     * @throws ValidationException keyed `locale`
     */
    private function assertMayMove(Resource $resource, Model $record, string $locale): void
    {
        if (! $resource->allowsTranslationRegrouping()) {
            throw ValidationException::withMessages(['locale' => __('hata::resources.translations.fixed')]);
        }

        if (! app(ContentLocales::class)->isActive($locale)) {
            throw ValidationException::withMessages(['locale' => __('hata::resources.translations.inactive')]);
        }

        if ($this->groupHolds($resource, $record->getAttribute(TranslationGroup::column($record)), $locale)) {
            throw ValidationException::withMessages(['locale' => __('hata::resources.translations.taken')]);
        }

        $tree = $resource->treeRelation();

        if ($tree !== null) {
            $relation = $record->{$tree}();

            if ($relation instanceof BelongsTo && $record->newQueryWithoutScopes()->where($relation->getForeignKeyName(), $record->getKey())->exists()) {
                throw ValidationException::withMessages(['locale' => __('hata::resources.translations.move_has_children')]);
            }
        }
    }

    /**
     * The Address card's rules before anything is read: the slug's format (an empty slug is made from the title).
     *
     * @return array<string, list<mixed>>
     */
    private static function addressRules(): array
    {
        return [
            'address' => ['array'],
            'address.slug' => ['nullable', 'string', 'regex:'.PublicSlug::FORMAT],
        ];
    }

    /**
     * Locks and checks the record's parent (`ResourcePaths::lockForSave()`, with the group's rows when the save writes
     * shared values to them), then puts the typed slug on the record and checks it under the parent
     * (`ResourcePaths::beforeSave()`, on every save: a new parent or language moves the path too); an empty one is
     * left to be made from the title. Null `$slug`: no Address card, the record's slug stays.
     *
     * @throws ValidationException
     */
    private function address(ResourcePaths $paths, Resource $resource, Model $record, ?string $slug, bool $lockGroup): void
    {
        $paths->lockForSave($resource, $record, $lockGroup);

        if ($slug !== null) {
            $record->setAttribute('slug', $slug);
        }

        $paths->beforeSave($resource, $record);
    }

    /**
     * Runs a step of an address's save and keys its errors as the form shows them: the slug's on the Address card
     * (`address.slug`, whatever fields the form has), a parent's on the field that chose it (`data.<foreign key>`,
     * else the card), any other (`locale`) as it is.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $step
     * @return TResult
     *
     * @throws ValidationException
     */
    private function addressErrors(Resource $resource, ResourceForm $form, Model $record, Closure $step): mixed
    {
        try {
            return $step();
        } catch (ValidationException $exception) {
            $fields = array_map(fn (Field $field): string => $field->name, $form->valueFields());
            $parentKeys = $resource->hasPublicPages() ? app(ResourcePaths::class)->parentKeys($resource, $record) : [];
            $errors = [];

            foreach ($exception->errors() as $key => $messages) {
                $key = match (true) {
                    $key === 'slug' => 'address.slug',
                    in_array($key, $parentKeys, true) => in_array($key, $fields, true) ? "data.{$key}" : 'address.slug',
                    default => $key,
                };
                $errors[$key] = [...($errors[$key] ?? []), ...$messages];
            }

            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * The status and date to store from the validated publication: published (or scheduled) only by a user who may
     * edit; published without a date, dated now; the date read in the site's display timezone.
     *
     * @param  array<array-key, mixed>  $publication
     * @return array{status: EntryStatus, published_at: CarbonImmutable|Carbon|null, author_id?: mixed}
     *
     * @throws ValidationException
     */
    private function publication(Resource $resource, HataUser $actor, ?Model $record, array $publication): array
    {
        $status = EntryStatus::from((string) ($publication['status'] ?? EntryStatus::Draft->value));

        if ($status === EntryStatus::Published && ! $resource->allows('edit', $actor, $record)) {
            throw ValidationException::withMessages(['publication.status' => __('hata::resources.form.publication.forbidden')]);
        }

        $date = self::publishedAt($publication['published_at'] ?? null);
        $stored = ['status' => $status, 'published_at' => $date ?? ($status === EntryStatus::Published ? now() : null)];

        if (! $resource->authoredInForm()) {
            return $stored;
        }

        // An editor chooses the author among those who may create the records (the stored one may stay); anyone else
        // writes a new record as its author and leaves a saved one's as it is.
        if (! $resource->allows('edit', $actor, $record)) {
            return $record === null ? [...$stored, 'author_id' => $actor->getAuthIdentifier()] : $stored;
        }

        // Left out (a save from code), a saved record keeps its author and a new one takes the actor (`handle()`).
        if (! array_key_exists('author_id', $publication)) {
            return $stored;
        }

        $author = is_numeric($publication['author_id']) ? (int) $publication['author_id'] : null;

        if ($author !== null && $author !== (int) $record?->getAttribute('author_id') && ! EntryAuthors::query($resource)->whereKey($author)->exists()) {
            throw ValidationException::withMessages(['publication.author_id' => __('hata::content.entry.author_invalid')]);
        }

        return [...$stored, 'author_id' => $author];
    }

    /**
     * The translation's source as the resource's query shows it to the user (read fresh: its group and shared values).
     *
     * @throws AuthorizationException when it is not a saved record of the resource the user may see
     */
    private function source(Resource $resource, Model $source): Model
    {
        $found = $source instanceof ($resource::getModel()) && $source->exists
            ? $resource->recordQuery()->whereKey($source->getKey())->first()
            : null;

        if (! $found instanceof Model) {
            throw new AuthorizationException;
        }

        return $found;
    }

    /**
     * Whether the group has a record in the language, trashed ones counted.
     */
    private function groupHolds(Resource $resource, mixed $group, string $locale): bool
    {
        $model = $resource->newModel();

        return $model->newQueryWithoutScopes()->where(TranslationGroup::column($model), $group)->where('locale', $locale)->first([$model->getKeyName()]) !== null;
    }

    /**
     * Runs a write of the save and turns a unique index's refusal that another save caused after the checks into the
     * error the checks would have given, read from the database's message with no query: a public resource's path
     * index (`Resource::pathIndex()`) is the `slug` "taken" error, a translatable model's `(group, locale)` index
     * the `locale` "taken" error (a new translation, or a language move, beaten by another save). Another unique index
     * refusing (a column's own) is thrown on.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $step
     * @return TResult
     *
     * @throws ValidationException
     */
    private function refusals(Resource $resource, bool $addressed, Model $record, Closure $step): mixed
    {
        try {
            return $step();
        } catch (UniqueConstraintViolationException $exception) {
            if ($addressed && self::breaks($record, $resource->pathIndex(), $exception)) {
                throw ValidationException::withMessages(['slug' => __('hata::resources.form.slug.taken')]);
            }

            if ($resource->isTranslatable() && self::breaks($record, [TranslationGroup::column($record), 'locale'], $exception)) {
                throw ValidationException::withMessages(['locale' => __('hata::resources.translations.taken')]);
            }

            throw $exception;
        }
    }

    /**
     * Whether the refused write broke the unique index on these columns of the record's table. MySQL, MariaDB,
     * PostgreSQL and SQL Server name the index (Laravel's own name, `<prefix><table>_<columns>_unique`), SQLite its
     * columns (`<table>.locale, <table>.path`).
     *
     * @param  list<string>  $columns
     */
    private static function breaks(Model $record, array $columns, UniqueConstraintViolationException $exception): bool
    {
        $table = $record->getConnection()->getTablePrefix().$record->getTable();
        $index = strtolower(str_replace(['-', '.'], '_', $table.'_'.implode('_', $columns).'_unique'));
        $sqlite = 'UNIQUE constraint failed: '.implode(', ', array_map(fn (string $column): string => $table.'.'.$column, $columns));
        $message = $exception->getMessage();

        return preg_match('/(?<![\w])'.preg_quote($index, '/').'(?![\w])/', $message) === 1
            || preg_match('/'.preg_quote($sqlite, '/').'(?![\w,])/', $message) === 1;
    }

    /**
     * Locks the group's rows in key order before anything of it is written, as `LinkTranslation` does: two editors
     * saving shared values on two translations of one group then wait for each other instead of each holding its
     * own row while updating the other's (a deadlock on MySQL and PostgreSQL). One query.
     */
    private function lockGroup(Model $record): void
    {
        $column = TranslationGroup::column($record);

        $record->newQueryWithoutScopes()
            ->where($column, $record->getAttribute($column))
            ->orderBy($record->getKeyName())
            ->lockForUpdate()
            ->get([$record->getKeyName()]);
    }

    /**
     * Writes the record's shared values to the other records of its group, trashed ones too, in one `UPDATE` (their
     * `updated_at` moves: their values changed), whatever the resource's scope: shared means one value for the group.
     * A JSON column that holds a shared field is written whole.
     * Where a shared field holds media or is searched, each other record's usages and index follow (one query to read
     * them, then theirs per record).
     *
     * @param  list<Field>  $shared
     */
    private function writeShared(ResourceForm $form, Model $record, array $shared): void
    {
        $values = array_intersect_key($record->getAttributes(), array_flip(ResourceForm::storageColumns($shared)));

        if ($values === []) {
            return;
        }

        $column = TranslationGroup::column($record);
        $siblings = fn () => $record->newQueryWithoutScopes()
            ->where($column, $record->getAttribute($column))
            ->whereKeyNot($record->getKey());

        $siblings()->update($values);

        $media = array_values(array_filter($shared, fn (Field $field): bool => $field->holdsMedia()));
        $searched = array_filter($shared, fn (Field $field): bool => $field->isSearchable) !== []
            && in_array(Searchable::class, class_uses_recursive($record), true);

        if ($media === [] && ! $searched) {
            return;
        }

        foreach ($siblings()->get() as $sibling) {
            foreach ($media as $field) {
                MediaUsage::sync($sibling, $field->name, $field->mediaIds(ResourceForm::recordValue($field, $sibling)));
            }

            if ($searched) {
                $this->fillSearchIndex($form, $sibling, []);
                $sibling->saveQuietly();
            }
        }
    }

    /**
     * Makes the record's children through the relation what the validated rows say, in their order: a row with an id
     * updates that child (written only when a value changed), a row without one inserts a new child, and the children
     * no row names are deleted in one query. Only the declared sub-fields reach a child; the foreign key comes from
     * the relation and the order column (`orderColumn()`) from the row's place. A saved record's children are read once,
     * locked, and an id that is not among them (taken away since the form was validated) is a validation error, as
     * is a removed row that other records still point at (a foreign key refuses the delete), keyed by the relation.
     * The removed ones go first, so a new row may take the value of a `unique()` sub-field from one. With `$seen` (the
     * fingerprint of the rows the form read) rows that are others by now are an error on the relation.
     *
     * @param  list<mixed>  $rows
     *
     * @throws ValidationException
     */
    private function writeRows(ResourceForm $form, HasManyRepeater $field, Model $record, bool $hasNone, array $rows, ?string $seen = null): void
    {
        $relation = $field->relationOf($record);
        $existing = [];

        if (! $hasNone) {
            foreach ($field->children($record, lock: true) as $child) {
                $existing[(int) $child->getKey()] = $child;
            }
        }

        if ($seen !== null && SharedRows::fingerprint(array_map(fn (Model $child): array => $field->formRow($child, Form::storedValue(...)), array_values($existing))) !== $seen) {
            throw ValidationException::withMessages([
                "children.{$field->relation}" => __('hata::resources.messages.rows_changed', ['label' => $form->labelFor($field)]),
            ]);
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

            if ($id !== null) {
                $kept[] = $id;
            }
        }

        $this->removeRows($form, $field, $record, array_values(array_diff(array_keys($existing), $kept)));

        foreach ($rows as $index => $row) {
            $row = is_array($row) ? $row : [];
            $child = isset($row['id']) && is_numeric($row['id']) ? $existing[(int) $row['id']] : $relation->make();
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
        }
    }

    /**
     * Deletes the record's rows of these keys in one query.
     *
     * @param  list<int>  $removed
     *
     * @throws ValidationException when a foreign key refuses, keyed by the relation
     */
    private function removeRows(ResourceForm $form, HasManyRepeater $field, Model $record, array $removed): void
    {
        if ($removed === []) {
            return;
        }

        try {
            $field->relationOf($record)->getQuery()->whereKey($removed)->delete();
        } catch (QueryException $exception) {
            // SQLSTATE class 23 is an integrity constraint; on a delete, a foreign key that still points at a row.
            if (! str_starts_with((string) $exception->getCode(), '23')) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                "children.{$field->relation}" => __('hata::resources.messages.rows_in_use', ['label' => $form->labelFor($field)]),
            ]);
        }
    }

    /**
     * On a `Searchable` model, the lowercased text of the `searchable()` fields and of the `searchable()` columns
     * that are the record's own attributes (`ResourceForm::searchTexts()`).
     *
     * @param  array<string, mixed>  $stored
     */
    private function fillSearchIndex(ResourceForm $form, Model $record, array $stored): void
    {
        if (! in_array(Searchable::class, class_uses_recursive($record), true) || ! method_exists($record, 'fillSearchIndex')) {
            return;
        }

        $record->fillSearchIndex($form->searchTexts($record, $stored));
    }

    /**
     * The date of the Publication card, read in the site's display timezone, as UTC.
     */
    private static function publishedAt(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return Date::parse($value, (string) config('hata.panel.timezone'))->utc()->toImmutable();
    }
}
