<?php

namespace Hata\Forms\Concerns;

use Hata\Actions\Action;
use Hata\Actions\FieldTarget;
use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\Contracts\Container;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\RowsField;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Tabs;
use Hata\Forms\Form;
use Hata\Forms\Get;
use Hata\Forms\RowsPath;
use Hata\Forms\Schema;
use Hata\Livewire\Admin\Concerns\HasRows;
use Hata\Models\Media;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Media\MediaLookup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Exceptions\MethodNotFoundException;
use LogicException;
use ReflectionMethod;
use Throwable;

use function Livewire\store;

/**
 * The Livewire side of a form (`Hata\Forms\Form`): the state in `data`, the form as `$this->form` (built once per
 * request from `makeForm()`, bound to the component), the pickers' files registered with the request's
 * `MediaLookup` before a render (one query for all), the images of the rich text editors and the files of a
 * read-only form, the cards of each column, and the row actions of its lists (`HasRows`, actions of the list's field
 * in the runner's `field` placement, by a list's path from `data`). After `mount()` it fills the defaults when nothing filled the form; after a request in which `getState()`
 * passed and nothing went wrong it tells the browser the form was saved; `saveAndGo()` saves through the component's
 * `save()` and tells the browser to go on.
 *
 * When Livewire updates a path of the state, the `afterStateUpdated()` of the field it belongs to (or of each changed
 * field it covers) runs, once per field per request (`updatedInteractsWithForm()`).
 *
 * Every public method here is callable from the browser (but the `updating`/`updated` trait hooks, which Livewire
 * refuses there): each either changes only the form's own state (the lists' items and which are folded), saves
 * through the component's own `save()` (which validates through `getState()`), or reads; a Hata page authorizes every
 * request first (`GuardsPage`), a resource's form page in its own methods.
 *
 * @property-read array<int, string> $editorImages
 * @property-read array<int, Media> $readOnlyMedia
 */
trait InteractsWithForm
{
    use HasRows;

    /**
     * The form's state: field name → form value.
     *
     * @var array<string, mixed>
     */
    public array $data = [];

    /**
     * What `Form::fill()` last filled the `CheckboxList`s and `Select`s with disabled options with, so a save keeps
     * their disabled options as they were (`Form::keptOptions()`, `Form::keptSelectValue()`); locked, out of the
     * browser's reach.
     *
     * @var array<string, mixed>
     */
    #[Locked]
    public array $formStored = [];

    /**
     * Set when the page is about to leave after a save or a delete, so the leave-page warning stays quiet.
     */
    public bool $finished = false;

    /**
     * Counts the failed validations (a `ValidationException` Livewire shows, `exceptionInteractsWithForm()`, or errors a
     * component adds itself after catching one): part of the key of a folding
     * card's error marker (`<x-hata::admin.collapsible-card>`), so a card the user folded over an error opens again when
     * a save fails again, even with the same error.
     */
    #[Locked]
    public int $formErrorRound = 0;

    /**
     * The bound form of this request.
     */
    private ?Form $boundForm = null;

    /**
     * The state a field held before Livewire's first update of it in this request (`updatingInteractsWithForm()`), by
     * the field's name, for its `afterStateUpdated()`'s `$old`.
     *
     * @var array<string, mixed>
     */
    private array $formOldStates = [];

    /**
     * The fields whose `afterStateUpdated()` ran in this request, by name: each runs once per request.
     *
     * @var array<string, true>
     */
    private array $formHooksRan = [];

    /**
     * The form, unbound: the component's `$this->form` binds it.
     */
    abstract protected function makeForm(): Form;

    /**
     * What the form's `Placeholder` views and cards are told about it.
     */
    abstract protected function formContext(): FormContext;

    /**
     * Where the form's folded cards keep their state in the browser: `hata.collapsed.<form target>.<card key>`.
     */
    public function collapseStoreKey(string $card): string
    {
        return 'hata.collapsed.'.$this->formContext()->target.'.'.$card;
    }

    /**
     * Whether every control of the form is disabled.
     */
    protected function formReadOnly(): bool
    {
        return false;
    }

    /**
     * The saved record the form edits, which a `disabled()` closure is given; null on a create form and a page form.
     */
    protected function formRecord(): ?Model
    {
        return null;
    }

