<?php

namespace Hata\Livewire\Admin;

use Closure;
use Flux\Flux;
use Hata\Actions\Resources\SaveRecord;
use Hata\Contracts\HataUser;
use Hata\Exceptions\FormCardFailed;
use Hata\Exceptions\ProtectedActionException;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Relationships\BelongsToSelect;
use Hata\Forms\Components\Relationships\HasManyRepeater;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\Section;
use Hata\Livewire\Admin\Concerns\HasFormExtensions;
use Hata\Livewire\Admin\Concerns\HasRepeaterRows;
use Hata\Models\Media;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Resources\Resources;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\RowAction;
use Hata\Support\Admin\Lists\RowActions;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Content\BodySanitizer;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Media\MediaLookup;
use Hata\Support\Toast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The create and edit pages of a resource's record: the resource's fields (in its sections, in the main column or
 * the side one), the form cards registered under `resources.*` and `resources.<key>`, Save through `SaveRecord`
 * (a new record then opens on its edit page, a saved one stays), "Save and go" from the leave-page warning, and
 * Delete through the list's registered `delete` row action. A user with `view` but not `edit` sees the record
 * read-only, as every user does on a read-only resource (`Resource::readOnly()`, which has no create page), and
 * every write of a read-only form is a 403. A `BelongsToSelect` field is decided once, when the page opens, to be a select
 * (its choices read on every render, one query each) or a search dialog (`searchRelated()`, and on a render only the
 * chosen record's name); the create page takes its first value from the query string
 * (`?maker_id=5`) when the record is one of its choices. The rows of a `HasManyRepeater` field are `children[<relation>]`,
 * read when the page opens (one query per relation) and changed only in the page's state by `addChildRow()`,
 * `removeChildRow()` and `moveChildRow()` until Save. A `HasManyRepeater` declared `asList()` is a card of the related records on the edit page (`relatedList()`),
 * paged under its own page name, so turning its pages leaves the form's unsaved values as they are. The pages
 * `hata::admin.resources.create|edit` extend it and hold the markup (decision 32).
 *
 * @property-read \Hata\Resources\Resource $resource
 * @property-read Model|null $record
 * @property-read ResourceForm $form
 * @property-read bool $canDelete
 * @property-read array<int, string> $editorImages
 * @property-read array<int, Media> $readOnlyMedia
 */
abstract class ResourceFormPage extends Component
{
    use HasFormExtensions;
    use HasRepeaterRows;
    use WithPagination;

    #[Locked]
    public string $resourceKey = '';

    /**
     * The record the page edits; null on the create page.
     */
    #[Locked]
    public ?int $recordId = null;

    /**
     * The form's values: field name → form value.
     *
     * @var array<string, mixed>
     */
    public array $data = [];

    /**
     * The rows of the `HasManyRepeater` fields: relation → list of `{id: ?int, …sub-field values}`.
     *
     * @var array<string, list<array<string, mixed>>>
     */
    public array $children = [];

    /**
     * Set when the page is about to leave after a save or a delete, so the leave-page warning stays quiet.
     */
    public bool $finished = false;

    public bool $showDeleteModal = false;

    /**
     * Whether each `BelongsToSelect` field searches its records in a dialog (more than `BelongsToSelect::SELECT_LIMIT`
     * of them) rather than offering them in a select, by field name: decided once when the page opens, so a later
     * render of a dialog field never reads its choices again.
     *
     * @var array<string, bool>
     */
    #[Locked]
    public array $relatedSearch = [];

    /**
     * The choices of the `BelongsToSelect` fields for this render, by field name.
     *
     * @var array<string, array<int, string>>
     */
    private array $relatedOptions = [];

    public function mount(string $resource, ?int $record = null): void
    {
        $this->resourceKey = $resource;
        $this->recordId = $record;

        $saved = $this->record;

        abort_unless($this->resource->allows($saved === null ? 'create' : 'view', $this->user(), $saved), 403);

        $this->data = $this->form->fill($saved);
        $this->children = $this->form->fillChildren($saved);

        if ($saved === null) {
            $this->prefillRelations();
        }

        $this->decideRelatedModes();
        $this->mountExtensions($saved);
    }

    #[Computed]
    public function resource(): Resource
    {
        return app(Resources::class)->find($this->resourceKey) ?? abort(404);
    }

    /**
     * The saved record, within the resource's base query (what its list reaches); 404 when it is not there.
     */
    #[Computed]
    public function record(): ?Model
    {
        if ($this->recordId === null) {
            return null;
        }

        $resource = $this->resource;

        return $resource->getEloquentQuery()->whereKey($this->recordId)->first() ?? abort(404);
    }

    #[Computed]
    public function form(): ResourceForm
    {
        return ResourceForm::for($this->resource);
    }

    /**
     * Whether every control is disabled: a saved record the user may view but not edit, or any record of a
     * read-only resource (`Resource::allows()` refuses `edit` there).
     */
    public function readOnly(): bool
    {
        return $this->record !== null && ! $this->resource->allows('edit', $this->user(), $this->record);
    }

    /**
     * Whether the page offers Delete: the list's `delete` row action is registered and allows the record.
     */
    #[Computed]
    public function canDelete(): bool
    {
        $record = $this->record;

        return $record !== null && ($this->deleteAction()?->allows($this->user(), $record, $this->listContext()) ?? false);
    }

    /**
     * Before the form renders, registers the files its pickers hold with the request's `MediaLookup`, so the pickers
     * read them in one query.
     */
    public function rendering(): void
    {
        if ($this->readOnly()) {
            return;
        }

        $ids = [];

        foreach ($this->form->fields() as $field) {
            if ($field->holdsMedia() && ! $field instanceof RichEditor) {
                $ids = [...$ids, ...$field->mediaIds($this->data[$field->name] ?? null)];
            }
        }

        app(MediaLookup::class)->want($ids);
    }

    /**
     * Saves the form. A new record then opens on its edit page; a saved one stays on the page with its stored values.
     */
    public function save(): void
    {
        $saved = $this->store();

        if ($saved === null) {
            return;
        }

        if ($this->recordId === null) {
            $this->finished = true;

            Toast::success(__('hata::resources.form.created', ['title' => $this->resource->getRecordTitle($saved)]));

            $this->redirectRoute('admin.resources.edit', ['resource' => $this->resourceKey, 'record' => $saved->getKey()], navigate: true);

            return;
        }

        $this->data = $this->form->fill($saved);
        $this->children = $this->form->fillChildren($saved);
        unset($this->editorImages, $this->readOnlyMedia);

        Flux::toast(variant: 'success', text: __('hata::resources.form.saved'));

        $this->dispatch('record-saved', title: $this->resource->getRecordTitle($saved).' - '.config('app.name'));
    }

    /**
     * Saves the form and, once it is stored, goes to the page the user was leaving for: a page of this site, else
     * the resource's list.
     */
    public function saveAndGo(string $url): void
    {
        if ($this->store() === null) {
            return;
        }

        $this->finished = true;

        Toast::success(__('hata::resources.form.saved'));

        $this->redirect($this->siteUrl($url) ?? route('admin.resources.index', ['resource' => $this->resourceKey]), navigate: true);
    }

    public function confirmDelete(): void
    {
        abort_unless($this->canDelete, 403);

        $this->showDeleteModal = true;
    }

    /**
     * Deletes the record through the list's row action `delete` as the registries hold it (404 when a site removed
     * it, 403 when it does not allow the record), then goes back to the list; a refusal (the record is in use) is a
     * danger toast.
     */
    public function delete(): void
    {
        $record = $this->record ?? abort(404);
        $user = $this->user();
        $context = $this->listContext();
        $action = $this->deleteAction() ?? abort(404);

        abort_unless($action->allows($user, $record, $context), 403);

        $handler = (string) $action->handler;

        try {
            $message = app($handler)($record, $user, $context);
        } catch (ProtectedActionException $exception) {
            $this->showDeleteModal = false;
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        } catch (ValidationException $exception) {
            $this->showDeleteModal = false;
            $first = collect($exception->errors())->flatten()->first();
            Flux::toast(variant: 'danger', text: is_string($first) ? $first : $exception->getMessage());

            return;
        }

        $this->finished = true;

        Toast::success(is_string($message) && $message !== '' ? $message : __('hata::resources.messages.deleted', ['title' => $this->resource->getRecordTitle($record)]));

        $this->redirectRoute('admin.resources.index', ['resource' => $this->resourceKey], navigate: true);
    }

    /**
     * Adds an empty row under the rows of the `HasManyRepeater` field, up to its `maxItems()`.
     */
    public function addChildRow(string $field): void
    {
        $hasMany = $this->editableChildren($field);
        $rows = $this->childRows($field);

        if ($hasMany === null || count($rows) >= $hasMany->maxRows) {
            return;
        }

        $this->children[$field] = [...$rows, $hasMany->formRow(null, fn (mixed $value): mixed => $value)];
    }

    public function removeChildRow(string $field, int $index): void
    {
        $rows = $this->childRows($field);

        if ($this->editableChildren($field) === null || ! array_key_exists($index, $rows)) {
            return;
        }

        unset($rows[$index]);

        $this->children[$field] = array_values($rows);
    }

    /**
     * Moves the row at `$from` to the place `$to` (a drag, or one step up or down), the rows between shifting.
     */
    public function moveChildRow(string $field, int $from, int $to): void
    {
        $rows = $this->childRows($field);

        if ($this->editableChildren($field) === null || ! array_key_exists($from, $rows) || ! array_key_exists($to, $rows) || $from === $to) {
            return;
        }

        $moved = array_splice($rows, $from, 1);
        array_splice($rows, $to, 0, $moved);

        $this->children[$field] = $rows;
    }

    /**
     * Up to `BelongsToSelect::SEARCH_LIMIT` records the relation's field may choose that match the term, in order, for its
     * search dialog. One query; nothing for a read-only form or a relation the form has no field for.
     *
     * @return list<array{id: int, label: string}>
     */
    #[Renderless]
    public function searchRelated(string $field, string $term): array
    {
        $relation = $this->form->belongsTo($field);

        if ($relation === null || $this->readOnly()) {
            return [];
        }

        $found = [];

        foreach ($relation->search($this->resource, $this->record, mb_substr($term, 0, 100)) as $id => $label) {
            $found[] = ['id' => $id, 'label' => $label];
        }

        return $found;
    }

    /**
     * Whether a `BelongsToSelect` field searches its records in a dialog, as decided when the page opened (or on its
     * first render, for a page that opened without the base `mount()`).
     */
    public function relatedSearches(BelongsToSelect $field): bool
    {
        if (! array_key_exists($field->name, $this->relatedSearch)) {
            $this->decideRelatedMode($field);
        }

        return $this->relatedSearch[$field->name];
    }

    /**
     * The choices of a select `BelongsToSelect` field (key => display value, at most `BelongsToSelect::SELECT_LIMIT`),
     * read once per render; none for a field that searches in a dialog, which never reads them.
     *
     * @return array<int, string>
     */
    public function relatedOptions(BelongsToSelect $field): array
    {
        if ($this->relatedSearches($field)) {
            return [];
        }

        $options = $this->relatedOptions[$field->name] ??= $field->options($this->resource, $this->record);

        return array_slice($options, 0, BelongsToSelect::SELECT_LIMIT, true);
    }

    /**
     * The display value of the record a `BelongsToSelect` field holds, for its closed dialog field: one query, none while
     * it holds nothing.
     */
    public function relatedLabel(BelongsToSelect $field): ?string
    {
        return $field->chosenLabel($this->resource, $this->record, $this->data[$field->name] ?? null);
    }

    /**
     * What the card of a related list (`HasManyRepeater::asList()`) draws, or null when there is none to draw: on the edit
     * page only, for a user the related resource allows to `view`. The related resource's first columns, one page of
     * the record's related records within its `getEloquentQuery()` (the count and the page query, and one query per eager load
     * of the columns, whatever the number of records), each row linked to its edit page, and the address of Add (the
     * related create page with the foreign key, `?maker_id=5`) for a user the related resource allows to `create`.
     *
     * @return array{resource: \Hata\Resources\Resource, columns: list<TableColumn>, records: LengthAwarePaginator<int, Model>, context: ListContext, rowUrl: Closure(Model): string, createUrl: string|null}|null
     */
    public function relatedList(HasManyRepeater $field): ?array
    {
        $record = $this->record;

        if ($record === null) {
            return null;
        }

        $relation = $field->relationOf($record);
        $related = app(Resources::class)->forModel($relation->getRelated());
        $user = $this->user();

        if ($related === null || ! $related->allows('view', $user)) {
            return null;
        }

        $key = $related->key();
        $columns = $field->listColumns($related);

        return [
            'resource' => $related,
            'columns' => $columns,
            'records' => $field->relatedPage($record, $related, $columns),
            'context' => new ListContext($related->target(), null, resource: $related),
            'rowUrl' => fn (Model $child): string => route('admin.resources.edit', ['resource' => $key, 'record' => $child->getKey()]),
            'createUrl' => $related->allows('create', $user)
                ? route('admin.resources.create', ['resource' => $key, $relation->getForeignKeyName() => $record->getKey()])
                : null,
        ];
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
        $sanitizer = app(BodySanitizer::class);
        $ids = [];

        foreach ($this->form->fields() as $field) {
            if ($field instanceof RichEditor && is_string($this->data[$field->name] ?? null)) {
                $ids = [...$ids, ...$sanitizer->mediaIds($this->data[$field->name])];
            }
        }

        if ($ids === []) {
            return [];
        }

        return Media::query()->whereIn('id', array_unique($ids))->get()
            ->filter(fn (Media $media): bool => $media->isImage())
            ->mapWithKeys(fn (Media $media): array => [$media->id => $media->url()])
            ->all();
    }

    /**
     * The files a read-only form shows instead of pickers, by id. One query.
     *
     * @return array<int, Media>
     */
    #[Computed]
    public function readOnlyMedia(): array
    {
        $ids = [];

        foreach ($this->form->fields() as $field) {
            if ($field->holdsMedia() && ! $field instanceof RichEditor) {
                $ids = [...$ids, ...$field->mediaIds($this->data[$field->name] ?? null)];
            }
        }

        if ($ids === []) {
            return [];
        }

        return Media::query()->whereIn('id', array_unique($ids))->get()->keyBy('id')->all();
    }

    /**
     * The cards of one column of the form, in order: each section is a card with its heading, and the fields between
     * sections share a card without one.
     *
     * @param  'main'|'side'  $column
     * @return list<array{section: Section|null, fields: list<Field>}>
     */
    public function formGroups(string $column): array
    {
        $groups = [];
        $loose = [];

        foreach ($this->form->layout()[$column] as $item) {
            if ($item instanceof Field) {
                $loose[] = $item;

                continue;
            }

            if ($loose !== []) {
                $groups[] = ['section' => null, 'fields' => $loose];
                $loose = [];
            }

            $groups[] = ['section' => $item, 'fields' => $item->fields];
        }

        if ($loose !== []) {
            $groups[] = ['section' => null, 'fields' => $loose];
        }

        return $groups;
    }

    /**
     * The names of the rich text fields, whose editors report their own changes to the leave-page warning.
     *
     * @return list<string>
     */
    public function richTextNames(): array
    {
        return array_values(array_map(
            fn (Field $field): string => $field->name,
            array_filter($this->form->fields(), fn (Field $field): bool => $field instanceof RichEditor),
        ));
    }

    /**
     * The language the field views draw in (a rich text editor's): the site's default content language.
     */
    public function formLocale(): string
    {
        return app(ContentLocales::class)->defaultCode();
    }

    /**
     * Decides once, when the page opens, whether each `BelongsToSelect` field is a select or a search dialog: one query of
     * its choices each, kept for the first render of a select.
     */
    private function decideRelatedModes(): void
    {
        foreach ($this->form->plain() as $field) {
            if ($field instanceof BelongsToSelect) {
                $this->decideRelatedMode($field);
            }
        }
    }

    private function decideRelatedMode(BelongsToSelect $field): void
    {
        $options = $field->options($this->resource, $this->record);
        $this->relatedSearch[$field->name] = count($options) > BelongsToSelect::SELECT_LIMIT;

        if (! $this->relatedSearch[$field->name]) {
            $this->relatedOptions[$field->name] = $options;
        }
    }

    /**
     * Takes each `BelongsToSelect` field's value from the query string under its foreign key, when it names a record the
     * field may choose; anything else is ignored.
     */
    private function prefillRelations(): void
    {
        foreach ($this->form->plain() as $field) {
            $value = request()->query($field->name);

            if ($field instanceof BelongsToSelect && is_string($value) && $field->allows($this->resource, null, $value)) {
                $this->data[$field->name] = $field->toForm($value);
            }
        }
    }

    /**
     * The form's `HasManyRepeater` field of the relation, or null when there is none; 403 when the form is read-only (a
     * read-only resource, or a user who may not edit the record).
     */
    private function editableChildren(string $relation): ?HasManyRepeater
    {
        abort_if($this->readOnly(), 403);

        return $this->form->hasMany($relation);
    }

    /**
     * The rows the page holds for the relation, those that are arrays, in order (the browser may have sent anything).
     *
     * @return list<array<string, mixed>>
     */
    private function childRows(string $relation): array
    {
        $rows = data_get($this->children, $relation);

        return is_array($rows) ? array_values(array_filter($rows, is_array(...))) : [];
    }

    protected function formContext(): FormContext
    {
        return new FormContext($this->resource->target(), null, $this->user(), $this->recordId === null, $this->resource);
    }

    protected function editableRepeater(string $name): ?Repeater
    {
        $field = $this->form->field($name);

        return $field instanceof Repeater && ! $this->readOnly() ? $field : null;
    }

    protected function repeaterModel(string $name): string
    {
        return "data.{$name}";
    }

    /**
     * Saves the form through `SaveRecord` with the cards, or shows why it could not: the form's and the cards'
     * errors together (nothing stored), or a card's failure (the save rolled back).
     */
    private function store(): ?Model
    {
        $record = $this->record;
        $user = $this->user();

        abort_unless($this->resource->allows($record === null ? 'create' : 'edit', $user, $record), 403);

        // Each save reports what is wrong now: errors of an earlier attempt that were fixed go away.
        $this->resetErrorBag();

        $cardErrors = $this->extensionErrors();

        if ($cardErrors !== []) {
            $this->showErrors([...$this->formErrors($record), ...$cardErrors]);

            return null;
        }

        try {
            return app(SaveRecord::class)->handle($user, $this->resource, $record, $this->data, fn (Model $saved) => $this->saveExtensions($saved), $this->children);
        } catch (ValidationException $exception) {
            $this->showErrors($exception->errors());
        } catch (FormCardFailed $failure) {
            // The rolled-back save left its values on the loaded record: load the stored one again.
            unset($this->record);
            $this->showCardFailure($failure);
            $this->dispatch('record-form-invalid');
        }

        return null;
    }

    /**
     * The form's own validation errors, keyed `data.<name>` and `children.<relation>…`, without writing anything.
     *
     * @return array<string, list<string>>
     */
    private function formErrors(?Model $record): array
    {
        /** @var array<string, list<string>> */
        return Validator::make(['data' => $this->data, 'children' => $this->children], $this->form->rules($record), [], $this->form->attributeLabels())->errors()->toArray();
    }

    /**
     * Puts errors on the form's fields and tells the browser to scroll to the first.
     *
     * @param  array<string, array<int, string>>  $errors
     */
    private function showErrors(array $errors): void
    {
        foreach ($errors as $key => $messages) {
            foreach ($messages as $message) {
                $this->addError($key, $message);
            }
        }

        $this->dispatch('record-form-invalid');
    }

    /**
     * The address itself when it is on this site (absolute under the site's root, or a path), else null.
     */
    private function siteUrl(string $url): ?string
    {
        $root = rtrim(url('/'), '/');

        if ($url === $root || str_starts_with($url, $root.'/')) {
            return $url;
        }

        return str_starts_with($url, '/') && ! str_starts_with($url, '//') && ! str_starts_with($url, '/\\') ? $url : null;
    }

    private function deleteAction(): ?RowAction
    {
        foreach (app(RowActions::class)->for($this->user(), $this->listContext()) as $action) {
            if ($action->key === 'delete' && ! $action->isLink()) {
                return $action;
            }
        }

        return null;
    }

    /**
     * What the list's row actions are told: the resource's list.
     */
    private function listContext(): ListContext
    {
        return new ListContext($this->resource->target(), null, resource: $this->resource);
    }

    private function user(): HataUser
    {
        $user = Auth::user();

        abort_unless($user instanceof HataUser, 403);

        return $user;
    }
}
