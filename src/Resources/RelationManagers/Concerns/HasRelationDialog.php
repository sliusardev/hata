<?php

namespace Hata\Resources\RelationManagers\Concerns;

use Closure;
use Hata\Actions\Action;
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
use LogicException;

/**
 * A relation manager's dialog: the form its create, edit, attach and associate draw in their slide-over (the runner's
 * modal, `OpensRelationDialog`), on the form core (`InteractsWithForm`, its fields in `data`) with a many-to-many's
 * `pivotForm()` under it in `pivot`. The form is the manager's own `form()` (`FormPlace::RelationManager`) or the related
 * resource's, saved through `SaveRecord` (its hooks, validation, `unique()`) with the tie to the parent (foreign key,
 * or morph type and id) fixed after the hooks and its field left out; an own form saves through the relation. Attach
 * and associate offer the records not yet related, searched over `$recordTitleAttribute` (50 a page).
 *
 * Which dialog is open, and the record it edits, is the runner's locked stack (`$mountedActions`: the manager's own
 * `create`, `attach`, `associate` in its header or `edit` on a row, at the bottom); the runner finds and checks the
 * action again on every call, and the edited record through the manager's query. Nothing is read or bound while no
 * dialog is open, and the form's state goes when it closes (`actionUnmounted()`).
 *
 * @internal part of `RelationManager`
 */
trait HasRelationDialog
{
    /**
     * The pivot's fields of a many-to-many (`pivotForm()`): field name → form value.
     *
     * @var array<string, mixed>
     */
    public array $pivot = [];

    private ?Form $boundPivotForm = null;

    private ?Model $dialogRecordModel = null;

    /**
     * The open dialog (the action at the bottom of the runner's stack, when it is the manager's own dialog,
     * `relationDialog()`: its create, attach or associate in its header, or edit on a row) and the key of the record it
     * edits; null while none is. A site's own action of the same name is never the dialog. Nothing is read while no
     * action is mounted; with one, the action the runner resolves for the request anyway.
     *
     * @return array{action: string, record: int|string|null}|null
     */
    private function dialog(): ?array
    {
        $mounted = $this->mountedActions[0] ?? null;

        if ($mounted === null) {
            return null;
        }

        $name = $mounted['name'];
        $placement = $mounted['context']['placement'] ?? null;
        $record = $mounted['context']['record'] ?? null;
        $known = match (true) {
            $placement === 'header' && in_array($name, ['create', 'attach', 'associate'], true) => ['action' => $name, 'record' => null],
            $placement === 'record' && $name === 'edit' && (is_int($record) || is_string($record)) => ['action' => 'edit', 'record' => $record],
            default => null,
        };

        if ($known === null) {
            return null;
        }

        $action = $this->resolvedMountedActions[0] ??= $this->mountedActionOrNull(0)?->arguments($mounted['arguments']);

        return $action !== null && method_exists($action, 'opensRelationDialog') && $action->opensRelationDialog() ? $known : null;
    }

    /**
     * The open dialog's action (`create`, `edit`, `attach`, `associate`); empty while none is.
     */
    private function dialogAction(): string
    {
        return $this->dialog()['action'] ?? '';
    }

    /**
     * Fills the open dialog as its action mounts (`mountUsing()`): the form for a new record, the record (and its
     * pivot), or the record to attach or associate.
     *
     * @internal `OpensRelationDialog`
     */
    public function openDialog(): void
    {
        $this->resetErrorBag();
        $this->dialogRecordModel = null;
        $this->boundForm = null;
        $this->boundPivotForm = null;
        $this->relatedSearch = [];
        $this->data = [];
        $this->pivot = [];
        $this->finished = false;

        $related = $this->dialogResource();
        $saved = $this->dialogAction() === 'edit' ? $this->dialogRecord() : null;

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
    }

    /**
     * When no dialog is open any more (its action saved, cancelled or closed): its form's state and errors go.
     */
    private function closeDialog(): void
    {
        if ($this->dialog() !== null || ($this->data === [] && $this->pivot === [])) {
            return;
        }

        $this->data = [];
        $this->pivot = [];
        $this->dialogRecordModel = null;
        $this->boundForm = null;
        $this->boundPivotForm = null;
        $keys = array_values(array_filter($this->getErrorBag()->keys(), fn (string $key): bool => str_starts_with($key, Form::STATE_PATH.'.') || str_starts_with($key, 'pivot.')));

        if ($keys !== []) {
            $this->resetErrorBag($keys);
        }
    }