    /**
     * `$this->form`: the bound form, built once per request.
     *
     * @param  string  $property
     */
    public function __get($property): mixed
    {
        if ($property === 'form') {
            return $this->boundForm ??= $this->makeForm()->livewire($this, fn (): FormContext => $this->formContext());
        }

        return parent::__get($property);
    }

    /**
     * After the component's own `mount()` (Livewire calls trait hooks after it): when nothing filled the form, every
     * value field takes its empty value, so the inputs are bound without a `fill()` of the page's own.
     */
    public function mountInteractsWithForm(): void
    {
        if ($this->data === []) {
            $this->form->fill();
        }
    }

    /**
     * Before the form renders: registers the files its pickers hold with the request's `MediaLookup`, so the pickers
     * read them in one query (a read-only form shows them through `readOnlyMedia` instead), and tells the browser the
     * form was saved when it was (`formSaved()`).
     *
     * Livewire blocks calling `mount<Trait>`/`boot<Trait>` from the browser, not `rendering<Trait>`: this method is
     * reachable by a forged request, so it must never change the component's state or return data. It only registers
     * ids with the request's lookup and, in a request where `getState()` passed, dispatches a browser event.
     */
    public function renderingInteractsWithForm(): void
    {
        $this->formSaved();

        if ($this->formReadOnly()) {
            return;
        }

        app(MediaLookup::class)->want($this->form->mediaIds($this->data));
    }

    /**
     * Before Livewire updates a path of the component (trait hook; Livewire refuses `updating*` called from the
     * browser): for a path in the form's state, keeps the state of each field the path is in or covers that has
     * `afterStateUpdated()`, the `$old` of the hook. Livewire runs every update's `updating` before any `updated`, so
     * only a field's first one in the request is kept: its state before the request (`data.title.en` and
     * `data.title.uk` in one request keep the map before both). Nothing for any other path.
     */
    /**
     * Livewire's exception hook: a failed validation counts a round (`$formErrorRound`); the exception goes on to
     * Livewire, which shows its errors.
     */
    public function exceptionInteractsWithForm(Throwable $e): void
    {
        if ($e instanceof ValidationException) {
            $this->formErrorRound++;
        }
    }

    public function updatingInteractsWithForm(string $path, mixed $value): void
    {
        $get = null;

        foreach ($this->hookedFormFields($path) as $field) {
            if (! array_key_exists($field->name, $this->formOldStates)) {
                $this->formOldStates[$field->name] = ($get ??= new Get($this->data))($field->name);
            }
        }
    }

    /**
     * After Livewire updated a path of the component (trait hook, refused from the browser as `updating*`): for a path
     * in the form's state, runs the `afterStateUpdated()` of the field it belongs to (`data.title`, a `translatable()`
     * field's `data.title.en`, a repeater row's `data.rows.0.city`), or of each field it covers whose state changed
     * (`data` whole, a JSON column's `data.specs`: Livewire sends a parent path whole when all its children changed or
     * its keys differ), in form order, with the field's whole state, the state before the request and `$get`/`$set`
     * over `data`; live or deferred, as Filament does. A field's hook runs once per request, however many of its paths
     * the request updates: Livewire runs the `updated` hooks after all the updates, so its state is final by then. Not
     * for a path no field declares, a field without the hook, a hidden or disabled one, nor in a read-only form. Costs
     * a string check per update of another property, and one field lookup per update of the form's state (a look over
     * the fields with the hook for a path that names none).
     */
    public function updatedInteractsWithForm(string $path, mixed $value): void
    {
        $fields = $this->hookedFormFields($path);

        if ($fields === [] || $this->formReadOnly()) {
            return;
        }

        $record = $this->formRecord();
        $context = $this->formContext();
        // the state as the request left it, before any hook's `$set`: a field another hook sets is not thereby updated
        $snapshot = $this->data;
        $updated = new Get($snapshot);

        foreach ($fields as $field) {
            if (isset($this->formHooksRan[$field->name])) {
                continue;
            }

            $old = $this->formOldStates[$field->name] ?? null;

            // a path that covers the field (a parent sent whole) runs its hook only when its state changed
            if (! $this->pathWithin($path, $field) && $updated($field->name) === $old) {
                continue;
            }

            if ($this->fieldReadOnly($field) || $this->form->isFieldHidden($field, $record, $context)) {
                continue;
            }

            $this->formHooksRan[$field->name] = true;
            $field->callAfterStateUpdated($this->data, $old, $record, $context);
        }
    }

