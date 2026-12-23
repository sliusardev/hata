<?php

namespace Hata\Actions;

use Closure;
use Hata\Actions\Concerns\ActsOnResourceRecords;
use Hata\Actions\Resources\SaveRecord;
use Hata\Contracts\HataUser;
use Hata\Enums\EntryStatus;
use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\Terms;
use Hata\Resources\Concerns\HasAuthor;
use Hata\Resources\NewTranslation;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Evaluator;
use Hata\Support\Resources\RecordTrash;
use Hata\Support\Resources\TranslationGroup;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Replicate (Filament's `ReplicateAction`, `replicate`): a copy of the record, saved as a new record through
 * `SaveRecord` in one transaction, then its edit page (`successRedirectUrl()`, given `$replica`). Off by default in
 * a resource's rows and its edit page's header; `'replicate' => true` in the override map turns it on. For a user who
 * may create on the record's resource; never in a trash, never for a trashed record. Asks first.
 *
 * What is copied: the original's edit-form state (as the edit page fills it: every field, a relationship `Repeater`'s
 * rows without their ids, media fields as references to the same library files), the model's columns outside the
 * form (the original's `replicate()` attributes), and the values of the fields a new record's form does not take
 * (disabled or hidden on the create form for this user), both through `SaveRecord`'s `$fixed`. Not copied: the key,
 * timestamps, the translation group (the copy starts its own, in the original's language: no translations), the slug
 * and path of a resource with public pages (made anew from the title, unique, decision 110), the publication where the
 * form sets it (a draft, no date), the trash column, the author (the copy's is the actor), the model's `$hidden`
 * attributes (form fields too) and what `excludeAttributes()` names (its form fields too). Relations
 * the form does not hold are copied when `relationships()` lists them: a has-many's rows replicated, a many-to-many's
 * pivot rows re-attached as they are.
 */
class ReplicateAction extends Action
{
    use ActsOnResourceRecords;

    /**
     * @var list<string>
     */
    protected array $excludedAttributes = [];

    /**
     * @var list<string>
     */
    protected array $copiedRelationships = [];

    protected ?Closure $beforeReplicaSaved = null;

    /**
     * The copy, once saved in this call (`$replica` in `successRedirectUrl()` and the notifications).
     */
    protected ?Model $replica = null;

    public static function getDefaultName(): ?string
    {
        return 'replicate';
    }

    protected function setUp(): void
    {
        $this->icon('document-duplicate')
            ->visible(self::outsideTrash())
            ->guard(fn (Model $record, HataUser $user, ?ListContext $context): bool => ! RecordTrash::isTrashed($record) && (self::ownerOf($context, $record, $this->resource)?->allows('create', $user) ?? false))
            ->requiresConfirmation()
            ->modalHeading('hata::resources.actions.replicate_heading')
            ->modalDescription(fn (Model $record, ?ListContext $context): string => (string) __('hata::resources.actions.replicate_confirm', ['title' => (string) self::ownerOf($context, $record, $this->resource)?->getRecordTitle($record)]))
            ->modalSubmitActionLabel('hata::actions.replicate')
            ->fillForm(fn (Model $record, ?ListContext $context): array => ($owner = self::ownerOf($context, $record, $this->resource)) !== null ? $this->formStateOf($owner, $record)['data'] : [])
            ->successRedirectUrl(fn (?Model $replica, ?ListContext $context): ?string => $replica === null ? null : self::ownerOf($context, $replica, $this->resource)?->getUrl('edit', ['record' => $replica->getKey()]))
            ->action(fn (Model $record, HataUser $user, ?ListContext $context, array $data): string => $this->replicate($record, $user, $context, $data));
    }

    /**
     * Attributes left out of the copy: a column, or a form field's name (its value is not copied either).
     *
     * @param  list<string>  $attributes
     */
    public function excludeAttributes(array $attributes): static
    {
        $this->excludedAttributes = $attributes;

        return $this;
    }

    /**
     * Relations the form does not hold that the copy takes along (a has-many's rows replicated, a many-to-many's
     * pivot rows re-attached). A relation the form holds (a relationship `Repeater`, `CheckboxList`, terms) comes
     * with the form and may not be listed (`LogicException` on the call).
     *
     * @param  list<string>  $relationships
     */
    public function relationships(array $relationships): static
    {
        $this->copiedRelationships = $relationships;

        return $this;
    }

    /**
     * Called before the copy is saved with `$replica` (the unsaved model, its columns outside the form) and `$data`
     * (the form's state of the copy): it may change the replica, and what it returns as an array becomes the data.
     */
    public function beforeReplicaSaved(?Closure $callback): static
    {
        $this->beforeReplicaSaved = $callback;

        return $this;
    }

    public function evaluate(mixed $value, array $named = [], array $typed = []): mixed
    {
        // only once there is a copy: an untyped closure parameter read by its place keeps its place before
        return parent::evaluate($value, $this->replica !== null ? [...$named, 'replica' => $this->replica] : $named, $typed);
    }

    /**
     * @param  array<string, mixed>  $given  the action's own form's values (`schema()`), over the copied state
     *
     * @throws ValidationException keyed by the copy's fields (`name`, `children.specs.0.name`, `address.slug`)
     */
    protected function replicate(Model $record, HataUser $user, ?ListContext $context, array $given): string
    {
        $owner = self::ownerOf($context, $record, $this->resource);

        if ($owner === null || RecordTrash::isTrashed($record) || ! $owner->allows('create', $user)) {
            throw new AuthorizationException;
        }

        $form = ResourceForm::for($owner);
        $this->assertCopiable($form, $record);

        $state = $this->formStateOf($owner, $record);
        // a field of a `$hidden` attribute (a password) starts empty, as on a new record
        $data = self::merged(Arr::except($state['data'], [...$this->excludedAttributes, ...$record->getHidden()]), $given);
        $excluded = $this->excluded($owner, $record);
        $replica = $record->replicate(array_values(array_unique([...$excluded, ...ResourceForm::storageColumns($form->valueFields())])));

        if ($this->beforeReplicaSaved !== null) {
            $changed = Evaluator::evaluate($this->beforeReplicaSaved, ['replica' => $replica, 'data' => $data, 'record' => $record, 'user' => $user, 'action' => $this], [Model::class => $replica, HataUser::class => $user, Action::class => $this]);
            $data = is_array($changed) ? $changed : $data;
        }

        $fixed = [];

        foreach (array_keys($replica->getAttributes()) as $key) {
            $fixed[$key] = $replica->hasCast($key) ? $replica->getAttribute($key) : $replica->getAttributes()[$key];
        }

        // the form's columns a new record never takes from the form: the original's, as the copy's
        $fixed = [...$fixed, ...$this->keptFormValues($owner, $form, $record, $user, $excluded)];

        $relationships = $this->copiedRelationships;

        try {
            $copy = app(SaveRecord::class)->handle(
                $user,
                $owner,
                null,
                $data,
                $relationships === [] ? null : fn (Model $copy) => $this->copyRelationships($record, $copy, $relationships),
                $state['children'],
                $owner->isTranslatable() ? new NewTranslation((string) $record->getAttribute('locale')) : null,
                $owner->publishes() && $owner->publishesInForm() ? ['status' => EntryStatus::Draft->value, 'published_at' => null] : null,
                $owner->hasPublicPages() ? ['slug' => ''] : null,
                $fixed,
            );
        } catch (ValidationException $exception) {
            // the copy's errors as its own fields name them (an action's form takes `name`, not `data.name`)
            $errors = [];

            foreach ($exception->errors() as $key => $messages) {
                $errors[str_starts_with($key, 'data.') ? substr($key, 5) : $key] = $messages;
            }

            throw ValidationException::withMessages($errors);
        }

        $this->replica = $copy;

        return (string) __('hata::resources.messages.replicated', ['title' => $owner->getRecordTitle($record)]);
    }

    /**
     * The original's state as its edit page fills it (`beforeFill()`, the form's fill with
     * `mutateFormDataBeforeFill()`, `afterFill()`), and its relationship rows without their ids and
     * with their `unique()` sub-fields empty.
     *
     * @return array{data: array<string, mixed>, children: array<string, list<array<string, mixed>>>}
     */
    protected function formStateOf(Resource $resource, Model $record): array
    {
        $form = ResourceForm::for($resource);
        $resource->beforeFill($record);
        $data = $resource->afterFill($form->stateFor($record, fn (array $data): array => $resource->mutateFormDataBeforeFill($data, $record)), $record);
        $children = [];

        foreach ($form->inlineChildren() as $field) {
            $children[$field->relation] = array_map($field->copiedRow(...), $form->rowsOf($field, $record));
        }

        return ['data' => $data, 'children' => $children];
    }

    /**
     * What the copy never takes from the original, form field or not: the key and timestamps, the translation group and
     * language, the slug and path of a public resource, the publication, the trash column, the author (a new record's
     * is the actor), the model's `$hidden` attributes (a password hash, a remember token, 2FA secrets) and
     * `excludeAttributes()`.
     *
     * @return list<string>
     */
    protected function excluded(Resource $resource, Model $record): array
    {
        $except = [$record->getKeyName(), ...$record->getHidden(), ...$this->excludedAttributes];

        if ($record->usesTimestamps()) {
            $except = [...$except, ...array_filter([$record->getCreatedAtColumn(), $record->getUpdatedAtColumn()])];
        }

        if ($resource->isTranslatable()) {
            $except = [...$except, TranslationGroup::column($record), 'locale'];
        }

        if ($resource->hasPublicPages()) {
            $except = [...$except, 'slug', 'path'];
        }

        if ($resource->publishes()) {
            $except = [...$except, 'status', 'published_at'];
        }

        if ($resource->trashes()) {
            $except[] = RecordTrash::attribute($record);
        }

        if (in_array(HasAuthor::class, class_uses_recursive($record), true)) {
            $except[] = 'author_id';
        }

        return array_values(array_unique($except));
    }

    /**
     * The original's values of the form's fields that a new record's form does not take (disabled or hidden on the
     * create form for this user: `SaveRecord` would leave them at their default), for `SaveRecord`'s `$fixed`: a column
     * whose every field is so, whole (`power`, `specs`); a field of a JSON column the form writes too, its key alone
     * (`specs->color`, when the original holds it). Never an `excluded()` column; a relationship `CheckboxList` or
     * terms field holds no column and is left out.
     *
     * @param  list<string>  $excluded
     * @return array<string, mixed>
     */
    protected function keptFormValues(Resource $resource, ResourceForm $form, Model $record, HataUser $user, array $excluded): array
    {
        $context = new FormContext($resource->target(), $resource->contentType(), $user, true, $resource, $resource->isTranslatable() ? (string) $record->getAttribute('locale') : null);
        $lists = $form->relationshipLists();
        $kept = [];
        $written = [];

        foreach ($form->valueFields() as $field) {
            if (in_array($field, $lists, true) || in_array(ResourceForm::storageColumn($field), $excluded, true) || in_array($field->name, $excluded, true)) {
                continue;
            }

            if ($form->isFieldDisabled($field, null, $context) || $form->isFieldHidden($field, null, $context)) {
                $kept[] = $field;
            } else {
                $written[ResourceForm::storageColumn($field)] = true;
            }
        }

        $values = [];

        foreach ($kept as $field) {
            $column = ResourceForm::storageColumn($field);
            $key = ResourceForm::storageKey($field);

            if (! isset($written[$column])) {
                if (array_key_exists($column, $record->getAttributes())) {
                    $values[$column] = $record->hasCast($column) ? $record->getAttribute($column) : $record->getAttributes()[$column];
                }

                continue;
            }

            if ($key !== null) {
                $json = $record->getAttribute($column);
                $json = is_string($json) ? json_decode($json, true) : $json;

                if (is_array($json) && Arr::has($json, $key)) {
                    $values[$column.'->'.str_replace('.', '->', $key)] = Arr::get($json, $key);
                }
            }
        }

        return $values;
    }

    /**
     * @throws LogicException when a listed relation is one the form holds, or one the copy cannot take
     */
    protected function assertCopiable(ResourceForm $form, Model $record): void
    {
        $held = [
            ...array_map(fn ($field): string => $field->relation, $form->inlineChildren()),
            ...array_map(fn (CheckboxList|Terms $field): string => $field instanceof CheckboxList ? (string) $field->relation : $field->name, $form->relationshipLists()),
        ];

        foreach ($this->copiedRelationships as $name) {
            if (in_array($name, $held, true)) {
                throw new LogicException("The action [replicate] lists the relation [{$name}] in relationships(), but the form holds it and copies it already: take it out of relationships().");
            }

            $relation = method_exists($record, $name) ? $record->{$name}() : null;

            if (! $relation instanceof HasOneOrMany && ! $relation instanceof BelongsToMany) {
                throw new LogicException('The action [replicate] lists ['.$name.'] in relationships(), which is no has-one, has-many or many-to-many relation of ['.$record::class.'].');
            }
        }
    }

    /**
     * Copies the listed relations to the copy, inside the save's transaction: a has-one or has-many's live rows
     * replicated under the copy, a many-to-many's pivot rows re-attached with every pivot column.
     *
     * @param  list<string>  $relationships
     */
    protected function copyRelationships(Model $record, Model $copy, array $relationships): void
    {
        foreach ($relationships as $name) {
            $relation = $record->{$name}();
            $target = $copy->{$name}();

            if ($relation instanceof BelongsToMany && $target instanceof BelongsToMany) {
                $rows = $relation->newPivotQuery()->get()->map(function (object $row) use ($relation, $copy): array {
                    $row = (array) $row;
                    unset($row['id']);
                    $row[$relation->getForeignPivotKeyName()] = $copy->getAttribute($relation->getParentKeyName());

                    return $row;
                })->all();

                if ($rows !== []) {
                    $target->newPivotStatement()->insert($rows);
                }

                continue;
            }

            if ($relation instanceof HasOneOrMany && $target instanceof HasOneOrMany) {
                foreach ($relation->get() as $child) {
                    $target->save($child->replicate());
                }
            }
        }
    }

    /**
     * The copied state with the action's form's values over it, key by key (a JSON column's keys merged).
     *
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $given
     * @return array<string, mixed>
     */
    private static function merged(array $state, array $given): array
    {
        foreach ($given as $key => $value) {
            $state[$key] = is_array($value) && ! array_is_list($value) && is_array($state[$key] ?? null) && ! array_is_list($state[$key])
                ? self::merged($state[$key], $value)
                : $value;
        }

        return $state;
    }
}
