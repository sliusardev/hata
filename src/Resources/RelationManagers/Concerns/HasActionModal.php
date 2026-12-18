<?php

namespace Hata\Resources\RelationManagers\Concerns;

use Closure;
use Hata\Actions\Action;
use Hata\Actions\ActionList;
use Hata\Actions\Resources\SaveRecord;
use Hata\Contracts\HataUser;
use Hata\Exceptions\FormCardFailed;
use Hata\Exceptions\ProtectedActionException;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Select;
use Hata\Forms\Form;
use Hata\Forms\FormPlace;
use Hata\Notifications\Notification;
use Hata\Resources\RelationManagers\RelationManagerMode;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Localization\Language;
use Hata\Support\Resources\ResourceSearch;
use Hata\Support\Translation\VendorTranslations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphOneOrMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use LogicException;

/**
 * A relation manager's dialog (a Flux flyout): the automatic `create`, `edit`, `attach` and `associate` of its modal
 * mode, on the form core (`InteractsWithForm`, its fields in `data`) with a many-to-many's `pivotForm()` beside it in
 * `pivot`. The form is the manager's own `form()` (`FormPlace::RelationManager`) or the related resource's, saved
 * through `SaveRecord` (its hooks, validation, `unique()`) with the tie to the parent (foreign key, or morph type and
 * id) fixed after the hooks and its field left out; an own form saves through the relation. Attach and associate offer
 * the records not yet related, searched over `$recordTitleAttribute` (50 a page).
 *
 * The action and the record being edited are locked: a save checks again that the action is one the user may run
 * here and the record is in the manager's query, then saves. Nothing is read or bound while the dialog is closed.
 *
 * @internal part of `RelationManager`
 */
trait HasActionModal
{
    /**
     * The open dialog's action (`create`, `edit`, `attach`, `associate`); empty while closed.
     */
    #[Locked]
    public string $modalAction = '';

    /**
     * The key of the record the dialog edits; null otherwise.
     */
    #[Locked]
    public int|string|null $modalRecordKey = null;

    public bool $showActionModal = false;

    /**
     * The pivot's fields of a many-to-many (`pivotForm()`): field name → form value.
     *
     * @var array<string, mixed>
     */
    public array $pivot = [];

    private ?Form $boundPivotForm = null;

    private ?Model $modalRecordModel = null;

    /**
     * Opens the dialog for an automatic action the user was allowed to run: the form filled for a new record, the
     * record (and its pivot), or the record to attach or associate.
     *
     * @internal
     */
    public function openActionModal(string $action, ?Model $record = null): void
    {
        $this->resetErrorBag();
        $this->modalAction = $action;
        $this->modalRecordKey = $record?->getKey();
        $this->modalRecordModel = null;
        $this->boundForm = null;
        $this->boundPivotForm = null;
        $this->relatedSearch = [];
        $this->data = [];
        $this->pivot = [];
        $this->finished = false;

        $related = $this->modalResource();
        $saved = $action === 'edit' ? $this->modalRecord() : null;

        if ($related !== null) {
            $related->beforeFill($saved);
            $this->form->fill($saved, $saved !== null ? fn (array $data): array => $related->mutateFormDataBeforeFill($data, $saved) : null);
            $this->data = $related->afterFill($this->data, $saved);
            $this->decideRelatedModes();
        } else {
            $this->form->fill($saved);
        }

        if ($this->pivotFormInstance() !== null) {
            $pivot = $saved?->getRelation('pivot');
            $this->pivotFormInstance()->fill($pivot instanceof Model ? $pivot->getAttributes() : null);
        }

        $this->showActionModal = true;
    }

    /**
     * Closes the dialog and forgets its state.
     */
    public function closeActionModal(): void
    {
        $this->showActionModal = false;
        $this->modalAction = '';
        $this->modalRecordKey = null;
        $this->modalRecordModel = null;
        $this->data = [];
        $this->pivot = [];
        $this->resetErrorBag();
    }