    /**
     * The fields with `afterStateUpdated()` whose state the updated path is in or covers: the field named by the
     * path's leading segments after `data.` (the shortest that names one: `title` of `title.en`, `specs.color` of a
     * JSON column's field); when none does, every field whose name lies below the path (all of them for `data`), in
     * form order. Empty for a path outside the form's state.
     *
     * @return list<Field>
     */
    private function hookedFormFields(string $path): array
    {
        if ($path !== Form::STATE_PATH && ! str_starts_with($path, Form::STATE_PATH.'.')) {
            return [];
        }

        $relative = substr($path, strlen(Form::STATE_PATH) + 1);

        if ($relative !== '') {
            $name = '';

            foreach (explode('.', $relative) as $segment) {
                $name = $name === '' ? $segment : $name.'.'.$segment;
                $field = $this->form->field($name);

                if ($field !== null) {
                    return $field->afterStateUpdatedCallback === null ? [] : [$field];
                }
            }
        }

        return array_values(array_filter(
            $this->form->valueFields(),
            fn (Field $field): bool => $field->afterStateUpdatedCallback !== null && ($relative === '' || str_starts_with($field->name, $relative.'.')),
        ));
    }

    /**
     * Whether the updated path is the field's own or one inside its state (not a parent that covers it).
     */
    private function pathWithin(string $path, Field $field): bool
    {
        $own = Form::STATE_PATH.'.'.$field->name;

        return $path === $own || str_starts_with($path, $own.'.');
    }

    /**
     * Saves the form through the component's `save()` and, when that added no error and did not leave on its own, tells
     * the browser to go on to the page the user was leaving for (`form-leave` with the address: one of this site, else
     * the form's own page). The browser navigates itself (`adminForm`), so a toast the `save()` sent
     * (`Notification::send()`) reaches this page at the end of the request and stays through the navigation (the toast
     * stack is persisted); a server redirect would land on the page Livewire prefetched before the save, which never
     * pulls a toast carried in the session. A failed save (the `ValidationException` of `getState()`) stays on the page with its errors.
     * The form's Save is asked first (`guardFormSave()`): "Save and go" runs only a plain Save.
     */
    public function saveAndGo(string $url): void
    {
        if (! method_exists($this, 'save') || ! (new ReflectionMethod($this, 'save'))->isPublic()) {
            // a component with no form (a page with a view of its own) has no "Save and go": refused as a missing method
            if ($this->form->fields() === []) {
                throw new MethodNotFoundException('saveAndGo');
            }

            throw new LogicException('The component ['.static::class.'] has a form but no public save() method.');
        }

        $this->guardFormSave(andGo: true);
        $this->save();

        if ($this->getErrorBag()->isNotEmpty() || store($this)->has('redirect')) {
            return;
        }

        $this->finished = true;

        $this->dispatch('form-leave', url: $this->localUrl($url) ?? $this->formUrl());
    }

    /**
     * Before a save of the form (`save()`, "Save and go"): a component whose form has actions (a resource's record
     * page, a Hata page) asks its Save (`InteractsWithActions::formSaveAction()`), a 403 when the form has none or it is
     * hidden, refused or disabled; "Save and go" (`$andGo`) also when it has a modal or hooks, which only its own
     * submit runs (the leave dialog then offers no "Save and go"). Nothing on a component without form actions.
     *
     * @internal the form's save, and the call hook of a Hata page's own `save()` (`HataServiceProvider`)
     */
    public function guardFormSave(bool $andGo = false): void {}

    /**
     * The address of the form's own page, where "Save and go" lands when the address it was given is not this site's.
     */
    protected function formUrl(): string
    {
        return url('/');
    }

    /**
     * In a request where `getState()` passed and that ended with no error, no redirect and the page not leaving,
     * dispatches `record-saved` (no title: the page's title stays), so the browser clears the unsaved mark. It runs
     * while the component renders, the last point at which Livewire still sends dispatched events (its events are
     * collected before the trait `dehydrate` hooks run).
     */
    private function formSaved(): void
    {
        if (Form::stateTaken($this) && ! $this->finished && $this->getErrorBag()->isEmpty() && ! store($this)->has('redirect')) {
            $this->dispatch('record-saved', title: null);
        }
    }