    /**
     * Saves the open dialog on its Submit (the runner has found and checked its action again): an edited record must
     * still be in the manager's query (else it is gone and the dialog closes); the form and the pivot are validated
     * together and saved in one transaction. A validation error, or a refusal that names a field, keeps the dialog
     * open on its fields (`halt()`); another refusal keeps it open with a toast.
     *
     * @internal `OpensRelationDialog`
     */
    public function saveDialog(Action $action): string
    {
        $user = $this->listUser();
        $record = null;

        if ($this->dialogAction() === 'edit') {
            $record = $this->dialogRecord();

            if ($record === null) {
                $this->actionRecordGone([]);
                $action->cancel();
            }
        }

        try {
            $message = match ($this->dialogAction()) {
                'create', 'edit' => $this->saveRecord($user, $record),
                'attach', 'associate' => $this->saveLink(),
                default => abort(404),
            };
        } catch (ValidationException $exception) {
            $this->dialogErrors($exception->errors());
            $action->halt();
        } catch (ProtectedActionException $exception) {
            if ($exception->field !== null) {
                $this->dialogErrors([Form::STATE_PATH.'.'.$exception->field => [$exception->getMessage()]]);
            } else {
                Notification::refused($exception)->send();
            }

            $action->halt();
        } catch (FormCardFailed $failure) {
            throw $failure->original();
        }

        return $this->changed($message);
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
     *
     * @internal `OpensRelationDialog`
     */
    public function dialogHeading(): string
    {
        $label = $this->relatedResource()?->modelLabel() ?? $this->getTitle();

        return match ($this->dialogAction()) {
            'edit' => (string) __('hata::resources.relations.modal.edit', ['title' => ($record = $this->dialogRecord()) !== null ? $this->recordTitle($record) : $label]),
            'attach' => (string) __('hata::resources.relations.modal.attach', ['label' => $label]),
            'associate' => (string) __('hata::resources.relations.modal.associate', ['label' => $label]),
            default => (string) __('hata::resources.relations.modal.create', ['label' => $label]),
        };
    }

    /**
     * The line under the heading of a create or an edit: the parent record it is of.
     *
     * @internal `OpensRelationDialog`
     */
    public function dialogDescription(): ?string
    {
        return in_array($this->dialogAction(), ['create', 'edit'], true)
            ? (string) __('hata::resources.relations.modal.of', ['title' => $this->owner()->getRecordTitle($this->ownerRecord())])
            : null;
    }

    /**
     * Submit's label: Attach or Associate, else Save.
     *
     * @internal `OpensRelationDialog`
     */
    public function dialogSubmitLabel(): string
    {
        return in_array($this->dialogAction(), ['attach', 'associate'], true) ? 'hata::actions.'.$this->dialogAction() : 'hata::forms.save';
    }

    /**
     * Whether the dialog draws its main form (not on a many-to-many's pivot-only edit).
     */
    public function dialogHasForm(): bool
    {
        return $this->form->declaredFields() !== [];
    }

    /**
     * The pivot's form of the open dialog, bound to `pivot`: on a many-to-many's attach and edit with `pivotForm()`.
     */
    public function pivotFormInstance(): ?Form
    {
        if (! in_array($this->dialogAction(), ['attach', 'edit', 'create'], true) || ! $this->relationKind()->isManyToMany() || $this->pivotForm() === []) {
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
            $this->dialogAction() === 'attach', $this->dialogAction() === 'associate' => $this->labelled(Form::make([$this->linkSelect()], FormPlace::RelationManager, $where)),
            $this->dialogAction() === '', $this->dialogPivotOnly() => Form::make([], FormPlace::RelationManager, $where),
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

            $lines = [$this->translationKey("fields.{$name}")];

            if ($related !== null) {
                $lines[] = $related->translationKey("fields.{$name}");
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
        $related = $this->dialogResource();

        return new FormContext(
            $related?->target() ?? $this->target(),
            $related?->contentType(),
            $this->listUser(),
            $this->dialogAction() === 'create',
            $related,
            null,
            $this->dialogAction() === 'edit' ? $this->dialogRecord() : null,
            null,
            in_array($this->dialogAction(), ['create', 'edit'], true) ? array_keys($this->tieAttributes()) : [],
        );
    }

    protected function formRecord(): ?Model
    {
        return $this->dialogAction() === 'edit' ? $this->dialogRecord() : null;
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
        if ($this->dialog() !== null) {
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
        return $this->dialogAction() === '';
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

        if ($this->dialogPivotOnly()) {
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

        $related = $this->dialogResource();

        if ($related !== null) {
            $saved = app(SaveRecord::class)->handle($user, $related, $record, $this->data, $relation instanceof BelongsToMany ? $attachOrUpdatePivot : null, fixed: $this->tieAttributes());
        } else {
            $state = $this->form->getState();
            $saved = DB::transaction(function () use ($record, $state, $attachOrUpdatePivot): Model {
                $model = $record ?? $this->newModel();
                $model->forceFill($state)->forceFill($this->tieAttributes())->save();
                $this->form->recordMediaUsages($model, $state);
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
     * Puts the errors on the dialog's fields (`data.<name>`, `pivot.<name>`).
     *
     * @param  array<string, array<int, string>>  $errors
     */
    private function dialogErrors(array $errors): void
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
    private function dialogRecord(): ?Model
    {
        $key = $this->dialog()['record'] ?? null;

        if ($key === null) {
            return null;
        }

        if ($this->dialogRecordModel !== null && (string) $this->dialogRecordModel->getKey() === (string) $key) {
            return $this->dialogRecordModel;
        }

        $query = $this->recordQuery();

        if (! static::keyFits($query->getModel(), $key)) {
            return null;
        }

        $relation = $this->ownerRelation();

        if ($relation instanceof BelongsToMany) {
            // within the manager's query, then read with its pivot's columns
            if (! $query->whereKey($key)->exists()) {
                return null;
            }

            return $this->dialogRecordModel = $relation->whereKey($key)->first();
        }

        return $this->dialogRecordModel = $query->whereKey($key)->first();
    }

    /**
     * The related resource whose form the dialog draws and saves with; null with the manager's own form, on a pivot-only
     * edit, and on attach or associate.
     */
    private function dialogResource(): ?Resource
    {
        if (! in_array($this->dialogAction(), ['create', 'edit'], true) || static::declaresForm() || $this->dialogPivotOnly()) {
            return null;
        }

        return $this->mode() === RelationManagerMode::Modal ? $this->relatedResource() : null;
    }

    /**
     * Whether the dialog edits a many-to-many's pivot alone.
     */
    private function dialogPivotOnly(): bool
    {
        if ($this->dialogAction() !== 'edit') {
            return false;
        }

        $record = $this->dialogRecord();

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
