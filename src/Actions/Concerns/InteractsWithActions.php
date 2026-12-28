<?php

namespace Hata\Actions\Concerns;

use Hata\Actions\Action;
use Hata\Actions\ActionGroup;
use Hata\Actions\ActionList;
use Hata\Actions\BulkAction;
use Hata\Actions\Exceptions\ActionNotFoundException;
use Hata\Actions\Exceptions\Halt;
use Hata\Actions\FieldTarget;
use Hata\Exceptions\ProtectedActionException;
use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\RowsField;
use Hata\Forms\Components\Select;
use Hata\Forms\Form;
use Hata\Forms\Get;
use Hata\Forms\RowsPath;
use Hata\Forms\Set;
use Hata\Livewire\Admin\Concerns\HasRows;
use Hata\Notifications\Notification;
use Hata\Support\Admin\Lists\ListContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The one runner of a component's actions (Filament's `InteractsWithActions`): every button calls
 * `mountAction(name, arguments, context)`, the stack `$mountedActions` holds what is mounted, and the modal
 * (`<x-hata::actions.modal />`) draws each mounted action that has one, the top one in front.
 *
 * The browser sends only a name, a context and arguments. The context says where the action lives
 * (`['placement' => 'header']`, `['placement' => 'record', 'table' => 'main', 'record' => <key>]`,
 * `['placement' => 'bulk', 'table' => 'main']`, `['placement' => 'toolbar', …]`, `['placement' => 'form']`,
 * `['placement' => 'field', 'form' => 'data'|'mountedActionsData.<n>', 'path' => …]`; a modal's footer action
 * `['placement' => 'modalFooter']`); the runner asks the component's own `placementActions()` for that placement's list
 * (once per request), picks the action by name (an unknown one is a 404), finds its record through the component's
 * own query (`actionRecord()`: a record that is gone is a danger toast), and checks `visible()`, `hidden()`,
 * `disabled()`, `authorize()` and Hata's guard (a 403), at the mount and again at the call, before anything runs.
 *
 * Without a modal the mount runs the action at once: one request. With one, the mount fills its form
 * (`mountedActionsData.<n>`, beside the page's own `data`) and the modal opens; Submit (`callMountedAction()`)
 * validates it, runs `before`, the action and `after`, sends the success notification, follows a redirect and
 * unmounts. `halt()` keeps the modal, `cancel()` closes it, a `ValidationException` shows on the form's fields,
 * `ProtectedActionException` is the refused toast. A footer action (or a field action in an action's form) mounts on
 * top; closing it returns to the one below with its data kept.
 *
 * A component that uses it implements `Hata\Actions\Contracts\HasActions`.
 */
trait InteractsWithActions
{
    use HasRows;

    /**
     * The mounted actions, the top last: their name, context, arguments and open step. Never the browser's to change.
     *
     * @var list<array{name: string, context: array<string, mixed>, arguments: array<string, mixed>, step: int}>
     */
    #[Locked]
    public array $mountedActions = [];

    /**
     * One form state per mounted action (`mountedActionsData.<n>`), bound by its modal's fields; validated by the
     * action's form before anything runs.
     *
     * @var array<int, array<string, mixed>>
     */
    public array $mountedActionsData = [];

    /**
     * The lists of this request, by placement and table.
     *
     * @var array<string, ActionList>
     */
    private array $resolvedActionLists = [];

    /**
     * The actions of the mounted stack resolved in this request, by their index.
     *
     * @var array<int, Action>
     */
    private array $resolvedMountedActions = [];

    /**
     * The fields field actions named in this request, by form and path (`fieldTarget()`).
     *
     * @var array<string, FieldTarget|null>
     */
    private array $fieldTargets = [];

    /**
     * The action that halted (`halt()`) in this request, for the tests' `assertActionHalted()`; never dehydrated.
     */
    private ?string $haltedActionName = null;

    /**
     * The state of an action form's hooked field before this request's updates (`afterStateUpdated()`'s `$old`), by
     * `<index>|<field>`.
     *
     * @var array<string, mixed>
     */
    private array $actionOldStates = [];

    /**
     * The action form fields whose `afterStateUpdated()` ran in this request, by `<index>|<field>`.
     *
     * @var array<string, true>
     */
    private array $actionHooksRan = [];

    /**
     * Whether this render drew the modals already (`<x-hata::actions.modal />` is in the page header and the table:
     * drawn once).
     */
    private bool $actionModalsDrawn = false;

    /**
     * The actions and groups of one placement of the component (`header`, `record`, `bulk`, `toolbar`, `form`, …),
     * through `ActionList::compile()`; an empty list for a placement the component has not.
     *
     * @param  array<string, mixed>  $context  the placement's context (its `table`)
     * @return list<Action|ActionGroup>
     */
    abstract protected function placementActions(string $placement, array $context): array;

    /**
     * The actions of one placement, once per request.
     *
     * @param  array<string, mixed>  $context
     */
    public function actionsIn(string $placement, array $context = []): ActionList
    {
        if ($placement === 'field') {
            return $this->resolvedActionLists[$this->fieldKey($context)] ??= ActionList::of($this->fieldActions($context));
        }

        $key = $placement.'|'.(is_scalar($context['table'] ?? null) ? (string) $context['table'] : '');

        return $this->resolvedActionLists[$key] ??= ActionList::of($this->placementActions($placement, $context));
    }

    /**
     * The actions of one placement as drawn for a record (or none): each given the component, the list's context and
     * the record, those the user may see; a group keeps the actions shown in it, and goes when none is.
     *
     * @param  array<string, mixed>  $context
     * @return list<Action|ActionGroup>
     */
    public function visibleActionsIn(string $placement, array $context = [], ?Model $record = null): array
    {
        $field = $placement === 'field' ? $this->fieldTarget($context) : null;

        if ($field !== null) {
            $prepare = fn (Action $action): Action => $this->prepareFieldAction($action, $context, $field);
        } else {
            $listContext = $this->actionListContext($context);
            // a header's and a form's actions are drawn for the component's own record (a record page's), as the
            // runner finds them
            $record ??= in_array($placement, ['header', 'form'], true) && ! array_key_exists('record', $context) ? $this->actionRecord($context) : null;
            $prepare = fn (Action $action): Action => $this->prepareAction($action, $listContext, $record);
        }

        $shown = [];

        foreach ($this->actionsIn($placement, $context)->all() as $item) {
            if ($item instanceof ActionGroup) {
                $actions = array_values(array_filter($item->getActions(), fn (Action $action): bool => $prepare($action)->isVisibleForUser()));

                if ($actions !== []) {
                    $shown[] = $item->withActions($actions);
                }

                continue;
            }

            if ($prepare($item)->isVisibleForUser()) {
                $shown[] = $item;
            }
        }

        return $shown;
    }

    /**
     * Mounts an action: finds it, checks it, and runs it at once when it has no modal; else fills its form and opens
     * its modal.
     *
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $context
     */
    public function mountAction(string $name, array $arguments = [], array $context = []): void
    {
        $this->authorizeActions();
        $context = $this->actionContext($context);
        $index = count($this->mountedActions);
        $action = $this->findCallableAction($name, $context, $index);

        if ($action === null) {
            return;
        }

        $this->mountedActions[] = ['name' => $name, 'context' => $context, 'arguments' => $arguments, 'step' => 0];
        $this->mountedActionsData[$index] = [];
        $this->resolvedMountedActions[$index] = $action->arguments($arguments);

        if (! $action->hasModal()) {
            $this->runMountedAction($index, $action);

            return;
        }

        try {
            $action->callHooks('beforeFormFilled');
            $action->mount($action->getForm($this, $this->mountedActionRoot($index)));
            $action->callHooks('afterFormFilled');
            $this->mountedActions[$index]['arguments'] = $action->getArguments();
        } catch (Halt $halt) {
            // as Filament's: `halt()` while filling leaves the modal open with what was filled, `cancel()` closes it
            if ($halt->closesModal) {
                $this->forgetMountedFrom($index);
            } else {
                $this->haltedActionName = $action->getName();
            }
        }
    }

    /**
     * Submits the top mounted action: finds and checks it again, validates its form, runs it.
     *
     * @param  array<string, mixed>  $arguments  merged over the mount's
     */
    public function callMountedAction(array $arguments = []): mixed
    {
        $this->authorizeActions();
        $index = array_key_last($this->mountedActions);

        if ($index === null) {
            throw ActionNotFoundException::named('', 'mounted');
        }

        $mounted = $this->mountedActions[$index];
        $action = $this->findCallableAction($mounted['name'], $mounted['context'], $index);

        if ($action === null) {
            return null;
        }

        $action->arguments([...$mounted['arguments'], ...$arguments]);
        $this->resolvedMountedActions[$index] = $action;

        // a modal without Submit (`modalSubmitAction(false)`: a refusal it explains) is not submitted
        abort_if($action->hasModal() && ! $action->hasModalSubmitAction(), 403);

        return $this->runMountedAction($index, $action);
    }

    /**
     * Closes the top mounted action (Cancel, the modal closed): its data and errors go; the one below, if any, shows
     * again with its own.
     */
    public function unmountAction(bool $cancel = true): void
    {
        $index = array_key_last($this->mountedActions);

        if ($index === null) {
            return;
        }

        // closed by the user, an action that `cancelParentActions()` closes the ones below it too
        if ($cancel && $index > 0 && ($this->resolvedMountedActions[$index] ?? $this->mountedActionOrNull($index))?->shouldCancelParentActions()) {
            $this->forgetMountedFrom(0);

            return;
        }

        // finding it again may have emptied the stack (its parent's record is gone): nothing left to close
        if (array_key_last($this->mountedActions) !== $index) {
            return;
        }

        array_pop($this->mountedActions);
        unset($this->mountedActionsData[$index], $this->resolvedMountedActions[$index]);
        $this->forgetActionErrors($index);
        $this->actionUnmounted($index);
    }

    /**
     * Moves the top action's steps to `$step`: forward only after its current step's fields pass, back at once.
     */
    public function mountedActionStep(int $step): void
    {
        $index = array_key_last($this->mountedActions);

        if ($index === null) {
            return;
        }

        $mounted = $this->mountedActions[$index];
        $action = $this->findCallableAction($mounted['name'], $mounted['context'], $index);

        if ($action === null) {
            return;
        }

        // kept for the render, which opens the rows a failed step names (`topMountedActionForm()`)
        $this->resolvedMountedActions[$index] = $action->arguments($mounted['arguments']);
        $steps = count($action->getSteps());
        $step = max(0, min($step, $steps - 1));

        if ($step > $mounted['step']) {
            try {
                for ($current = $mounted['step']; $current < $step; $current++) {
                    $action->getStepForm($current, $this, $this->mountedActionRoot($index))?->getState($action->getRecord());
                }
            } catch (ValidationException $exception) {
                // on the step's fields only: the page's own form keeps its errors
                $this->putActionErrors($index, $exception);

                return;
            }
        }

        $this->mountedActions[$index]['step'] = $step;
    }

    /**
     * The mounted actions that draw a modal, by their index in the stack, each found and checked for this render.
     *
     * @return array<int, Action>
     */
    public function mountedActionModals(): array
    {
        $modals = [];

        foreach ($this->mountedActions as $index => $mounted) {
            $action = $this->resolvedMountedActions[$index] ?? null;

            if ($action === null) {
                try {
                    $action = $this->findCallableAction($mounted['name'], $mounted['context'], $index, quiet: true);
                } catch (HttpException) {
                    $action = null;
                }

                // gone, hidden or refused since it was mounted: it and the ones above it leave the stack
                if ($action === null) {
                    $this->forgetMountedFrom($index);

                    break;
                }

                $this->resolvedMountedActions[$index] = $action->arguments($mounted['arguments']);
            }

            if ($action->hasModal()) {
                $modals[$index] = $action;
            }
        }

        return $modals;
    }

    /**
     * The field or list `$path` names in an action's form at its current state; null for anything else, or a hidden
     * one. A list's built-ins are its row actions (`HasRows`).
     */
    private function actionFieldTarget(Form $form, string $path, ?Model $record): ?FieldTarget
    {
        $field = $form->field($path);
        $state = data_get($this, $form->getStatePath());
        $list = $field === null || $field instanceof RowsField ? RowsPath::resolve($form, is_array($state) ? $state : [], $path) : null;
        $root = $list !== null ? $list->root : $field;

        if ($root === null || ! $root->holdsValue() || $form->isFieldHidden($root, $record)) {
            return null;
        }

        $readOnly = $form->isFieldDisabled($root, $record);

        return new FieldTarget($form, $list !== null ? $list->field : $root, $record, $readOnly, $list !== null ? $this->rowsFieldActions($form, $list, $readOnly) : []);
    }

    /**
     * The form of the top mounted action, as far as this request has built it (`HasRows` opens the rows with errors).
     */
    private function topMountedActionForm(): ?Form
    {
        $index = array_key_last($this->mountedActions);
        $action = $index === null ? null : ($this->resolvedMountedActions[$index] ?? null);

        return $action?->getForm($this, $this->mountedActionRoot($index));
    }

    /**
     * Before Livewire updates a path of a mounted action's form (`mountedActionsData.<n>.…`, trait hook): keeps the
     * state of each field with `afterStateUpdated()` the path is in or covers, its `$old`, as the page form does.
     */
    public function updatingInteractsWithActions(string $path, mixed $value): void
    {
        $hooked = $this->hookedActionFields($path);

        if ($hooked === null) {
            return;
        }

        [$index, , , $fields] = $hooked;
        $get = new Get($this->mountedActionsData[$index]);

        foreach ($fields as $field) {
            $this->actionOldStates[$index.'|'.$field->name] ??= ['value' => $get($field->name)];
        }
    }

    /**
     * After Livewire updated a path of a mounted action's form: runs the `afterStateUpdated()` of the field it belongs
     * to (or of each field it covers whose state changed), once per request, with the action's record, `$get`/`$set`
     * over that action's state; live or deferred, as the page form's (`InteractsWithForm`). Not for a hidden or
     * disabled field. Costs nothing for a path outside `mountedActionsData`.
     */
    public function updatedInteractsWithActions(string $path, mixed $value): void
    {
        $hooked = $this->hookedActionFields($path);

        if ($hooked === null) {
            return;
        }

        [$index, $action, $form, $fields] = $hooked;
        $record = $action->getRecord();
        $snapshot = $this->mountedActionsData[$index];
        $updated = new Get($snapshot);
        $own = $this->mountedActionRoot($index).'.';

        foreach ($fields as $field) {
            $key = $index.'|'.$field->name;

            if (isset($this->actionHooksRan[$key])) {
                continue;
            }

            $old = $this->actionOldStates[$key]['value'] ?? null;
            $within = $path === $own.$field->name || str_starts_with($path, $own.$field->name.'.');

            if ((! $within && $updated($field->name) === $old) || $form->isFieldHidden($field, $record) || $form->isFieldDisabled($field, $record)) {
                continue;
            }

            $this->actionHooksRan[$key] = true;
            $field->callAfterStateUpdated($this->mountedActionsData[$index], $old, $record);
        }
    }

    /**
     * The mounted action, its form and the fields with `afterStateUpdated()` an updated path of `mountedActionsData.<n>`
     * is in or covers; null for any other path, an action no longer callable, or no such field.
     *
     * @return array{0: int, 1: Action, 2: Form, 3: list<Field>}|null
     */
    private function hookedActionFields(string $path): ?array
    {
        if (! str_starts_with($path, 'mountedActionsData.') || preg_match('/\AmountedActionsData\.(0|[1-9][0-9]{0,2})(?:\.(.+))?\z/', $path, $match) !== 1) {
            return null;
        }

        $index = (int) $match[1];

        if (! isset($this->mountedActions[$index]) || ! is_array($this->mountedActionsData[$index] ?? null)) {
            return null;
        }

        $action = $this->resolvedMountedActions[$index] ??= $this->mountedActionOrNull($index)?->arguments($this->mountedActions[$index]['arguments']);
        $form = $action?->getForm($this, $this->mountedActionRoot($index));

        if ($action === null || $form === null) {
            return null;
        }

        $relative = $match[2] ?? '';
        $fields = null;

        if ($relative !== '') {
            $name = '';

            foreach (explode('.', $relative) as $segment) {
                $name = $name === '' ? $segment : $name.'.'.$segment;
                $field = $form->field($name);

                if ($field !== null) {
                    $fields = $field->afterStateUpdatedCallback === null ? [] : [$field];

                    break;
                }
            }
        }

        $fields ??= array_values(array_filter(
            $form->valueFields(),
            fn (Field $field): bool => $field->afterStateUpdatedCallback !== null && ($relative === '' || str_starts_with($field->name, $relative.'.')),
        ));

        return $fields === [] ? null : [$index, $action, $form, $fields];
    }

    /**
     * The dropdown search of a `Select` that searches on the server (`getSearchResultsUsing()`): its first
     * `Select::SEARCH_RESULTS_LIMIT` results for the typed text, as `[value, label]` pairs, in the form whose state
     * root the dropdown sends: the page's own (`data`, `InteractsWithForm`) or a mounted action's
     * (`mountedActionsData.<n>`, its `schema()`, on any component with actions: a list, a table widget). Called by the
     * dropdown once per pause in typing; no render. Nothing for a field that is no such select or is read-only; a root
     * that is neither, or an action form's hidden field, is a 404. The cost is the field's closure (one query for a
     * closure that reads records); an action's root finds its action again first (its checks).
     *
     * @return list<array{value: string, label: string}>
     */
    #[Renderless]
    public function searchFormSelect(string $name, string $search, string $form = Form::STATE_PATH): array
    {
        if ($form === Form::STATE_PATH) {
            abort_unless(method_exists($this, 'searchOwnFormSelect'), 404);

            return $this->searchOwnFormSelect($name, $search);
        }

        $target = $this->actionFormField($form, $name);
        $field = $target->field;

        if (! $field instanceof Select || ! $field->searchesOnServer() || $field->isTranslatable || $target->readOnly) {
            return [];
        }

        return $field->getSearchResults($search, $target->record);
    }

    /**
     * "Select all" (`$checked` true) or "Clear all" of a `bulkToggleable()` `CheckboxList`, in the form whose state root
     * its buttons send: the page's own (`data`) or a mounted action's (`mountedActionsData.<n>`). Checks or unchecks
     * its options, or only those of its group at `$group`, that are not disabled. Nothing for a field that is no such
     * list or is read-only; a root that is neither, or an action form's hidden field, is a 404.
     */
    public function toggleCheckboxListOptions(string $name, bool $checked, ?int $group = null, ?string $locale = null, string $form = Form::STATE_PATH): void
    {
        if ($form === Form::STATE_PATH) {
            abort_unless(method_exists($this, 'toggleOwnCheckboxListOptions'), 404);
            $this->toggleOwnCheckboxListOptions($name, $checked, $group, $locale);

            return;
        }

        $target = $this->actionFormField($form, $name);
        $field = $target->field;

        // an action's form holds one value per field (no content languages)
        if (! $field instanceof CheckboxList || ! $field->isBulkToggleable || $field->isTranslatable || $target->readOnly) {
            return;
        }

        $options = [];

        foreach ($field->getOptionGroups($target->record) as $index => $optionGroup) {
            if ($group === null || $group === $index) {
                $options += $optionGroup['options'];
            }
        }

        $index = (int) substr($form, strlen('mountedActionsData.'));
        $state = is_array($this->mountedActionsData[$index] ?? null) ? $this->mountedActionsData[$index] : [];
        data_set($state, $name, $field->toggled(data_get($state, $name), $options, $field->disabledValues($options, $target->record), $checked));
        $this->mountedActionsData[$index] = $state;
    }

    /**
     * What the form's submit calls (its Save, Enter in a field, Ctrl/Cmd+S), given the form's actions as drawn
     * (`visibleActionsIn('form', …)`): `save` for a plain Save, one request; the runner's mount of `save`
     * (`placement: form`) for a Save with a modal (`requiresConfirmation()`, a form) or hooks (`before()`, `after()`),
     * so they run as on any action (Filament's), the action calling the page's `save()`; null when the form has no
     * Save to run (`'save' => false`, hidden, refused or disabled), so a submit does nothing.
     *
     * @param  list<Action|ActionGroup>  $formActions
     */
    public function formSubmitCall(array $formActions): ?string
    {
        $save = ActionList::of($formActions)->find('save');

        return match (true) {
            $save === null || $save->isDisabled() => null,
            $save->hasModal() || $save->hasHooks() => "mountAction('save', {}, { placement: 'form' })",
            default => 'save',
        };
    }

    /**
     * The form's Save as the runner finds it (`placementActions('form')`'s `save`, given the component and its record),
     * which a form's `save()` and "Save and go" ask first: a 403 when the form has none (`'save' => false`) or it is
     * hidden, refused or disabled, as for any action. The list is the request's (the bar's, built once); the cost is a
     * copy and its checks.
     */
    protected function formSaveAction(): Action
    {
        $context = ['placement' => 'form'];
        $found = in_array('form', $this->actionPlacements(), true) ? $this->actionsIn('form', $context)->find('save') : null;

        abort_if($found === null, 403);

        $action = $this->prepareAction(clone $found, $this->actionListContext($context), $this->actionRecord($context));

        abort_if($action->isHidden() || ! $action->isAuthorized() || $action->isDisabled(), 403);

        return $action;
    }

    /**
     * The field `$name` of the mounted action's form at the root `mountedActionsData.<n>`, as a field action finds it
     * (`fieldTarget()`: the action found and checked again, the field not hidden); a 404 for anything else.
     */
    private function actionFormField(string $form, string $name): FieldTarget
    {
        $this->authorizeActions();

        abort_if($form === Form::STATE_PATH || ! $this->fieldFormExists($form) || $name === '', 404);

        return $this->fieldTarget(['placement' => 'field', 'form' => $form, 'path' => $name]) ?? abort(404);
    }

    /**
     * True the first time a render asks (the modal's view): the modals are drawn once, wherever they are placed.
     */
    public function claimActionModals(): bool
    {
        if ($this->actionModalsDrawn) {
            return false;
        }

        return $this->actionModalsDrawn = true;
    }

    /**
     * A render starts with the modals not drawn yet (trait hook).
     */
    public function renderingInteractsWithActions(): void
    {
        $this->actionModalsDrawn = false;

        $form = $this->topMountedActionForm();

        if ($form !== null) {
            $this->openRowsWithErrors($form);
        }
    }

    /**
     * The action that called `halt()` in this request, or null.
     *
     * @internal `assertActionHalted()`
     */
    public function haltedActionName(): ?string
    {
        return $this->haltedActionName;
    }

    /**
     * @return list<array{name: string, context: array<string, mixed>, arguments: array<string, mixed>, step: int}>
     */
    public function mountedActionStack(): array
    {
        return $this->mountedActions;
    }

    /**
     * The record a placement's context names, as the runner finds it (`actionRecord()`); null when none or gone.
     *
     * @param  array<string, mixed>  $context
     */
    public function findActionRecord(array $context): ?Model
    {
        return $this->actionRecord($context);
    }

    /**
     * The form root of the mounted action at this index.
     */
    public function mountedActionRoot(int $index): string
    {
        return 'mountedActionsData.'.$index;
    }

    /**
     * The step the mounted action at this index is on.
     */
    public function mountedActionStepOf(int $index): int
    {
        return $this->mountedActions[$index]['step'] ?? 0;
    }

    /**
     * What a table's actions are told: the list's context, for the placements of a table; null elsewhere.
     *
     * @param  array<string, mixed>  $context
     */
    protected function actionListContext(array $context): ?ListContext
    {
        return null;
    }

    /**
     * The record an action of this context is for: a row's (`record`), found through the component's own query, or
     * the component's own (a record page's header); null when none. A context that names a record the component
     * does not show is a 404.
     *
     * @param  array<string, mixed>  $context
     */
    protected function actionRecord(array $context): ?Model
    {
        if (array_key_exists('record', $context)) {
            throw ActionNotFoundException::named('', (string) ($context['placement'] ?? ''));
        }

        return null;
    }

    /**
     * The records a bulk action runs on: the component's selection, read again through its own query.
     *
     * @param  array<string, mixed>  $context
     * @return Collection<int, Model>
     */
    protected function actionRecords(BulkAction $action, array $context): Collection
    {
        throw ActionNotFoundException::named($action->getName(), 'bulk');
    }

    /**
     * Whether a record the context names is still there: false (after a danger toast) when it is gone.
     *
     * @param  array<string, mixed>  $context
     */
    protected function actionRecordGone(array $context): void
    {
        Notification::make()->title(__('hata::common.actions.record_gone'))->danger()->send();
    }

    /**
     * Checks again what opening the component checks, before an action is found.
     */
    protected function authorizeActions(): void {}

    /**
     * After an action ran (whatever it did): a table reads its records again, a bulk action clears the selection.
     *
     * @param  array<string, mixed>  $context
     */
    protected function afterActionCalled(Action $action, array $context): void {}

    /**
     * After the mounted action at this index left the stack (closed, cancelled, or run): what the component kept for
     * it goes (a relation manager's dialog form).
     */
    protected function actionUnmounted(int $index): void {}

    /**
     * The placements the component has; a context naming another is a 404.
     *
     * @return list<string>
     */
    protected function actionPlacements(): array
    {
        return ['header', 'record', 'bulk', 'toolbar', 'form', 'field', 'widget'];
    }

    /**
     * The context the browser sent, kept to what a placement needs: a known placement, a table, a record key, a form
     * root and a path, as scalars; anything else is dropped.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function actionContext(array $context): array
    {
        $placement = $context['placement'] ?? null;

        if (! is_string($placement) || ! in_array($placement, [...$this->actionPlacements(), 'modalFooter'], true)) {
            throw ActionNotFoundException::named('', is_string($placement) ? $placement : '');
        }

        $kept = ['placement' => $placement];

        foreach (['table', 'record', 'form', 'path', 'item'] as $key) {
            if (array_key_exists($key, $context)) {
                if (! is_string($context[$key]) && ! is_int($context[$key])) {
                    throw ActionNotFoundException::named('', $placement);
                }

                $kept[$key] = $context[$key];
            }
        }

        // a field action names its form and field, never a table's record
        if ($placement === 'field' && (! $this->fieldFormExists($kept['form'] ?? null) || ! is_string($kept['path'] ?? null) || isset($kept['record']) || isset($kept['table']))) {
            throw ActionNotFoundException::named('', $placement);
        }

        return $kept;
    }

    /**
     * A field action's form: the page's (`data`), or a mounted action's (`mountedActionsData.<n>`) below it.
     */
    private function fieldFormExists(mixed $form): bool
    {
        if ($form === Form::STATE_PATH) {
            return true;
        }

        return is_string($form) && preg_match('/\AmountedActionsData\.(0|[1-9][0-9]{0,2})\z/', $form, $match) === 1 && isset($this->mountedActions[(int) $match[1]]);
    }

    /**
     * The action of this name in this context, given the component, the list's context and its record or records,
     * and checked; null (after the record-gone toast) when its record is gone.
     *
     * @param  array<string, mixed>  $context
     */
    private function findCallableAction(string $name, array $context, int $index, bool $quiet = false): ?Action
    {
        if ($context['placement'] === 'modalFooter') {
            $parent = $index > 0 ? ($this->resolvedMountedActions[$index - 1] ?? $this->findMountedParent($index - 1)) : null;
            // a copy of its own, given what its parent is given
            $action = clone ($parent?->findExtraModalFooterAction($name) ?? throw ActionNotFoundException::named($name, 'modalFooter'));
        } elseif ($context['placement'] === 'field') {
            // the field the context names, at the form's current state: anything else is not one of its actions
            $field = $this->fieldTarget($context);

            // the dialog holding the field went stale or lost its record, and was closed saying so
            if ($field === null && $context['form'] !== Form::STATE_PATH && ! isset($this->mountedActions[(int) substr((string) $context['form'], strlen('mountedActionsData.'))])) {
                return null;
            }

            $field ??= throw ActionNotFoundException::named($name, 'field');
            $action = $this->prepareFieldAction(clone ($this->actionsIn('field', $context)->find($name) ?? throw ActionNotFoundException::named($name, 'field')), $context, $field);
        } else {
            // a copy of its own: the list's instance is re-pointed at every row as the table draws, and the modal is
            // drawn after the rows, so a mounted action must keep its own record
            $action = clone ($this->actionsIn($context['placement'], $context)->find($name) ?? throw ActionNotFoundException::named($name, $context['placement']));
            $record = $this->actionRecord($context);

            if ($record === null && array_key_exists('record', $context)) {
                if (! $quiet) {
                    $this->actionRecordGone($context);
                    $this->forgetMountedFrom($index);
                }

                return null;
            }

            $this->prepareAction($action, $this->actionListContext($context), $record);

            if ($action instanceof BulkAction) {
                $records = $this->actionRecords($action, $context);

                // nothing selected is in the list (any more): nothing to run
                if ($records->isEmpty()) {
                    if (! $quiet) {
                        $this->forgetMountedFrom($index);
                    }

                    return null;
                }

                $action->records($records);
            }
        }

        abort_if($action->hasUrl(), 404);
        $hidden = $action->isHidden();

        // the record moved on under an open page: an action that names that says so
        if ($hidden && ($title = $action->getStaleNotificationTitle()) !== null && $action->isAuthorized() && ! $action->isDisabled()) {
            if (! $quiet) {
                Notification::make()->title((string) __($title))->warning()->send();
                $this->forgetMountedFrom($index);
            }

            return null;
        }

        abort_if($hidden || ! $action->isAuthorized() || $action->isDisabled(), 403);

        return $action;
    }

    /**
     * The mounted action at this index, found again (a footer action's parent, in a request that did not draw it).
     */
    private function findMountedParent(int $index): ?Action
    {
        $mounted = $this->mountedActions[$index] ?? null;

        if ($mounted === null) {
            return null;
        }

        $action = $this->findCallableAction($mounted['name'], $mounted['context'], $index);

        return $this->resolvedMountedActions[$index] = $action?->arguments($mounted['arguments']);
    }

    /**
     * The mounted action at this index found again, or null when it is gone or refused now.
     */
    private function mountedActionOrNull(int $index): ?Action
    {
        $mounted = $this->mountedActions[$index];

        try {
            return $this->findCallableAction($mounted['name'], $mounted['context'], $index, quiet: true);
        } catch (HttpException) {
            return null;
        }
    }

    private function prepareAction(Action $action, ?ListContext $context, ?Model $record): Action
    {
        return $action->livewire($this)->listContext($context)->record($record);
    }

    /**
     * A field action given the component, the form's record, its field and `$get`/`$set` over its form's state: the
     * page form's `data`, or a mounted action's item of `mountedActionsData`, each held through its whole property so
     * no item of the state is left a reference (Livewire writes the state it sends into a referenced item).
     *
     * @param  array<string, mixed>  $context
     */
    private function prepareFieldAction(Action $action, array $context, FieldTarget $target): Action
    {
        $root = (string) $context['form'];
        $aliases = $target->field->stateAliases;
        $action->livewire($this)->listContext(null)->record($target->record);

        if ($root === Form::STATE_PATH && property_exists($this, 'data') && is_array($this->data)) {
            return $action->field($target->field, new Get($this->data, $aliases), new Set($this->data, $aliases));
        }

        $index = substr($root, strlen('mountedActionsData.'));

        return $action->field($target->field, new Get($this->mountedActionsData, $aliases, $index), new Set($this->mountedActionsData, $aliases, $index));
    }

    /**
     * The memo key of a field's actions: its form and path.
     *
     * @param  array<string, mixed>  $context
     */
    private function fieldKey(array $context): string
    {
        return 'field|'.(is_scalar($context['form'] ?? null) ? (string) $context['form'] : '').'|'.(is_scalar($context['path'] ?? null) ? (string) $context['path'] : '');
    }

    /**
     * The field a field action's context names (`FieldTarget`), at its form's current state, once per request until
     * an action ran; null when it names none, or one that is hidden.
     *
     * @param  array<string, mixed>  $context
     */
    private function fieldTarget(array $context): ?FieldTarget
    {
        $key = $this->fieldKey($context);

        if (array_key_exists($key, $this->fieldTargets)) {
            return $this->fieldTargets[$key];
        }

        $root = $context['form'] ?? null;
        $path = $context['path'] ?? null;
        $target = null;

        if (is_string($path) && $path !== '' && $this->fieldFormExists($root)) {
            if ($root === Form::STATE_PATH) {
                // the page's own form (`InteractsWithForm`), which finds its fields and lists
                $found = method_exists($this, 'formFieldTarget') ? $this->formFieldTarget($path) : null;
                $target = $found instanceof FieldTarget ? $found : null;
            } else {
                $index = (int) substr((string) $root, strlen('mountedActionsData.'));
                $action = $this->resolvedMountedActions[$index] ?? $this->findMountedParent($index);
                $form = $action?->getForm($this, (string) $root);

                if ($form !== null) {
                    $target = $this->actionFieldTarget($form, $path, $action->getRecord());
                }
            }
        }

        return $this->fieldTargets[$key] = $target;
    }

    /**
     * A field's actions: its built-ins (a list's row actions), changed by its own map, with its suffix and hint
     * actions after them; a read-only field keeps only the built-ins that work there (folding a list).
     *
     * @param  array<string, mixed>  $context
     * @return list<Action|ActionGroup>
     */
    private function fieldActions(array $context): array
    {
        $target = $this->fieldTarget($context);

        if ($target === null) {
            return [];
        }

        $map = $target->field->actionMap();

        if ($target->readOnly) {
            $map = array_filter($map, fn (mixed $value, int|string $key): bool => is_string($key), ARRAY_FILTER_USE_BOTH);
        }

        return ActionList::compile($target->builtIns, $map, 'field', [], 'the field ['.$target->field->name.']', expanded: true, known: RowsField::ROW_ACTIONS)->all();
    }

    /**
     * Validates the action's form (but on a mount without a modal), runs it, says how it went, and unmounts it unless
     * it halted.
     */
    private function runMountedAction(int $index, Action $action): mixed
    {
        $context = $this->mountedActions[$index]['context'];

        try {
            $form = $action->getForm($this, $this->mountedActionRoot($index));

            if ($form !== null) {
                $action->callHooks('beforeFormValidated');
                $action->formData($form->getState($action->getRecord()));
                $action->callHooks('afterFormValidated');
            }

            $result = $action->call();
        } catch (Halt $halt) {
            $this->haltedActionName = $halt->closesModal ? null : $action->getName();

            // halted, an action with a modal keeps it open; one without has nothing to keep
            if ($halt->closesModal || ! $action->hasModal()) {
                $this->forgetMountedFrom($index);
            }

            return null;
        } catch (ProtectedActionException $exception) {
            Notification::refused($exception)->send();
            $this->finishAction($index, $action, $context);

            return null;
        } catch (ValidationException $exception) {
            if ($action->hasForm() && $action->hasModal()) {
                // the form's errors on its fields; one no field of it shows (a unique column, a language) as a toast, the dialog staying open
                $refused = $this->putActionErrors($index, $exception, $action->getForm($this, $this->mountedActionRoot($index)));

                if ($refused !== null) {
                    Notification::refused($refused)->send();
                }

                return null;
            }

            $first = collect($exception->errors())->flatten()->first();
            Notification::refused(is_string($first) ? $first : $exception)->send();
            $this->finishAction($index, $action, $context);

            return null;
        }

        if ($result instanceof RedirectResponse) {
            $action->redirectAfter($result->getTargetUrl());
        } elseif (is_string($result) && $result !== '' && $context['placement'] !== 'field') {
            // a field action's closure returns what `$set` wrote, never a toast's title
            $action->successTitleFallback($result);
        }

        if ($action->getResult() === null) {
            $action->success();
        }

        $this->finishAction($index, $action, $context);

        $redirect = $action->getRedirect();

        if ($redirect !== null) {
            $this->redirect($redirect, navigate: true);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function finishAction(int $index, Action $action, array $context): void
    {
        $this->forgetMountedFrom($index);
        $this->resolvedActionLists = [];
        $this->fieldTargets = [];

        // a field action changes its form's state: the page's record and lists stay as they are
        if ($context['placement'] !== 'field') {
            $this->afterActionCalled($action, $context);
        }
    }

    /**
     * Unmounts the action at this index and every one above it.
     */
    private function forgetMountedFrom(int $index): void
    {
        while (count($this->mountedActions) > $index) {
            $this->unmountAction(false);
        }
    }

    /**
     * Puts the errors a `ValidationException` of the action names on its form's fields (`mountedActionsData.<n>.<field>`).
     * Given the form, an error whose key is no field of it (`<name>`, or deeper: `<name>.0.city`, `<name>.en`) is not
     * put, as nothing would show it: the first such message is returned (null when every error is the form's).
     */
    private function putActionErrors(int $index, ValidationException $exception, ?Form $form = null): ?string
    {
        $root = $this->mountedActionRoot($index).'.';
        $names = $form === null ? null : array_map(fn (Field $field): string => $field->name, $form->valueFields());
        $refused = null;

        foreach ($exception->errors() as $key => $messages) {
            $at = str_starts_with($key, $root) ? substr($key, strlen($root)) : $key;

            if ($names !== null && ! collect($names)->contains(fn (string $name): bool => $at === $name || str_starts_with($at, $name.'.'))) {
                $refused ??= is_string($messages[0] ?? null) ? $messages[0] : null;

                continue;
            }

            foreach ($messages as $message) {
                $this->addError($root.$at, $message);
            }
        }

        return $refused;
    }

    private function forgetActionErrors(int $index): void
    {
        $root = $this->mountedActionRoot($index).'.';
        $keys = array_values(array_filter($this->getErrorBag()->keys(), fn (string $key): bool => str_starts_with($key, $root)));

        if ($keys !== []) {
            $this->resetErrorBag($keys);
        }
    }
}