    /**
     * Current URLs of the images in the rich text fields (id => url), so the editors can show them. One query when
     * there is any image, none otherwise.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function editorImages(): array
    {
        $ids = $this->form->editorImageIds($this->data);

        if ($ids === []) {
            return [];
        }

        return Media::query()->whereIn('id', $ids)->get()
            ->filter(fn (Media $media): bool => $media->isImage())
            ->mapWithKeys(fn (Media $media): array => [$media->id => $media->url()])
            ->all();
    }

    /**
     * The files shown instead of pickers, by id: every media field's in a read-only form, else the disabled media
     * fields'. Read through the request's `MediaLookup`, so with the pickers' files in one query.
     *
     * @return array<int, Media>
     */
    #[Computed]
    public function readOnlyMedia(): array
    {
        $ids = $this->formReadOnly()
            ? $this->form->mediaIds($this->data)
            : $this->form->mediaIds($this->data, fn (Field $field): bool => $this->form->isFieldDisabled($field, $this->formRecord()));

        return $ids === [] ? [] : app(MediaLookup::class)->many($ids);
    }

    /**
     * The cards of one column of the form (`Form::groups()`), or of its flyouts (`modal`: the `inModal()` sections).
     *
     * @param  'main'|'side'|'modal'  $column
     * @return list<array{container: Container|null, fields: list<Field>}>
     */
    public function formGroups(string $column): array
    {
        return $this->form->groups($column);
    }

    /**
     * The form's sections opened in a flyout from the page header (`Section::inModal()`), in order: its heading and
     * icon, its browser condition, its place in the header (`menu` always an item of "⋮", `button` always a button,
     * `auto` by the width), its cards' group and the error keys of its fields (`data.<name>`, and `children.<name>` of
     * a relationship `Repeater`'s rows). Each is named by its place among them, shown or not, so one that comes and
     * goes moves no other's flyout; one whose every field is hidden is left out.
     *
     * @return list<array{name: string, heading: string, icon: string|null, xShow: string|null, place: 'auto'|'button'|'menu', test: string, group: array{container: Container|null, fields: list<Field>}, errorKeys: list<string>}>
     */
    public function sectionDialogs(): array
    {
        $dialogs = [];
        $groups = $this->formGroups('modal');

        if ($groups === []) {
            return [];
        }

        $form = $this->form;
        $path = $form->getStatePath();
        $record = $this->formRecord();
        $context = $this->formContext();

        foreach ($groups as $index => $group) {
            $section = $group['container'];

            if (! $section instanceof Section) {
                continue;
            }

            $fields = Schema::fields([$section]);

            if ($fields !== [] && array_all($fields, fn (Field $field): bool => $form->isFieldHidden($field, $record, $context))) {
                continue;
            }

            $roots = [];

            foreach ($fields as $field) {
                $roots[] = "{$path}.{$field->name}";
                $roots[] = "children.{$field->name}";
            }

            $dialogs[] = [
                'name' => "section-{$index}",
                'heading' => $section->labelText(),
                'icon' => $section->icon,
                'xShow' => $section->xShow($path),
                'place' => match ($section->inMenu) {
                    null => 'auto',
                    true => 'menu',
                    false => 'button',
                },
                'test' => Str::slug($section->labelText()),
                'group' => $group,
                'errorKeys' => array_values(array_filter(
                    $this->getErrorBag()->keys(),
                    fn (string $key): bool => array_any($roots, fn (string $root): bool => $key === $root || str_starts_with($key, $root.'.')),
                )),
            ];
        }

        return $dialogs;
    }

    /**
     * The names of the rich text fields, whose editors report their own changes to the leave-page warning.
     *
     * @return list<string>
     */
    public function richTextNames(): array
    {
        return $this->form->richTextNames();
    }

    /**
     * The language the field views draw in (a rich text editor's): the site's default content language.
     */
    public function formLocale(): string
    {
        return app(ContentLocales::class)->defaultCode();
    }

    /**
     * Whether the field's control is disabled: the whole form is read-only, or the field is `disabled()` in it.
     */
    public function fieldReadOnly(Field $field): bool
    {
        return $this->formReadOnly() || $this->form->isFieldDisabled($field, $this->formRecord());
    }