    /**
     * Closed by the user (Escape, the close button): the state goes with it.
     */
    public function updatedShowActionModal(bool $open): void
    {
        if (! $open) {
            $this->closeActionModal();
        }
    }

    /**
     * Saves the open dialog: the action must still be one the user may run here (404/403) and an edited record in the
     * manager's query (else it is gone), then the form and the pivot are validated together and saved in one
     * transaction.
     */
    public function save(): void
    {
        $this->authorizeList();

        abort_if($this->modalAction === '', 404);

        $user = $this->listUser();
        $record = null;

        if ($this->modalAction === 'edit') {
            $record = $this->modalRecord();

            if ($record === null) {
                $this->closeActionModal();
                $this->actionRecordGone([]);

                return;
            }

            $edit = ActionList::of($this->compiledActions('record'))->find('edit') ?? abort(404);
            abort_unless($edit->livewire($this)->listContext($this->listContext())->record($record)->isVisibleForUser(), 403);
        } else {
            abort_unless(in_array($this->modalAction, array_map(fn (Action $action): string => $action->getName(), $this->headerActions()), true), 404);
        }

        $this->resetErrorBag();

        try {
            $message = match ($this->modalAction) {
                'create', 'edit' => $this->saveRecord($user, $record),
                'attach', 'associate' => $this->saveLink(),
                default => abort(404),
            };
        } catch (ValidationException $exception) {
            $this->showModalErrors($exception->errors());

            return;
        } catch (ProtectedActionException $exception) {
            if ($exception->field !== null) {
                $this->showModalErrors([Form::STATE_PATH.'.'.$exception->field => [$exception->getMessage()]]);
            } else {
                Notification::refused($exception)->send();
            }

            return;
        } catch (FormCardFailed $failure) {
            throw $failure->original();
        }

        $this->closeActionModal();
        $this->changed($message);
        Notification::make()->title($message)->success()->send();
        $this->forgetList();
    }

    /**
     * The dialog has no leave-page flow: "Save and go" is not one of its calls.
     */
    public function saveAndGo(string $url): void
    {
        abort(404);
    }

    /**
     * The dialog's heading.
     */
    public function modalHeading(): string
    {
        $label = $this->relatedResource()?->modelLabel() ?? $this->getTitle();

        return match ($this->modalAction) {
            'edit' => (string) __('hata::resources.relations.modal.edit', ['title' => ($record = $this->modalRecord()) !== null ? $this->recordTitle($record) : $label]),
            'attach' => (string) __('hata::resources.relations.modal.attach', ['label' => $label]),
            'associate' => (string) __('hata::resources.relations.modal.associate', ['label' => $label]),
            default => (string) __('hata::resources.relations.modal.create', ['label' => $label]),
        };
    }

    /**
     * Whether the dialog draws its main form (not on a many-to-many's pivot-only edit).
     */
    public function modalHasForm(): bool
    {
        return $this->form->declaredFields() !== [];
    }

    /**
     * The pivot's form of the open dialog, bound to `pivot`: on a many-to-many's attach and edit with `pivotForm()`.
     */
    public function pivotFormInstance(): ?Form
    {
        if (! in_array($this->modalAction, ['attach', 'edit', 'create'], true) || ! $this->relationKind()->isManyToMany() || $this->pivotForm() === []) {
            return null;
        }

        return $this->boundPivotForm ??= $this->labelled(Form::make($this->pivotForm(), FormPlace::RelationPivot, 'the pivot form of the relation manager ['.static::class.']'))
            ->statePath('pivot')
            ->livewire($this, fn (): FormContext => $this->formContext());
    }

