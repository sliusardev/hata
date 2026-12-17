<?php

namespace Hata\Livewire\Admin;

use Closure;
use Flux\Flux;
use Hata\Actions\Resources\SaveRecord;
use Hata\Actions\Resources\UnlinkTranslation;
use Hata\Blocks\BlockPositions;
use Hata\Blocks\MenuLink;
use Hata\Content\Cards\BlockPlacementCard;
use Hata\Contracts\HataUser;
use Hata\Enums\EntryState;
use Hata\Enums\EntryStatus;
use Hata\Exceptions\FormCardFailed;
use Hata\Exceptions\ProtectedActionException;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Link;
use Hata\Forms\Components\MenuItems;
use Hata\Forms\Components\Relationships\BelongsToSelect;
use Hata\Forms\Components\Relationships\HasManyRepeater;
use Hata\Forms\Components\Terms;
use Hata\Forms\Concerns\InteractsWithForm;
use Hata\Forms\Form;
use Hata\Hata;
use Hata\Livewire\Admin\Concerns\HasFormExtensions;
use Hata\Livewire\Admin\Concerns\HasMenuItemsTree;
use Hata\Livewire\Admin\Concerns\ShowsResourceCluster;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Panels\Concerns\InteractsWithPanel;
use Hata\Panels\CurrentPanel;
use Hata\Resources\NewTranslation;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Resources\Resources;
use Hata\Resources\TranslationState;
use Hata\Support\Admin\Forms\FormCard;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\RowAction;
use Hata\Support\Admin\Lists\RowActions;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Admin\PageWidgets;
use Hata\Support\Admin\Translations\TranslationSlot;
use Hata\Support\Content\EntryAuthors;
use Hata\Support\Content\LinkTitles;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Localization\Language;
use Hata\Support\PublicSite\Slugs;
use Hata\Support\Resources\RecordTrash;
use Hata\Support\Resources\RecordTree;
use Hata\Support\Resources\ResourcePaths;
use Hata\Support\Resources\ResourceSource;
use Hata\Support\Resources\ResourceTranslations;
use Hata\Support\Resources\TranslationGroup;
use Hata\Support\Resources\ViewOnSite;
use Hata\Support\Toast;
use Hata\Widgets\Concerns\DrawsPageWidgets;
use Hata\Widgets\HasPageWidgets;
use Hata\Widgets\WidgetGrid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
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
 * `hata::admin.resources.create|edit` extend it and hold the markup (decision 32). The form itself (`data`, `$this->form`,
 * media, editor images, repeater rows) is `InteractsWithForm`'s, over the resource's `ResourceForm`.
 *
 * Translations (a `Translatable` model on a site with more than one content language, `translates()`): the create page
 * takes the new record's language from `?locale=<code>` (a switched-on language, else 404), else the list's language
 * filter remembered in the session (`resources.<key>.locale`), else the site's default, and offers a select of the
 * switched-on languages; `?from=<id>` (a record of `getEloquentQuery()`, else 404) makes it a translation of that
 * record, in a language fixed by the address, as an empty form or, with `?copy=1`, a copy (`TranslationState`); a
 * group that already holds the language redirects to that record. The edit page shows the record's language, fixed,
 * and its translations (`translationSlots()`), with "Choose" (the picker `hata::resource-translation-picker`) and
 * "Unlink". With one content language none of it appears and nothing of it is read.
 *
 * Trash (a `SoftDeletes` model, `Resource::trashes()`): the edit page opens a record in the trash too, read-only,
 * with a callout of the day it is deleted for good and, in the header, Restore and Delete for good, each through the
 * list's registered row action of the Trash tab (`restore`, `force-delete`) as the registries hold it; Delete there
 * moves the record to the trash.
 *
 * Publishing (a `Publishable` model, `Resource::publishes()`): the Publication card first in the side column, its
 * status and date in `publication` (the date as `datetime-local` takes it, in the site's display timezone), and Save
 * labelled by what it will do (Publish, Schedule, Save draft) in the browser. A new record starts published for a user
 * who may `edit` (it goes live on Save, dated then; decision 64) and as a draft for one who may only `create`, who
 * cannot change it; a new translation starts as a draft without a date.
 *
 * @property-read \Hata\Resources\Resource $resource
 * @property-read Model|null $record
 * @property-read Model|null $source
 * @property-read ResourceForm $form
 * @property-read bool $canDelete
 * @property-read bool $sharedFieldsLocked
 * @property-read list<TranslationSlot> $translationSlots
 * @property-read ViewOnSite|null $viewOnSite
 * @property-read array{prefix: string, root: string, parents: list<string>, known: array<string, array<string, string>>, host: string, hasBase: bool, url: string|null, open: bool, public: bool}|null $addressCard
 * @property-read array<int|string, string> $authorOptions
 * @property-read bool $holdsLinks
 * @property-read array<string, resource> $linkResources
 * @property-read array<int|string, array{title: string, locale: string, type: string, hierarchical: bool, withheld: bool}> $linkTitles
 */
abstract class ResourceFormPage extends Component implements HasPageWidgets
{
    use DrawsPageWidgets;
    use HasFormExtensions;
    use HasMenuItemsTree;
    use InteractsWithForm {
        fieldReadOnly as formFieldReadOnly;
    }
    use InteractsWithPanel;
    use ShowsResourceCluster;
    use WithPagination;

    #[Locked]
    public string $resourceKey = '';

    /**
     * The record the page edits; null on the create page.
     */
    #[Locked]
    public ?int $recordId = null;

    /**
     * The rows of the `HasManyRepeater` fields: relation → list of `{id: ?int, …sub-field values}`.
     *
     * @var array<string, list<array<string, mixed>>>
     */
    public array $children = [];

    public bool $showDeleteModal = false;

    public bool $showForceDeleteModal = false;

    /**
     * The language of a new record of a translatable resource (bound to the language card's select while the page
     * creates a record of its own); the record's own on the edit page. Empty without translations.
     */
    public string $locale = '';

    /**
     * The saved record's language when the page loaded it (or last saved it): a `locale` other than this one is a
     * move on Save. Not the stored row's, so a form left open while another moved the record does not move it back.
     */
    #[Locked]
    public string $loadedLocale = '';

    /**
     * The record a new translation is made of (`?from=`), or null.
     */
    #[Locked]
    public ?int $fromId = null;

    /**
     * Whether the new translation opened as a copy of its source (`?copy=1`).
     */
    #[Locked]
    public bool $copy = false;

    public bool $showUnlinkModal = false;

    /**
     * The status and date of a publishing resource's record: `status` (`draft` or `published`) and `published_at`
     * (`Y-m-d\TH:i` in the site's display timezone, or empty); with an author (`Resource::authoredInForm()`),
     * `author_id` (a user's key, or empty). Empty without the Publication card (`Resource::publishesInForm()`).
     *
     * @var array{status?: string, published_at?: string, author_id?: string}
     */
    public array $publication = [];

    /**
     * The Address card of a resource with public pages: `slug` (the record's; for a new record a copy's is the one its
     * copied title gives), `follows`, whether a new record's slug still follows its title (the browser fills it 400 ms
     * after the title stops changing, `followSlug()` and `slugFromTitle()`, until the editor types one), and `auto`,
     * the slug the title gave: a slug still equal to it is made from the title on Save (free, with `-2`… when taken),
     * while a typed one is kept as typed. Empty without public pages.
     *
     * @var array{slug?: string, follows?: bool, auto?: string}
     */
    public array $address = [];

    /**
     * The record the unlink dialog asks about: this one or one of its translations.
     */
    #[Locked]
    public ?int $unlinkId = null;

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

    /**
     * The name of the related record each `BelongsToSelect` field stores when it is not among its choices (in the
     * trash), by field name, read once per request (null: none to add).
     *
     * @var array<string, string|null>
     */
    private array $storedChoices = [];

    /**
     * The public paths of the choices of the `BelongsToSelect` fields that file the record under a parent on the
     * public site (`addressParentKeys()`), read with the choices in the same query, by field name: the Address card's
     * prefix follows the select in the browser through them (`data-path`).
     *
     * @var array<string, array<int, string>>
     */
    private array $relatedPaths = [];

    /**
     * Whether the saved record is public, once asked in a request (recordIsPublic()).
     */
    private ?bool $recordPublic = null;

    public function mount(string $resource, ?int $record = null): void
    {
        $this->resourceKey = $resource;
        $this->recordId = $record;

        $saved = $this->record;

        abort_unless($this->resource->allows($saved === null ? 'create' : 'view', $this->user(), $saved), 403);

        if ($this->resource->isTranslatable()) {
            $this->locale = $saved !== null ? (string) $saved->getAttribute('locale') : app(ContentLocales::class)->defaultCode();
            $this->loadedLocale = $saved !== null ? $this->locale : '';

            if ($saved === null && $this->translates() && ! $this->mountTranslation()) {
                return;
            }
        }

        $this->fillForm($saved);
        $this->fillPublication($saved);
        $this->fillAddress($saved);
        $this->decideRelatedModes();
        $this->mountExtensions($saved);
    }

    #[Computed]
    public function resource(): Resource
    {
        $resources = app(Resources::class);
        $resource = $resources->find($this->resourceKey);

        // a resource the component's panel does not list is not there, nor an unavailable one (a switched-off content
        // type): checked on the page and on every update of an open form (the first read of the request)
        // a group (`ResourceGroup`) has no form: its records are created and edited on their members' pages
        abort_unless($resource !== null && ! $resource->isGroup() && in_array($this->panelId, $resources->panelsOf($resource), true) && $resource->isAvailable(), 404);

        return $resource;
    }

    /**
     * The saved record, within the resource's base query (what its list reaches, its trash included on a resource
     * with one); 404 when it is not there.
     */
    #[Computed]
    public function record(): ?Model
    {
        if ($this->recordId === null) {
            return null;
        }

        $resource = $this->resource;
        $query = $resource->recordQuery();

        if ($resource->trashes()) {
            $query->withoutGlobalScope(SoftDeletingScope::class);
        }

        return $query->whereKey($this->recordId)->first() ?? abort(404);
    }

    /**
     * The grids of the page's header and footer widgets, each null when it draws none: on the edit page the
     * resource's `getRecordHeaderWidgets()`, `getRecordFooterWidgets()` and a module's (`<target>.record`), each widget
     * given the record; on the create page (Filament's create page has its own) `getCreateHeaderWidgets()`,
     * `getCreateFooterWidgets()` and a module's (`<target>.create`). Code only, no query.
     *
     * @return array{0: WidgetGrid|null, 1: WidgetGrid|null}
     */
    protected function widgetGrids(): array
    {
        $record = $this->record;
        $resource = $this->resource;

        if ($record === null) {
            return app(PageWidgets::class)->grids(
                $this->user(),
                $resource->target().'.create',
                $resource->getCreateHeaderWidgets(),
                $resource->getCreateFooterWidgets(),
                $resource->getHeaderWidgetsColumns(),
                $resource->getFooterWidgetsColumns(),
                fn (): array => [],
            );
        }

        return app(PageWidgets::class)->grids(
            $this->user(),
            $resource->target().'.record',
            $resource->getRecordHeaderWidgets(),
            $resource->getRecordFooterWidgets(),
            $resource->getHeaderWidgetsColumns(),
            $resource->getFooterWidgetsColumns(),
            fn (): array => ['record' => $record],
        );
    }

    /**
     * Whether the page's record is in the trash.
     */
    public function trashed(): bool
    {
        $record = $this->record;

        return $record !== null && RecordTrash::isTrashed($record);
    }

    /**
     * The record a new translation is made of (`?from=`), within the resource's base query; null on any other page.
     */
    #[Computed]
    public function source(): ?Model
    {
        if ($this->fromId === null || $this->recordId !== null) {
            return null;
        }

        return $this->resource->recordQuery()->whereKey($this->fromId)->first() ?? abort(404);
    }

    /**
     * Whether the page shows the record's language and translations: a `Translatable` model on a site with more than
     * one content language.
     */
    public function translates(): bool
    {
        return ResourceTranslations::shown($this->resource);
    }

    /**
     * The languages a new record may take in the language card's select: the switched-on ones.
     *
     * @return list<Language>
     */
    public function localeChoices(): array
    {
        return app(ContentLocales::class)->active();
    }

    /**
     * The languages a saved record may move to in the language card's select (decision 63): its own, then the
     * switched-on ones its group has no record in (a trashed one counted). None on a read-only form, or when there is
     * nowhere to go. Read from the translation slots: no query of its own.
     *
     * @return list<Language>
     */
    public function moveChoices(): array
    {
        $record = $this->record;

        if ($record === null || $this->readOnly() || ! $this->translates() || ! $this->resource->allowsTranslationRegrouping()) {
            return [];
        }

        $locales = app(ContentLocales::class);
        $own = (string) $record->getAttribute('locale');
        $held = [];

        foreach ($this->translationSlots as $slot) {
            if ($slot->state !== 'missing') {
                $held[] = $slot->language->code;
            }
        }

        $free = array_values(array_filter($locales->active(), fn (Language $language): bool => $language->code !== $own && ! in_array($language->code, $held, true)));

        return $free === [] ? [] : [$locales->language($own), ...$free];
    }

    /**
     * The language of the page's record (or of the new one), as a `Language`.
     */
    public function language(): Language
    {
        return app(ContentLocales::class)->language($this->locale !== '' ? $this->locale : app(ContentLocales::class)->defaultCode());
    }

    /**
     * The languages of the record's group, a slot per language of the site, for the header chips and the language
     * card: on the edit page the record's group, on a new translation its source's (this page's language `this`),
     * none for a new record of its own. One query (two when the resource narrows `getEloquentQuery()`), read once per
     * render.
     *
     * @return list<TranslationSlot>
     */
    #[Computed]
    public function translationSlots(): array
    {
        $record = $this->record ?? $this->source;

        if ($record === null || ! $this->translates()) {
            return [];
        }

        $resource = $this->resource;
        ResourceTranslations::load($resource, [$record]);
        $trashed = method_exists($record, 'trashed') && $record->trashed();

        return ResourceTranslations::slots(
            $resource,
            $record,
            $this->user(),
            $this->record !== null ? (string) $record->getAttribute('locale') : $this->locale,
            $trashed ? null : $record,
            $this->record !== null && ! $trashed && ! $this->readOnly(),
        );
    }

    /**
     * The header's chips: the group's slots, where a new translation's own language is not a record yet, so it is
     * drawn as content's form draws it, a dashed "+CODE" (a link to this very form) until it is saved.
     *
     * @return list<TranslationSlot>
     */
    public function headerTranslationSlots(): array
    {
        $slots = $this->translationSlots;
        $source = $this->source;

        if ($this->record !== null || $source === null) {
            return $slots;
        }

        return array_map(fn (TranslationSlot $slot): TranslationSlot => $slot->state !== 'this' ? $slot : new TranslationSlot(
            $slot->language,
            'missing',
            $slot->active,
            createUrl: $this->resource->getUrl('create', ['from' => $source->getKey(), 'locale' => $slot->language->code, ...($this->copy ? ['copy' => 1] : [])]),
        ), $slots);
    }

    /**
     * Whether "Unlink this record" is offered: a saved record the user may edit, with another record in its group.
     */
    public function canUnlinkSelf(): bool
    {
        $record = $this->record;

        if ($record === null || $this->readOnly() || $this->translationSlots === [] || ! $this->resource->allowsTranslationRegrouping()) {
            return false;
        }

        $group = $record->getRelation(ResourceTranslations::RELATION);

        return $group instanceof TranslationGroup && $group->count() > 1;
    }

    /**
     * A new record's language changed in the card's select: a language that is not switched on is refused (the
     * default comes back), and the relationships that follow the language lose their value, since the choices are
     * now another language's.
     */
    public function updatedLocale(): void
    {
        abort_if($this->fromId !== null || ! $this->resource->isTranslatable(), 403);

        if ($this->recordId !== null) {
            $this->moveTo($this->locale);

            return;
        }

        if (! app(ContentLocales::class)->isActive($this->locale)) {
            $this->locale = app(ContentLocales::class)->defaultCode();
        }

        $this->resetErrorBag('locale');

        foreach ($this->form->valueFields() as $field) {
            if ($field instanceof BelongsToSelect && $field->followsLanguage($this->resource) && ! $this->fieldReadOnly($field)) {
                $this->data[$field->name] = '';
            }
        }

        $this->relatedOptions = [];
        $this->decideRelatedModes();
    }

    /**
     * A saved record's language changed in the card's select (the move happens on Save): a language it may not take
     * brings its own back. The relationships that follow the language take the translation, in the new language, of
     * the record they hold (else nothing), and the taxonomies' terms theirs; the Address card follows.
     */
    private function moveTo(string $locale): void
    {
        $record = $this->record ?? abort(404);
        $own = $this->loadedLocale;
        $allowed = array_map(fn (Language $language): string => $language->code, $this->moveChoices());

        if (! in_array($locale, $allowed, true)) {
            $this->locale = $own;
        }

        $this->resetErrorBag('locale');
        $probe = clone $record;

        foreach ($this->form->valueFields() as $field) {
            if ($this->fieldReadOnly($field)) {
                continue;
            }

            if ($field instanceof BelongsToSelect && $field->followsLanguage($this->resource)) {
                $probe->setAttribute($field->name, $field->toStorage($this->data[$field->name] ?? null));
                $this->data[$field->name] = $this->locale === $own
                    ? $field->toForm($record->getOriginal($field->name))
                    : $field->toForm($field->translationKeyFor($this->resource, $probe, $this->locale));
            }

            if ($field instanceof Terms) {
                $ids = array_values(array_map(intval(...), (array) data_get($this->data, $field->name.'.ids', [])));
                data_set($this->data, $field->name, $this->locale === $own ? $field->toForm($field->idsOf($record)) : $field->stateIn($ids, $this->locale));
            }
        }

        $this->relatedOptions = [];
        $this->decideRelatedModes();
        unset($this->addressCard);
    }

    /**
     * The picker linked a record: show the group as it is now.
     */
    #[On('translations-changed')]
    public function translationsChanged(): void
    {
        unset($this->record, $this->translationSlots);
    }

    /**
     * Asks before a record leaves the translations: this one, or a live translation of it the user may open.
     */
    public function confirmUnlink(int $id): void
    {
        abort_if($this->unlinkTarget($id) === null, 404);

        $this->unlinkId = $id;
        $this->showUnlinkModal = true;
    }

    /**
     * Unlinks the record the dialog asked about (`UnlinkTranslation`, which checks `edit` on it); a refusal is a
     * danger toast.
     */
    public function unlink(UnlinkTranslation $unlinkTranslation): void
    {
        $this->showUnlinkModal = false;
        $target = $this->unlinkId !== null ? $this->unlinkTarget($this->unlinkId) : null;

        abort_if($target === null, 404);

        try {
            $unlinkTranslation->handle($this->user(), $this->resource, $target);
        } catch (ProtectedActionException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        $this->unlinkId = null;
        unset($this->record, $this->translationSlots);

        Flux::toast(variant: 'success', text: __('hata::resources.translations.unlinked', ['title' => $this->resource->getRecordTitle($target)]));
    }

    /**
     * The record itself, or a live translation of it within the resource's base query, by key; null for anything
     * else (and on a read-only form). Not public: the browser never gets the record's attributes.
     */
    protected function unlinkTarget(int $id): ?Model
    {
        $record = $this->record;

        if ($record === null || $this->readOnly() || ! $this->translates() || ! $this->resource->allowsTranslationRegrouping()) {
            return null;
        }

        if ($id === (int) $record->getKey()) {
            return $record;
        }

        return $this->resource->recordQuery()
            ->where($record->qualifyColumn(TranslationGroup::column($record)), $record->getAttribute(TranslationGroup::column($record)))
            ->whereKey($id)
            ->first();
    }

    protected function makeForm(): ResourceForm
    {
        return ResourceForm::for($this->resource);
    }

    protected function formRecord(): ?Model
    {
        return $this->record;
    }

    protected function formReadOnly(): bool
    {
        return $this->readOnly();
    }

    /**
     * Whether the field's control is disabled: the form's rule (read-only, `disabled()`), and a `shared()` field of a
     * new translation made by a user who may not edit its source (`sharedFieldsLocked()`).
     */
    public function fieldReadOnly(Field $field): bool
    {
        return $this->formFieldReadOnly($field) || ($field->isShared && $this->sharedFieldsLocked);
    }

    /**
     * Whether the `shared()` fields are disabled in a form that is otherwise editable: a new translation by a user who
     * may not edit its source, whose save takes the group's shared values and leaves the others alone (`SaveRecord`).
     */
    #[Computed]
    public function sharedFieldsLocked(): bool
    {
        return $this->source !== null
            && collect($this->form->valueFields())->contains(fn (Field $field): bool => $field->isShared)
            && ! $this->resource->allows('edit', $this->user(), $this->source);
    }

    /**
     * Whether every control is disabled: a saved record the user may view but not edit, a record in the trash, or
     * any record of a read-only resource (`Resource::allows()` refuses `edit` there).
     */
    public function readOnly(): bool
    {
        return $this->record !== null && ($this->trashed() || ! $this->resource->allows('edit', $this->user(), $this->record));
    }

    /**
     * Whether the page offers Delete: a live record the list's `delete` row action is registered for and allows.
     */
    #[Computed]
    public function canDelete(): bool
    {
        $record = $this->record;

        return $record !== null && ! $this->trashed() && ($this->deleteAction()?->allows($this->user(), $record, $this->listContext()) ?? false);
    }

    /**
     * How many records below the page's record go with it, to the trash or for good (a tree resource's, in the
     * record's state: one query, asked only while a dialog is open).
     */
    public function recordsBelow(): int
    {
        $record = $this->record;

        return $record === null ? 0 : count(RecordTree::for($this->resource)?->descendantKeys($record) ?? []);
    }

    /**
     * Whether a record in the trash offers the Trash tab's row action of this key (`restore`, `force-delete`): it is
     * registered and allows the record.
     */
    public function canInTrash(string $key): bool
    {
        $record = $this->record;

        return $record !== null && $this->trashed() && ($this->trashAction($key)?->allows($this->user(), $record, $this->listContext(trash: true)) ?? false);
    }

    /**
     * Restores the record in the trash through the Trash tab's row action `restore` (404 when it is not offered,
     * 403 when it does not allow the record), then opens the page again; a refusal is a danger toast.
     */
    public function restore(): void
    {
        $message = $this->runTrashAction('restore');

        if ($message === null) {
            return;
        }

        Toast::success($message !== '' ? $message : __('hata::resources.trash.restored', ['title' => $this->resource->getRecordTitle($this->record ?? abort(404))]));

        $this->redirect($this->resource->getUrl('edit', ['record' => $this->recordId]), navigate: true);
    }

    public function confirmForceDelete(): void
    {
        abort_unless($this->canInTrash('force-delete'), 403);

        $this->showForceDeleteModal = true;
    }

    /**
     * Deletes the record in the trash for good through the Trash tab's row action `force-delete`, then goes back to
     * the list's trash; a refusal (the record is in use) is a danger toast.
     */
    public function forceDelete(): void
    {
        $title = $this->resource->getRecordTitle($this->record ?? abort(404));
        $message = $this->runTrashAction('force-delete');
        $this->showForceDeleteModal = false;

        if ($message === null) {
            return;
        }

        $this->finished = true;

        Toast::success($message !== '' ? $message : __('hata::resources.trash.deleted', ['title' => $title]));

        $this->redirect($this->resource->getUrl('index', ['tab' => 'trash']), navigate: true);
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

            $this->redirect($this->resource->getUrl('edit', ['record' => $saved->getKey()]), navigate: true);

            return;
        }

        $this->fillForm($saved, afterSave: true);
        $this->loadedLocale = $this->resource->isTranslatable() ? (string) $saved->getAttribute('locale') : '';
        $this->locale = $this->loadedLocale !== '' ? $this->loadedLocale : $this->locale;
        $this->fillPublication($saved);
        $this->fillAddress($saved);
        // the cards as now stored (a block's placement signature, after the save wrote it)
        unset($this->formCards, $this->formCardContext);
        $this->mountExtensions($saved);
        unset($this->editorImages, $this->readOnlyMedia, $this->addressCard, $this->viewOnSite, $this->linkTitles);
        $this->recordPublic = null;
        $this->storedChoices = [];

        Flux::toast(variant: 'success', text: __('hata::forms.saved'));

        $this->dispatch('record-saved', title: $this->resource->getRecordTitle($saved).' - '.config('app.name'), state: $this->publicationState($saved));
    }

    /**
     * Saves the form and, once it is stored, shows the toast on this page and tells the browser to go on to the page
     * the user was leaving for (`form-leave`): a page of this site, else the resource's list. The browser navigates
     * itself, as `InteractsWithForm::saveAndGo()` explains.
     */
    public function saveAndGo(string $url): void
    {
        if ($this->store() === null) {
            return;
        }

        $this->finished = true;

        Flux::toast(variant: 'success', text: __('hata::forms.saved'));

        $this->dispatch('form-leave', url: $this->localUrl($url) ?? $this->resource->getUrl());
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

        $this->redirect($this->resource->getUrl(), navigate: true);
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

        if (! ($this->editableChildren($field)->isReorderable ?? false) || ! array_key_exists($from, $rows) || ! array_key_exists($to, $rows) || $from === $to) {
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
     * A field that files the record under a parent on the public site also gives each record's path (`path`), for
     * the Address card's prefix.
     *
     * @return list<array{id: int, label: string, path?: string}>
     */
    #[Renderless]
    public function searchRelated(string $field, string $term): array
    {
        $relation = $this->form->belongsTo($field);

        if ($relation === null || $this->readOnly()) {
            return [];
        }

        $found = [];

        $paths = $this->isAddressParent($relation) ? [] : null;

        foreach ($relation->search($this->resource, $this->choosingRecord(), mb_substr($term, 0, 100), $paths) as $id => $label) {
            $found[] = ['id' => $id, 'label' => $label, ...($paths !== null ? ['path' => $paths[$id] ?? ''] : [])];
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

        $options = $this->relatedOptions[$field->name] ??= $this->readOptions($field);
        $options = array_slice($options, 0, BelongsToSelect::SELECT_LIMIT, true);
        $stored = $this->record?->getOriginal($field->name);

        // The record keeps a related record that can no longer be chosen (in the trash): offer it, marked, so the
        // select still shows it.
        if (is_numeric($stored) && ! array_key_exists((int) $stored, $options)) {
            if (! array_key_exists($field->name, $this->storedChoices)) {
                $this->storedChoices[$field->name] = $field->chosenLabel($this->resource, $this->record, $stored);
            }

            $label = $this->storedChoices[$field->name];

            if ($label !== null) {
                $options = [(int) $stored => $label] + $options;
            }
        }

        return $options;
    }

    /**
     * The public paths of a select field's choices (key => path), when the field files the record under a parent on
     * the public site; empty otherwise. Read with the choices (`relatedOptions()`), no query of its own.
     *
     * @return array<int, string>
     */
    public function relatedPaths(BelongsToSelect $field): array
    {
        return $this->relatedPaths[$field->name] ?? [];
    }

    /**
     * The foreign keys that file the record under a parent on the public site (its tree's, the `under()` one's),
     * for a resource with public pages; none otherwise. In memory.
     *
     * @return list<string>
     */
    public function addressParentKeys(): array
    {
        return $this->resource->hasPublicPages() ? app(ResourcePaths::class)->parentKeys($this->resource, $this->resource->newModel()) : [];
    }

    /**
     * Why a select `BelongsToSelect` field that follows the record's language offers nothing: no related record in
     * that language yet. The hint names the related resource and links to its form in that language for a user who
     * may create one; null while the field has choices, searches in a dialog, does not follow the language, or the
     * form is read-only. No query beyond the field's choices.
     *
     * @return array{text: string, url: string|null}|null
     */
    public function relatedEmptyHint(BelongsToSelect $field): ?array
    {
        if ($this->readOnly() || ! $field->followsLanguage($this->resource) || $this->relatedSearches($field) || $this->relatedOptions($field) !== []) {
            return null;
        }

        $related = app(Resources::class)->forModel($field->relatedModel($this->resource->newModel()));
        $language = $this->language();
        $url = $related !== null && $related->allows('create', $this->user()) ? $this->relatedUrl($related, 'create', ['locale' => $language->code]) : null;

        return [
            'text' => (string) __('hata::resources.belongs_to.empty_language', [
                'items' => $related?->pluralModelLabel() ?? $this->form->labelFor($field),
                'language' => $language->native,
            ]),
            'url' => $url,
        ];
    }

    /**
     * The display value of the record a `BelongsToSelect` field holds, for its closed dialog field: one query, none while
     * it holds nothing.
     */
    public function relatedLabel(BelongsToSelect $field): ?string
    {
        return $field->chosenLabel($this->resource, $this->choosingRecord(), $this->data[$field->name] ?? null);
    }

    /**
     * What the card of a related list (`HasManyRepeater::asList()`) draws, or null when there is none to draw: on the edit
     * page only, for a user the related resource allows to `view`. The related resource's first columns, one page of
     * the record's related records within its `getEloquentQuery()` (the count and the page query, and one query per eager load
     * of the columns, whatever the number of records), each row linked to its edit page, and the address of Add (the
     * related create page with the foreign key, `?maker_id=5`) for a user the related resource allows to `create`.
     *
     * @return array{resource: \Hata\Resources\Resource, columns: list<TableColumn>, records: LengthAwarePaginator<int, Model>, context: ListContext, rowUrl: Closure(Model): ?string, createUrl: string|null}|null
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

        $columns = $field->listColumns($related);

        return [
            'resource' => $related,
            'columns' => $columns,
            'records' => $field->relatedPage($record, $related, $columns),
            'context' => new ListContext($related->target(), null, resource: $related),
            'rowUrl' => fn (Model $child): ?string => $this->relatedUrl($related, 'edit', ['record' => $child->getKey()]),
            'createUrl' => $related->allows('create', $user)
                ? $this->relatedUrl($related, 'create', [$relation->getForeignKeyName() => $record->getKey(), ...$this->childLocale($related, $record)])
                : null,
        ];
    }

    /**
     * The address of a page of a related resource in the form's panel (the current one); null when the panel does not
     * list the resource (or it has no such page), so a link never leads out of the panel.
     *
     * @param  array<string, mixed>  $parameters
     */
    private function relatedUrl(Resource $related, string $page, array $parameters): ?string
    {
        $panel = app(CurrentPanel::class)->get();

        return $related->hasPage($page, $panel) ? $related->getUrl($page, $parameters, $panel) : null;
    }

    /**
     * The language a related list's Add opens the child's form in: the parent's, when the child is translatable, the
     * site has more than one language and the parent's is switched on (else the child's form takes its default).
     *
     * @return array{locale?: string}
     */
    private function childLocale(Resource $related, Model $record): array
    {
        $locale = $record->getAttribute('locale');

        return ResourceTranslations::shown($related) && is_string($locale) && app(ContentLocales::class)->isActive($locale) ? ['locale' => $locale] : [];
    }

    /**
     * What a relationship's choices are read for: the saved record, or on the create page a new model in the chosen
     * language (a translatable resource), whose choices follow that language.
     */
    private function choosingRecord(): ?Model
    {
        if ($this->recordId !== null) {
            $record = $this->record;

            // a record moving to another language chooses among that language's records
            return $record !== null && $this->moving() ? (clone $record)->setAttribute('locale', $this->locale) : $record;
        }

        return $this->resource->isTranslatable() && $this->locale !== '' ? $this->resource->newModel()->setAttribute('locale', $this->locale) : null;
    }

    /**
     * Reads the create page's translation from the address (see the class): its language, its source and whether it
     * is a copy. False when the page redirects to the translation the group already has.
     */
    private function mountTranslation(): bool
    {
        $locales = app(ContentLocales::class);
        $requested = request()->query('locale');
        $from = request()->query('from');

        if (is_string($requested) && $requested !== '') {
            abort_unless($locales->isActive($requested), 404);
            $this->locale = $requested;
        } else {
            $remembered = session($this->resource->localeSessionKey());
            $this->locale = is_string($remembered) && $locales->isActive($remembered) ? $remembered : $locales->defaultCode();
        }

        if ($from === null) {
            return true;
        }

        abort_unless(is_string($from) && ctype_digit($from), 404);

        $this->fromId = (int) $from;
        $this->copy = request()->query('copy') === '1';
        $source = $this->source ?? abort(404);
        // a source the actor may not see (a policy rule) is not copied into a new translation
        abort_unless($this->resource->allows('view', $this->user(), $source), 403);
        $existing = $this->resource->recordQuery()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->where($source->qualifyColumn(TranslationGroup::column($source)), $source->getAttribute(TranslationGroup::column($source)))
            ->where($source->qualifyColumn('locale'), $this->locale)
            ->first();

        if ($existing !== null) {
            $this->redirect($this->resource->getUrl('edit', ['record' => $existing->getKey()]), navigate: true);

            return false;
        }

        return true;
    }

    /**
     * Fills the form and its rows, on mount and after a save: the resource's `beforeFill()`, then the form state of
     * the saved record (through `mutateFormDataBeforeFill()`), else a new record's defaults with the translation's
     * copied values and the parents the address names, then `afterFill()`, whose state the form takes. The folded
     * items are those the final state starts with (a translation's copied blocks folded as the source's open); after
     * a save the items keep the keys they were saved with and the editor's folds (`Form::withRowKeysOf()`), so an
     * open block stays open with its editors mounted.
     */
    private function fillForm(?Model $saved, bool $afterSave = false): void
    {
        $resource = $this->resource;
        $before = $afterSave ? $this->data : null;
        $folded = $this->foldedRows;
        $resource->beforeFill($saved);

        $this->form->fill($saved, $saved !== null ? fn (array $data): array => $resource->mutateFormDataBeforeFill($data, $saved) : null);
        $this->children = $this->form->fillChildren($saved);

        if ($saved === null && $this->source !== null) {
            $state = TranslationState::for($resource, $this->source, $this->locale, $this->copy);
            $this->data = [...$this->data, ...$state['data']];
            $this->children = [...$this->children, ...$state['children']];
        }

        if ($saved === null) {
            $this->prefillRelations();
        }

        $this->data = $resource->afterFill($this->data, $saved);

        if ($before !== null) {
            $this->data = $this->form->withRowKeysOf($this->data, $before);
            $this->foldedRows = array_intersect_key($folded, array_flip($this->form->rowKeysOf($this->data)));
        } else {
            $this->foldedRows = $this->form->foldedRowsOf($this->data);
        }

        // a new translation's copied blocks of an unknown kind are stored ones too
        $this->keptRows = $this->form->keptRowsOf($this->data);
    }

    /**
     * Decides once, when the page opens, whether each `BelongsToSelect` field is a select or a search dialog: one query of
     * its choices each, kept for the first render of a select.
     */
    private function decideRelatedModes(): void
    {
        foreach ($this->form->valueFields() as $field) {
            if ($field instanceof BelongsToSelect) {
                $this->decideRelatedMode($field);
            }
        }
    }

    private function decideRelatedMode(BelongsToSelect $field): void
    {
        $options = $this->readOptions($field);
        $this->relatedSearch[$field->name] = count($options) > BelongsToSelect::SELECT_LIMIT;

        if (! $this->relatedSearch[$field->name]) {
            $this->relatedOptions[$field->name] = $options;
        }
    }

    /**
     * A select field's choices (one query), with their paths kept in `relatedPaths` for a field that files the record
     * under a parent on the public site.
     *
     * @return array<int, string>
     */
    private function readOptions(BelongsToSelect $field): array
    {
        if (! $this->isAddressParent($field)) {
            return $field->options($this->resource, $this->choosingRecord());
        }

        $paths = [];
        $options = $field->options($this->resource, $this->choosingRecord(), $paths);
        $this->relatedPaths[$field->name] = $paths;

        return $options;
    }

    private function isAddressParent(BelongsToSelect $field): bool
    {
        return in_array($field->name, $this->addressParentKeys(), true);
    }

    /**
     * Takes each `BelongsToSelect` field's value from the query string under its foreign key, when it names a record the
     * field may choose and the field is not disabled; anything else is ignored.
     */
    private function prefillRelations(): void
    {
        foreach ($this->form->valueFields() as $field) {
            $value = request()->query($field->name);

            if ($field instanceof BelongsToSelect && is_string($value) && ! $this->fieldReadOnly($field) && $field->allows($this->resource, $this->choosingRecord(), $value)) {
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

        $field = $this->form->hasMany($relation);

        return $field !== null && ! $this->fieldReadOnly($field) ? $field : null;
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
        $resource = $this->resource;

        return new FormContext($resource->target(), $resource->contentType(), $this->user(), $this->recordId === null, $resource, $resource->isTranslatable() && $this->locale !== '' ? $this->locale : null, $this->record, $this->source);
    }

    /**
     * Saves the form through `SaveRecord` with the cards, or shows why it could not: the form's and the cards'
     * errors together (nothing stored), a card's failure (the save rolled back), or a `ProtectedActionException` a
     * hook threw (rolled back): under the field it names (`data.<field>`), else as a danger toast.
     */
    private function store(): ?Model
    {
        $record = $this->record;
        $user = $this->user();

        abort_unless($this->resource->allows($record === null ? 'create' : 'edit', $user, $record), 403);
        abort_if($record !== null && RecordTrash::isTrashed($record), 403);

        // Each save reports what is wrong now: errors of an earlier attempt that were fixed go away.
        $this->resetErrorBag();
        // a block of an unknown kind is saved only as it was stored (`HasRows::$keptRows`)
        $this->data = $this->form->withKeptRows($this->data, $this->keptRows);

        $cardErrors = [...$this->extensionErrors(), ...$this->menuDepthErrors()];

        if ($cardErrors !== []) {
            $this->showErrors([...$this->formErrors($record), ...$cardErrors]);

            return null;
        }

        try {
            return app(SaveRecord::class)->handle($user, $this->resource, $record, $this->data, fn (Model $saved) => $this->saveCardsHoldingMenuDepth($saved), $this->children, $this->newTranslation($record), $this->resource->publishesInForm() ? $this->publication : null, $this->addressForSave($record));
        } catch (ValidationException $exception) {
            // a refused save may have left values (a new language) on the loaded record: load the stored one again
            unset($this->record);
            $this->showErrors($exception->errors());
        } catch (FormCardFailed $failure) {
            // The rolled-back save left its values on the loaded record: load the stored one again.
            unset($this->record);
            $this->showCardFailure($failure);
            $this->dispatch('record-form-invalid');
        } catch (ProtectedActionException $exception) {
            // A hook refused the save (rolled back): under the field it names, else as a toast.
            unset($this->record);

            if ($exception->field !== null) {
                $this->showErrors([Form::STATE_PATH.'.'.$exception->field => [$exception->getMessage()]]);
            } else {
                Flux::toast(variant: 'danger', text: $exception->getMessage());
            }
        }

        return null;
    }

    /**
     * The publication of the page's record (see the class): a saved record's status and date; for a new one, published
     * for a user who may edit, unless it is a translation, else a draft, without a date.
     */
    private function fillPublication(?Model $saved): void
    {
        if (! $this->resource->publishesInForm()) {
            return;
        }

        // a new record is the actor's (an editor may choose another author), a copy keeps its source's author
        $author = $this->resource->authoredInForm()
            ? ['author_id' => (string) ($saved?->getAttribute('author_id') ?? ($this->copy ? $this->source?->getAttribute('author_id') : null) ?? ($saved === null ? $this->user()->getAuthIdentifier() : ''))]
            : [];

        if ($saved === null) {
            $publishes = $this->fromId === null && $this->resource->allows('edit', $this->user());
            $this->publication = ['status' => ($publishes ? EntryStatus::Published : EntryStatus::Draft)->value, 'published_at' => '', ...$author];

            return;
        }

        $status = $saved->getAttribute('status');
        $date = $saved->getAttribute('published_at');

        $this->publication = [
            'status' => ($status instanceof EntryStatus ? $status : EntryStatus::Draft)->value,
            'published_at' => $date instanceof \DateTimeInterface ? Date::instance($date)->tz((string) config('hata.panel.timezone'))->format('Y-m-d\TH:i') : '',
            ...$author,
        ];
    }

    /**
     * The users the Publication card's author select offers (`EntryAuthors`: those who may create the resource's
     * records), with the record's own author kept: one query, none without an author.
     *
     * @return array<int|string, string>
     */
    #[Computed]
    public function authorOptions(): array
    {
        if (! $this->resource->authoredInForm()) {
            return [];
        }

        $options = EntryAuthors::options($this->resource);
        $current = $this->record?->getAttribute('author_id');

        if ($current !== null && ! array_key_exists($current, $options)) {
            $options[$current] = (string) Hata::userModel()::query()->whereKey($current)->value('name');
        }

        return $options;
    }

    /**
     * The Address card's slug: the saved record's, else the one the title gives (a copy's), following the title (see
     * `$address`). Nothing without public pages.
     */
    private function fillAddress(?Model $saved): void
    {
        if (! $this->resource->hasPublicPages()) {
            return;
        }

        if ($saved !== null) {
            $this->address = ['slug' => (string) $saved->getAttribute('slug'), 'follows' => false, 'auto' => ''];

            return;
        }

        $title = data_get($this->data, $this->resource->recordTitleAttribute());
        $slug = is_string($title) ? Slugs::from($title, $this->formLocale()) : '';

        $this->address = ['slug' => $slug, 'follows' => true, 'auto' => $slug];
    }

    /**
     * The slug a title gives in the form's language, for the browser while a new record's slug follows its title
     * (`followSlug()`): no query, nothing rendered. The free one (`-2`… when taken) is made on Save.
     */
    #[Renderless]
    public function slugFromTitle(string $title): string
    {
        return Slugs::from(mb_substr($title, 0, 255), $this->formLocale());
    }

    /**
     * The Address card's values as `SaveRecord` takes them: a new record's slug that is still the one its title gave
     * (`auto`) is left empty, so the save makes the free one from the title.
     *
     * @return array{slug: string}|null
     */
    private function addressForSave(?Model $record): ?array
    {
        if ($this->addressCard === null) {
            return null;
        }

        $slug = is_string($this->address['slug'] ?? null) ? $this->address['slug'] : '';
        // still the slug the title gave (not one typed over it): the save makes the free one from the title
        $follows = $record === null && $slug !== '' && $slug === ($this->address['auto'] ?? null);

        return ['slug' => $follows ? '' : $slug];
    }

    /**
     * What the Address card draws, or null for a resource without public pages (no query then): `prefix`, the path
     * in front of the slug (the language's prefix, the base, the parent's path); `host`; `hasBase`, whether the
     * resource has pages in the record's language; `url`, the saved record's address when it has one and is not in
     * the trash, and `open` whether "Open on site" is offered (a public record in a switched-on language, or a user
     * who may edit, who gets the preview), labelled `public`ly or as a preview; public is the lookup's rule
     * (`ResourceSource::isPublic()`: one query, by the key, only for a resource that narrows its public query). The
     * parent's path comes from the record's own stored path while the form keeps its parent (no query), else from the
     * parent the form names (one query).
     *
     * For the browser (`adminForm`'s `addressPrefix()`, which follows the parent fields without a request): `root`,
     * the prefix without a parent; `parents`, the foreign keys that may file the record, in the order they win (its
     * tree's, then the `under()` one's); `known`, the path of the parent the form holds now (foreign key => key =>
     * path), for a parent the field does not list (a search dialog's, one in the trash).
     *
     * @return array{prefix: string, root: string, parents: list<string>, known: array<string, array<string, string>>, host: string, hasBase: bool, url: string|null, open: bool, public: bool}|null
     */
    #[Computed]
    public function addressCard(): ?array
    {
        $resources = app(Resources::class);
        $resource = $this->resource;
        if (! $resource->hasPublicPages()) {
            return null;
        }

        $paths = app(ResourcePaths::class);

        $locales = app(ContentLocales::class);
        $record = $this->record;
        $locale = $resource->isTranslatable() ? $this->locale : $locales->defaultCode();
        $locale = $locale !== '' ? $locale : $locales->defaultCode();

        $probe = $record !== null ? clone $record : $resource->newModel()->setAttribute('locale', $locale);
        // a record moving to another language: its address there
        $moving = $record !== null && $resource->isTranslatable() && $this->moving();

        if ($moving) {
            $probe->setAttribute('locale', $locale);
        }
        $fields = collect($this->form->valueFields())->keyBy('name');
        $parentKeys = $paths->parentKeys($resource, $probe);

        foreach ($parentKeys as $foreignKey) {
            if ($fields->has($foreignKey) && array_key_exists($foreignKey, $this->data)) {
                $probe->setAttribute($foreignKey, $fields->get($foreignKey)->toStorage($this->data[$foreignKey]));
            }
        }

        $prefix = $paths->prefix($resource, $probe, $locale);
        $root = $paths->root($resource, $locale);
        $hasBase = $root !== null;
        $root ??= '/'.implode('', array_map(fn (string $segment): string => trim($segment, '/').'/', array_filter([$locales->canonicalPrefix($locale)], fn (?string $segment): bool => $segment !== null && $segment !== '')));
        // the parent's path is what the prefix holds after the root
        $parentPath = strlen($prefix) > strlen($root) ? substr($prefix, strlen($root), -1) : null;
        $relation = $paths->parentRelation($resource, $probe);
        $activeKey = $relation !== null ? $probe->{$relation}()->getForeignKeyName() : null;
        $url = $record !== null && ! $this->trashed() && ! $moving ? $resource->getPublicUrl($record, $locale) : null;
        // The lookup's own rule (a narrowed public query is one query, by the key): a record it hides opens as a preview.
        $public = $url !== null && $locales->isActive($locale) && $this->recordIsPublic($record);

        return [
            'prefix' => $prefix,
            'root' => $root,
            'parents' => $parentKeys,
            'known' => $activeKey !== null && $parentPath !== null ? [$activeKey => [(string) $probe->getAttribute($activeKey) => $parentPath]] : [],
            'host' => $locales->host(),
            'hasBase' => $hasBase,
            'url' => $url,
            'open' => $url !== null && ($public || $resource->allows('edit', $this->user(), $record)),
            'public' => $public,
        ];
    }

    /**
     * The header's "View on site" (`<x-hata::admin.view-on-site>`), or null for none: a new record, one in the trash,
     * or a resource whose `getPublicUrl()` gives no address (no query then). The rule is content's
     * (ViewOnSite::forForm()); publicness is the lookup's, shared with the Address card (recordIsPublic()).
     */
    #[Computed]
    public function viewOnSite(): ?ViewOnSite
    {
        $record = $this->record;

        if ($record === null || $this->trashed()) {
            return null;
        }

        return ViewOnSite::forForm($this->resource, $record, $this->user(), fn (): bool => $this->recordIsPublic($record));
    }

    /**
     * Whether everyone may see the saved record, by the rule of the public lookup: the `resources` public source's
     * (`Hata::publicSources()`, ResourceSource::isPublic(); one query, by the key, only for a resource that narrows its
     * public query), not public when a site removed the source. Asked once per render, for the header and the
     * Address card together.
     */
    private function recordIsPublic(Model $record): bool
    {
        if ($this->recordPublic !== null) {
            return $this->recordPublic;
        }

        return $this->recordPublic = $this->resource->isRecordPublic($record);
    }

    /**
     * The saved record's state as the browser's Save label reads it (`draft`, `scheduled`, `published`), or null
     * without publishing.
     */
    public function publicationState(?Model $record): ?string
    {
        $state = $record !== null && $this->resource->publishes() && method_exists($record, 'state') ? $record->state() : null;

        return $state instanceof EntryState ? strtolower($state->name) : null;
    }

    /**
     * Whether the saved record is moving to the language the card chose (on Save).
     */
    private function moving(): bool
    {
        return $this->recordId !== null && $this->loadedLocale !== '' && $this->locale !== $this->loadedLocale;
    }

    /**
     * What a new record of a translatable resource is saved as: its language and, for a translation, its source.
     */
    private function newTranslation(?Model $record): ?NewTranslation
    {
        if (! $this->resource->isTranslatable() || $this->locale === '') {
            return null;
        }

        // a saved record moves to the language the card chose (`SaveRecord`'s language move)
        if ($record !== null) {
            return $this->moving() ? new NewTranslation($this->locale) : null;
        }

        return new NewTranslation($this->locale, $this->source);
    }

    /**
     * The form's own validation errors, keyed `data.<name>` and `children.<relation>…`, without writing anything.
     *
     * @return array<string, list<string>>
     */
    private function formErrors(?Model $record): array
    {
        /** @var array<string, list<string>> */
        return Validator::make(['data' => $this->data, 'children' => $this->children], $this->form->rules($record ?? $this->choosingRecord()), [], $this->form->attributeLabels($this->data))->errors()->toArray();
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
     * The Trash tab's registered row action of this key, when it is a handler shown there.
     */
    private function trashAction(string $key): ?RowAction
    {
        foreach (app(RowActions::class)->for($this->user(), $this->listContext(trash: true)) as $action) {
            if ($action->key === $key && ! $action->isLink()) {
                return $action;
            }
        }

        return null;
    }

    /**
     * Runs the Trash tab's row action on the page's record in the trash: its message ('' when it gave none), or null
     * when it refused (shown as a danger toast).
     */
    private function runTrashAction(string $key): ?string
    {
        $record = $this->record ?? abort(404);
        $user = $this->user();
        $context = $this->listContext(trash: true);
        $action = $this->trashed() ? $this->trashAction($key) : null;

        abort_if($action === null, 404);
        abort_unless($action->allows($user, $record, $context), 403);

        $handler = (string) $action->handler;

        try {
            $message = app($handler)($record, $user, $context);
        } catch (ProtectedActionException $exception) {
            // A refused restore or delete left the record as it was: read it again.
            unset($this->record);
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return null;
        } catch (ValidationException $exception) {
            $first = collect($exception->errors())->flatten()->first();
            Flux::toast(variant: 'danger', text: is_string($first) ? $first : $exception->getMessage());

            return null;
        }

        return is_string($message) ? $message : '';
    }

    /**
     * What the list's row actions are told: the resource's list, in the tab (`all`, or `trash` for a record there).
     */
    private function listContext(bool $trash = false): ListContext
    {
        return new ListContext($this->resource->target(), null, $trash ? 'trash' : 'all', resource: $this->resource, trash: $trash);
    }

    /**
     * The language the field views draw in: the record's (or the one it moves to) on a translatable resource, else the
     * site's default content language.
     */
    public function formLocale(): string
    {
        return $this->resource->isTranslatable() && $this->locale !== '' ? $this->locale : app(ContentLocales::class)->defaultCode();
    }

    /**
     * A menu items field of the form (a content type's `fields.<name>`), while the form may be changed.
     */
    protected function editableMenuItems(string $name): ?MenuItems
    {
        $field = $this->form->field($name);

        return $field instanceof MenuItems && ! $this->readOnly() ? $field : null;
    }

    protected function menuItemsModel(string $name): string
    {
        return Form::STATE_PATH.'.'.$name;
    }

    /**
     * A menu block's limit: the levels the theme in use draws in the position chosen in the form's Placement card
     * (`menuDepth` in its manifest), when fewer than the field allows. Read from the manifest, no query.
     *
     * @return array{depth: int, position: string}|null
     */
    public function menuDepthLimit(MenuItems $field): ?array
    {
        $position = $this->extensions[BlockPlacementCard::KEY]['position'] ?? null;

        if (! is_string($position) || $position === '') {
            return null;
        }

        $positions = app(BlockPositions::class);
        $depth = $positions->menuDepth($position);

        return $depth !== null && $depth < $field->getMaxDepth() ? ['depth' => $depth, 'position' => $positions->label($position)] : null;
    }

    /**
     * The menus deeper than their limit (`menuDepthLimit()`), each refused under its field: the items are never cut,
     * so the editor moves them up (or picks another position) before the save.
     *
     * @return array<string, list<string>>
     */
    private function menuDepthErrors(): array
    {
        $errors = [];

        foreach ($this->form->fields() as $field) {
            $limit = $field instanceof MenuItems ? $this->menuDepthLimit($field) : null;

            if ($limit === null) {
                continue;
            }

            $model = $this->menuItemsModel($field->name);

            if (self::menuHeight(data_get($this, $model)) > $limit['depth']) {
                $errors[$model] = [trans_choice('hata::content.form.menu.too_deep_for_position', $limit['depth'], ['depth' => $limit['depth'], 'position' => $limit['position']])];
            }
        }

        return $errors;
    }

    /**
     * Saves the cards (inside the save's transaction) and, for a menu block, checks the menus against the position the
     * group is stored in once they are saved: the form's own menu (a form left open while someone else moved the
     * block keeps the stored position, which the check before the save could not see) and, when the position changed,
     * the group's other translations, each with menus of their own. A menu too deep refuses the save, rolled back,
     * naming its language. Two reads of the placement (locked) and one of the group's records, for a form with a menu.
     *
     * @throws ValidationException under the menu field
     */
    private function saveCardsHoldingMenuDepth(Model $saved): void
    {
        $menus = array_values(array_filter($this->form->fields(), fn (Field $field): bool => $field instanceof MenuItems));
        $group = $menus !== [] && $saved instanceof Entry ? (int) $saved->entry_group_id : null;
        $stored = fn (): ?string => BlockPlacement::query()->where('entry_group_id', $group)->lockForUpdate()->value('position');
        $before = $group !== null ? $stored() : null;

        $this->saveExtensions($saved);

        if ($group === null) {
            return;
        }

        $position = $stored();
        $depth = is_string($position) ? app(BlockPositions::class)->menuDepth($position) : null;

        if ($depth === null) {
            return;
        }

        $label = app(BlockPositions::class)->label((string) $position);
        $translations = null;
        $errors = [];

        foreach ($menus as $field) {
            if ($depth >= $field->getMaxDepth()) {
                continue;
            }

            $model = $this->menuItemsModel($field->name);
            $messages = [];

            if (self::menuHeight(data_get($this, $model)) > $depth) {
                $messages[] = trans_choice('hata::content.form.menu.too_deep_for_position', $depth, ['depth' => $depth, 'position' => $label]);
            }

            if ($position !== $before) {
                $translations ??= Entry::query()->where('entry_group_id', $group)->whereKeyNot($saved->getKey())->orderBy('locale')->get(['id', 'locale', 'fields']);

                foreach ($translations as $translation) {
                    $levels = self::menuHeight(data_get(['fields' => $translation->fields], $field->name));

                    if ($levels > $depth) {
                        $messages[] = trans_choice('hata::content.form.menu.too_deep_translation', $levels, [
                            'language' => app(ContentLocales::class)->language((string) $translation->locale)->name,
                            'levels' => $levels,
                            'depth' => $depth,
                            'position' => $label,
                        ]);
                    }
                }
            }

            if ($messages !== []) {
                $errors[$model] = $messages;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * The levels of a menu's items (0 for none).
     */
    private static function menuHeight(mixed $items): int
    {
        $height = 0;

        foreach (is_array($items) ? $items : [] as $item) {
            $height = is_array($item) ? max($height, MenuItems::height($item)) : $height;
        }

        return $height;
    }

    /**
     * Whether a field of the form holds links (a content type's `Link`, `MenuItems`), or the form has a block's
     * Placement card: the page then mounts the record picker.
     */
    #[Computed]
    public function holdsLinks(): bool
    {
        return array_any($this->form->valueFields(), fn (Field $field): bool => $field->holdsLinks())
            || collect($this->formCards)->contains(fn (FormCard $card): bool => $card->holdsLinks);
    }

    /**
     * The resources whose records the user may link to (`Link::viewableResources()`), for the link editors' kind
     * select. In memory, once per render.
     *
     * @return array<string, resource>
     */
    #[Computed]
    public function linkResources(): array
    {
        return Link::viewableResources(Auth::user());
    }

    /**
     * The titles of the records the form's links lead to (`LinkTitles`): one query for the content links, one per
     * resource linked; none without any link.
     *
     * @return array<int|string, array{title: string, locale: string, type: string, hierarchical: bool, withheld: bool}>
     */
    #[Computed]
    public function linkTitles(): array
    {
        $links = [];

        foreach ($this->form->valueFields() as $field) {
            if ($field->holdsLinks()) {
                $links = [...$links, ...$field->links(data_get($this->data, $field->name))];
            }
        }

        if ($links === []) {
            return [];
        }

        $user = Auth::user();

        return LinkTitles::for(MenuLink::groups($links), MenuLink::records($links), $this->formLocale(), $user instanceof HataUser ? $user : null);
    }

    private function user(): HataUser
    {
        $user = Auth::user();

        abort_unless($user instanceof HataUser, 403);

        return $user;
    }
}