    /**
     * "Select all" (`$checked` true) or "Clear all" of a `bulkToggleable()` `CheckboxList` of the page's own form
     * (`InteractsWithActions::toggleCheckboxListOptions()` with the `data` root): checks or unchecks its options, or
     * only those of its group at `$group` (the index in `CheckboxList::getOptionGroups()`), that are not disabled; a
     * disabled option keeps its state. `$locale` names the language of a `translatable()` list. Does nothing on a field
     * that is no such list or is read-only. Reads the options once (one query for a relationship).
     */
    protected function toggleOwnCheckboxListOptions(string $name, bool $checked, ?int $group = null, ?string $locale = null): void
    {
        $field = $this->form->field($name);

        if (! $field instanceof CheckboxList || ! $field->isBulkToggleable || $this->fieldReadOnly($field)) {
            return;
        }

        $path = Form::STATE_PATH.'.'.$name;

        if ($field->isTranslatable) {
            if (! in_array($locale, array_map(fn ($language): string => $language->code, $this->form->languages()), true)) {
                return;
            }

            $path .= '.'.$locale;
        }

        $record = $this->formRecord();
        $context = $this->formContext();
        $options = [];

        foreach ($field->getOptionGroups($record, $context) as $index => $optionGroup) {
            if ($group === null || $group === $index) {
                $options += $optionGroup['options'];
            }
        }

        data_set($this->data, substr($path, strlen(Form::STATE_PATH) + 1), $field->toggled(data_get($this, $path), $options, $field->disabledValues($options, $record, $context), $checked));
    }

    /**
     * The dropdown search of a `Select` of the page's own form that searches on the server (`getSearchResultsUsing()`;
     * `InteractsWithActions::searchFormSelect()` with the `data` root): its first `Select::SEARCH_RESULTS_LIMIT`
     * results for the typed text, as `[value, label]` pairs. Nothing for a field that is no such select, is hidden or
     * is read-only. The page's own guard (a Hata page's, a resource's) has authorized the request; the cost is the
     * field's closure (one query for a closure that reads records).
     *
     * @return list<array{value: string, label: string}>
     */
    protected function searchOwnFormSelect(string $name, string $search): array
    {
        $field = $this->form->field($name);
        $record = $this->formRecord();
        $context = $this->formContext();

        if (! $field instanceof Select || ! $field->searchesOnServer() || $field->isTranslatable || $this->fieldReadOnly($field) || $this->form->isFieldHidden($field, $record, $context)) {
            return [];
        }

        return $field->getSearchResults($search, $record, $context);
    }

    /**
     * The field a field action's path names in this form (`FieldTarget`): a field of the form (its name), or a list
     * an item holds (`RowsPath`: `content.2.items`); null for anything else, or a field that is hidden. Its control is
     * read-only in a read-only form and when it (a list's own field of the form) is disabled. A list's built-ins are
     * its row actions (`HasRows::rowsFieldActions()`).
     *
     * @internal the action runner
     */
    protected function formFieldTarget(string $path): ?FieldTarget
    {
        $record = $this->formRecord();
        $context = $this->formContext();
        $field = $this->form->field($path);
        $list = $field === null || $field instanceof RowsField ? RowsPath::resolve($this->form, $this->data, $path) : null;
        $root = $list !== null ? $list->root : $field;

        if ($root === null || ! $root->holdsValue() || $this->form->isFieldHidden($root, $record, $context)) {
            return null;
        }

        $readOnly = $this->fieldReadOnly($root);

        $field = $list !== null ? $list->field : $root;

        return new FieldTarget($this->form, $field, $record, $readOnly, $this->fieldBuiltIns($field, $list, $readOnly));
    }

    /**
     * A field's built-in actions in the runner's `field` placement: a list's row actions (`HasRows::rowsFieldActions()`).
     *
     * @return array<string, Action>
     */
    protected function fieldBuiltIns(Field $field, ?RowsPath $list, bool $readOnly): array
    {
        return $list === null ? [] : $this->rowsFieldActions($list, $readOnly);
    }

    protected function rowsForm(): Form
    {
        return $this->form;
    }

    /**
     * The address itself when it is on this site (absolute under the site's root, or a path), else null.
     */
    protected function localUrl(string $url): ?string
    {
        // A browser drops tabs and line breaks from an address (`/\t/evil.test` is `//evil.test`), and a backslash
        // reads as a slash: an address holding either is never taken as this site's.
        if (preg_match('~[\x00-\x1F\x7F\\\\]~', $url) === 1) {
            return null;
        }

        $root = rtrim(url('/'), '/');

        if ($url === $root || str_starts_with($url, $root.'/')) {
            return $url;
        }

        return str_starts_with($url, '/') && ! str_starts_with($url, '//') ? $url : null;
    }
}