    /**
     * Refuses, on the manager's first request rather than when a dialog opens, an own `form()` or a `pivotForm()` that
     * cannot work here (`Form::make()` at their places), and a pivot field whose column the relationship does not read
     * (`withPivot()`): it would open empty and save null.
     *
     * @throws InvalidArgumentException naming the field
     */
    protected function checkForms(): void
    {
        $where = 'the relation manager ['.static::class.']';

        if (static::declaresForm()) {
            Form::make($this->form(), FormPlace::RelationManager, $where);
        }

        if ($this->pivotForm() === []) {
            return;
        }

        $relation = $this->ownerRecord()->{static::getRelationshipName()}();

        if (! $relation instanceof BelongsToMany) {
            throw new InvalidArgumentException('The relation manager ['.static::class.'] declares pivotForm(), but its relationship ['.static::getRelationshipName().'] is not a many-to-many: it has no pivot row. Remove pivotForm().');
        }

        $columns = $relation->getPivotColumns();

        foreach (Form::make($this->pivotForm(), FormPlace::RelationPivot, 'the pivot form of '.$where)->declaredFields() as $field) {
            if (! in_array($field->name, $columns, true)) {
                throw new InvalidArgumentException("The field [{$field->name}] of the pivot form of {$where} is not a column the relationship [".static::getRelationshipName().'] reads: add it to withPivot(), or remove the field.');
            }
        }
    }

    /**
     * The records the attach or associate select may choose: the related resource's (or model's) not yet related to
     * the parent, searched as a relationship `Select` searches (`ResourceSearch::narrow()`: the search index of a
     * `Searchable` model, else the title attribute, case-insensitive in any alphabet, `%` and `_` taken literally), 50
     * at most, by title.
     *
     * @return array<int|string, string>
     */
    public function linkableOptions(string $search): array
    {
        $attribute = $this->linkTitleAttribute();
        $query = $this->linkableQuery();
        $search = trim($search);

        if ($search !== '') {
            ResourceSearch::narrow($query, $search, $attribute);
        }

        return $query->orderBy($query->getModel()->qualifyColumn($attribute))
            ->limit(Select::SEARCH_RESULTS_LIMIT)
            ->get()
            ->mapWithKeys(fn (Model $record): array => [$record->getKey() => $this->recordTitle($record)])
            ->all();
    }

    protected function makeForm(): Form
    {
        $where = 'the relation manager ['.static::class.']';

        return match (true) {
            $this->modalAction === 'attach', $this->modalAction === 'associate' => $this->labelled(Form::make([$this->linkSelect()], FormPlace::RelationManager, $where)),
            $this->modalAction === '', $this->modalPivotOnly() => Form::make([], FormPlace::RelationManager, $where),
            static::declaresForm() => $this->labelled(Form::make($this->form(), FormPlace::RelationManager, $where)),
            $this->relatedResource() !== null => ResourceForm::for($this->relatedResource()),
            default => Form::make([], FormPlace::RelationManager, $where),
        };
    }

    /**
     * Labels the manager's own `form()` and `pivotForm()` (`Form::labelsUsing()`): a field's `label()`, else the site's
     * `hata_resources.<owner key>.relations.<relationship>.fields.<name>`, else, with a related resource, its
     * `hata_resources.<related key>.fields.<name>` (the lines its own form reads), else the headline of the field's
     * name (`phone_number` → "Phone Number"), never a raw key. A relationship field is named by its relation
     * (`ResourceForm::labelName()`). A `Placeholder`'s heading is its `label()`, else the first of those lines, else none.
     */
    private function labelled(Form $form): Form
    {
        $lines = function (string $name): array {
            $related = $this->relatedResource();

            $lines = ['hata_resources.'.$this->ownerResource.'.relations.'.static::$relationship.'.fields.'.$name];

            if ($related !== null) {
                $lines[] = 'hata_resources.'.$related->key().'.fields.'.$name;
            }

            return $lines;
        };
        $found = function (string $name) use ($lines): ?string {
            foreach ($lines($name) as $line) {
                if (Lang::has($line)) {
                    return $line;
                }
            }

            return null;
        };

        return $form->labelsUsing(
            function (Field $field) use ($found): string {
                $name = ResourceForm::labelName($field);
                $line = $field->labelKey ?? $found($name);

                return $line !== null ? VendorTranslations::fieldLabel($line) : Str::headline($name);
            },
            function (Placeholder $field) use ($found): ?string {
                if ($field->labelKey !== null) {
                    return $field->heading();
                }

                $line = $found($field->name);

                return $line !== null ? VendorTranslations::label($line) : null;
            },
            fn (Field $field): string => $field->labelKey ?? $found(ResourceForm::labelName($field)) ?? $lines(ResourceForm::labelName($field))[0],
        );
    }

    protected function formContext(): FormContext
    {
        $related = $this->modalResource();

        return new FormContext(
            $related?->target() ?? $this->target(),
            $related?->contentType(),
            $this->listUser(),
            $this->modalAction === 'create',
            $related,
            null,
            $this->modalAction === 'edit' ? $this->modalRecord() : null,
            null,
            in_array($this->modalAction, ['create', 'edit'], true) ? array_keys($this->tieAttributes()) : [],
        );
    }

    protected function formRecord(): ?Model
    {
        return $this->modalAction === 'edit' ? $this->modalRecord() : null;
    }

    /**
     * After the manager's mount: nothing to fill while the dialog is closed (the form is filled when it opens).
     */
    public function mountInteractsWithForm(): void {}

    /**
     * Before a render: the dialog's files and saved state only while it is open.
     */
    public function renderingInteractsWithForm(): void
    {
        if ($this->modalAction !== '') {
            $this->renderingForm();
        }
    }

    protected function choosingResource(): Resource
    {
        return $this->relatedResource() ?? throw new LogicException('The relation manager ['.static::class.'] has no related resource.');
    }

    protected function choosingStored(): ?Model
    {
        return $this->formRecord();
    }

    protected function choosingRecord(): ?Model
    {
        return $this->formRecord();
    }

    protected function choosingReadOnly(): bool
    {
        return $this->modalAction === '';
    }

    protected function choosingLanguage(): Language
    {
        return app(ContentLocales::class)->language(app(ContentLocales::class)->defaultCode());
    }

    protected function choosingUser(): HataUser
    {
        return $this->listUser();
    }

    /**
     * The attributes that tie a record of a `hasMany` or `morphMany` to the parent: its foreign key, and morph type.
     *
     * @return array<string, mixed>
     */
    private function tieAttributes(): array
    {
        $relation = $this->ownerRelation();

        if (! $relation instanceof HasOneOrMany) {
            return [];
        }

        return [
            $relation->getForeignKeyName() => $relation->getParentKey(),
            ...($relation instanceof MorphOneOrMany ? [$relation->getMorphType() => $relation->getMorphClass()] : []),
        ];
    }

    /**
     * Creates or edits the dialog's record (and its pivot), in one transaction.
     */
    private function saveRecord(HataUser $user, ?Model $record): string
    {
        $pivotForm = $this->pivotFormInstance();
        $pivot = $pivotForm !== null ? $this->validated(fn (): array => $pivotForm->validateState($this->pivot, $record), fn () => $this->form->validateState($this->data, $record)) : [];
        $relation = $this->ownerRelation();
        $isNew = $record === null;

        if ($this->modalPivotOnly()) {
            assert($relation instanceof BelongsToMany && $record !== null);
            $relation->updateExistingPivot($record->getKey(), $pivot);

            return (string) __('hata::resources.relations.messages.saved', ['title' => $this->recordTitle($record)]);
        }

        $attachOrUpdatePivot = function (Model $saved) use ($relation, $pivot, $isNew): void {
            if (! $relation instanceof BelongsToMany) {
                return;
            }

            $isNew ? $relation->attach($saved->getKey(), $pivot) : ($pivot !== [] ? $relation->updateExistingPivot($saved->getKey(), $pivot) : null);
        };

        $related = $this->modalResource();

        if ($related !== null) {
            $saved = app(SaveRecord::class)->handle($user, $related, $record, $this->data, $relation instanceof BelongsToMany ? $attachOrUpdatePivot : null, fixed: $this->tieAttributes());
        } else {
            $state = $this->form->getState();
            $saved = DB::transaction(function () use ($record, $state, $attachOrUpdatePivot): Model {
                $model = $record ?? $this->newModel();
                $model->forceFill($state)->forceFill($this->tieAttributes())->save();
                $attachOrUpdatePivot($model);

                return $model;
            });
        }

        return (string) __($isNew ? 'hata::resources.relations.messages.created' : 'hata::resources.relations.messages.saved', ['title' => $this->recordTitle($saved)]);
    }

    /**
     * Attaches or associates the chosen record: one the select may still choose (else an error on the field).
     */
    private function saveLink(): string
    {
        $pivotForm = $this->pivotFormInstance();
        // both forms validated once each, their errors shown together
        [$state, $pivot] = $this->validatedTogether(fn (): array => $this->form->getState(), fn (): array => $pivotForm?->validateState($this->pivot) ?? []);
        $key = $state['recordId'] ?? null;
        $refused = fn (): ValidationException => ValidationException::withMessages([Form::STATE_PATH.'.recordId' => __('hata::resources.relations.modal.not_linkable')]);

        // the parent's row locked while the choice is read again and linked, so a second submit of the same choice
        // (a double click, two tabs) waits and then finds it linked; a pivot's unique key still refuses it, as text
        try {
            return DB::transaction(function () use ($key, $pivot, $refused): string {
                $parent = $this->ownerRecord();
                $parent->newQuery()->whereKey($parent->getKey())->lockForUpdate()->first();
                $model = $this->linkableQuery()->getModel();
                $record = (is_int($key) || is_string($key)) && static::keyFits($model, $key) ? $this->linkableQuery()->whereKey($key)->first() : null;

                if ($record === null) {
                    throw $refused();
                }

                $relation = $this->ownerRelation();

                if ($relation instanceof BelongsToMany) {
                    $relation->syncWithoutDetaching([$record->getKey() => $pivot]);

                    return (string) __('hata::resources.relations.messages.attached', ['title' => $this->recordTitle($record)]);
                }

                $record->forceFill($this->tieAttributes())->save();

                return (string) __('hata::resources.relations.messages.associated', ['title' => $this->recordTitle($record)]);
            });
        } catch (UniqueConstraintViolationException) {
            throw $refused();
        }
    }

    /**
     * Runs a validation; when it fails, the other one too, so both forms show their errors at once.
     *
     * @param  Closure(): array<string, mixed>  $validate
     * @param  (Closure(): mixed)|null  $also
     * @return array<string, mixed>
     */
    private function validated(Closure $validate, ?Closure $also): array
    {
        try {
            return $validate();
        } catch (ValidationException $exception) {
            $errors = $exception->errors();

            try {
                $also !== null ? $also() : null;
            } catch (ValidationException $other) {
                $errors = [...$other->errors(), ...$errors];
            }

            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Runs both validations, each once, and fails with the errors of both.
     *
     * @param  Closure(): array<string, mixed>  $first
     * @param  Closure(): array<string, mixed>  $second
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function validatedTogether(Closure $first, Closure $second): array
    {
        $errors = [];
        $results = [[], []];

        foreach ([$first, $second] as $index => $validate) {
            try {
                $results[$index] = $validate();
            } catch (ValidationException $exception) {
                $errors = [...$errors, ...$exception->errors()];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $results;
    }

    /**
     * @param  array<string, array<int, string>>  $errors
     */
    private function showModalErrors(array $errors): void
    {
        foreach ($errors as $key => $messages) {
            foreach ($messages as $message) {
                $this->addError($key, $message);
            }
        }

        $this->formErrorRound++;
    }

    /**
     * The record the dialog edits, read through the manager's query with its pivot; null when it is gone.
     */
    private function modalRecord(): ?Model
    {
        if ($this->modalRecordKey === null) {
            return null;
        }

        if ($this->modalRecordModel !== null) {
            return $this->modalRecordModel;
        }

        $query = $this->recordQuery();

        if (! static::keyFits($query->getModel(), $this->modalRecordKey)) {
            return null;
        }

        $relation = $this->ownerRelation();

        if ($relation instanceof BelongsToMany) {
            // within the manager's query, then read with its pivot's columns
            if (! $query->whereKey($this->modalRecordKey)->exists()) {
                return null;
            }

            return $this->modalRecordModel = $relation->whereKey($this->modalRecordKey)->first();
        }

        return $this->modalRecordModel = $query->whereKey($this->modalRecordKey)->first();
    }

    /**
     * The related resource whose form the dialog draws and saves with; null with the manager's own form, on a pivot-only
     * edit, and on attach or associate.
     */
    private function modalResource(): ?Resource
    {
        if (! in_array($this->modalAction, ['create', 'edit'], true) || static::declaresForm() || $this->modalPivotOnly()) {
            return null;
        }

        return $this->mode() === RelationManagerMode::Modal ? $this->relatedResource() : null;
    }

    /**
     * Whether the dialog edits a many-to-many's pivot alone.
     */
    private function modalPivotOnly(): bool
    {
        if ($this->modalAction !== 'edit') {
            return false;
        }

        $record = $this->modalRecord();

        return $record !== null && $this->editsPivotOnly($record, $this->listUser());
    }

    /**
     * The select of the record to attach or associate: with fewer choices than one search answers
     * (`Select::SEARCH_RESULTS_LIMIT`) they are its options, all in the page (searched in the browser above seven, as
     * any select); with more, it searches on the server as the user types. One query while the dialog is open.
     */
    private function linkSelect(): Select
    {
        $select = Select::make('recordId')
            ->label($this->relatedResource()?->modelLabel() ?? $this->getTitle())
            ->required();
        $first = $this->linkableOptions('');

        if (count($first) < Select::SEARCH_RESULTS_LIMIT) {
            return $select->options($first);
        }

        return $select
            ->getSearchResultsUsing(fn (string $search): array => $this->linkableOptions($search))
            ->getOptionLabelUsing(function (mixed $value): ?string {
                $model = $this->linkableQuery()->getModel();
                $record = (is_int($value) || is_string($value)) && $value !== '' && static::keyFits($model, $value) ? $this->linkableQuery()->whereKey($value)->first() : null;

                return $record !== null ? $this->recordTitle($record) : null;
            });
    }

    /**
     * The records attach or associate may choose: the related resource's records (else the model's) not related to the
     * parent yet.
     *
     * @return Builder<Model>
     */
    private function linkableQuery(): Builder
    {
        $relation = $this->ownerRelation();
        $related = $this->relatedResource();
        /** @var Builder<Model> $query */
        $query = $related !== null ? $related->recordQuery() : $relation->getRelated()->newQuery();
        $model = $query->getModel();

        if ($relation instanceof BelongsToMany) {
            return $query->whereNotIn($model->qualifyColumn($relation->getRelatedKeyName()), $relation->newPivotQuery()->select($relation->getRelatedPivotKeyName()));
        }

        assert($relation instanceof HasOneOrMany);
        $tie = $this->tieAttributes();

        return $query->where(function (Builder $query) use ($tie, $model): void {
            $query->whereNot(function (Builder $query) use ($tie, $model): void {
                foreach ($tie as $column => $value) {
                    $query->where($model->qualifyColumn($column), $value);
                }
            });

            foreach (array_keys($tie) as $column) {
                $query->orWhereNull($model->qualifyColumn($column));
            }
        });
    }

    /**
     * The attribute the attach or associate select searches and orders by.
     *
     * @throws LogicException when neither the manager nor the related resource names one
     */
    private function linkTitleAttribute(): string
    {
        return static::$recordTitleAttribute
            ?? $this->relatedResource()?->recordTitleAttribute()
            ?? throw new LogicException('The relation manager ['.static::class.'] attaches or associates records, but has no $recordTitleAttribute to search them by: declare protected static ?string $recordTitleAttribute = \'name\'.');
    }

    /**
     * The relation on the parent record.
     *
     * @return Relation<Model, Model, mixed>
     */
    private function ownerRelation(): Relation
    {
        $relation = $this->ownerRecord()->{static::$relationship}();
        assert($relation instanceof Relation);

        return $relation;
    }
}
