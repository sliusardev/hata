<?php

namespace Hata\Livewire\Admin;

use Hata\Actions\Action;
use Hata\Actions\ActionGroup;
use Hata\Actions\ActionList;
use Hata\Actions\BuiltInActions\ResourceListActions;
use Hata\Actions\CancelAction;
use Hata\Actions\Concerns\InteractsWithActions;
use Hata\Actions\Contracts\HasActions;
use Hata\Actions\DeleteAction;
use Hata\Actions\ForceDeleteAction;
use Hata\Actions\ReplicateAction;
use Hata\Actions\Resources\SaveRecord;
use Hata\Actions\Resources\UnlinkTranslation;
use Hata\Actions\RestoreAction;
use Hata\Actions\SaveAction;
use Hata\Actions\ViewOnSiteAction;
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
use Hata\Forms\RowsPath;
use Hata\Hata;
use Hata\Livewire\Admin\Concerns\ChoosesRelatedRecords;
use Hata\Livewire\Admin\Concerns\HasFormExtensions;
use Hata\Livewire\Admin\Concerns\HasMenuItemsTree;
use Hata\Livewire\Admin\Concerns\ShowsRelationManagers;
use Hata\Livewire\Admin\Concerns\ShowsResourceCluster;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Notifications\Notification;
use Hata\Panels\Concerns\InteractsWithPanel;
use Hata\Panels\CurrentPanel;
use Hata\Resources\NewTranslation;
use Hata\Resources\RelationManagers\ReturnAddress;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Resources\Resources;
use Hata\Resources\TranslationState;
use Hata\Support\Admin\Forms\FormCard;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\PageWidgets;
use Hata\Support\Admin\Translations\TranslationSlot;
use Hata\Support\Content\EntryAuthors;
use Hata\Support\Content\LinkTitles;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Localization\Language;
use Hata\Support\PublicSite\Slugs;
use Hata\Support\Resources\RecordTrash;
use Hata\Support\Resources\ResourcePaths;
use Hata\Support\Resources\ResourceSource;
use Hata\Support\Resources\ResourceTranslations;
use Hata\Support\Resources\SharedRows;
use Hata\Support\Resources\TranslationGroup;
use Hata\Support\Resources\ViewOnSite;
use Hata\Widgets\Concerns\DrawsPageWidgets;
use Hata\Widgets\HasPageWidgets;
use Hata\Widgets\WidgetGrid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Renderless;
use Livewire\Component;

/**
 * The create and edit pages of a resource's record: the resource's fields (in its sections, in the main column or
 * the side one), the form cards registered under `resources.*` and `resources.<key>`, Save through `SaveRecord`
 * (a new record then opens on its edit page, a saved one stays), "Save and go" from the leave-page warning, and
 * Delete through the list's registered `delete` row action. A user with `view` but not `edit` sees the record
 * read-only, as every user does on a read-only resource (`Resource::readOnly()`, which has no create page), and
 * every write of a read-only form is a 403. A `BelongsToSelect` field is decided once, when the page opens, to be a select
 * (its choices read on every render, one query each) or a search dialog (`searchRelated()`, and on a render only the
 * chosen record's name). Opened from a relation manager in pages mode (`?return=`, `ReturnAddress`), the page goes
 * back to the parent: its back link names the parent, a new record is tied to it (the foreign key, or the morph pair,
 * set by `SaveRecord` and its field left out) and its Save goes back, as does Delete; a saved record's Save stays. The rows of a `HasManyRepeater` field are `children[<relation>]`,
 * read when the page opens (one query per relation) and changed only in the page's state by the field's row actions (`add`,
 * `delete`, `reorder`: `fieldBuiltIns()`) until Save. Under the record on the edit page, the resource's relation
 * managers (`ShowsRelationManagers`): a tab each, only the open one mounted, each its own component, so its search,
 * pages and actions leave the form's unsaved values as they are. The pages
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
 * list's registered row action of the Trash tab (`restore`, `forceDelete`) as the registries hold it; Delete there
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
 * @property-read bool $sharedFieldsLocked
 * @property-read list<TranslationSlot> $translationSlots
 * @property-read ViewOnSite|null $viewOnSite
 * @property-read array{prefix: string, root: string, parents: list<string>, known: array<string, array<string, string>>, host: string, hasBase: bool, url: string|null, open: bool, public: bool}|null $addressCard
 * @property-read array<int|string, string> $authorOptions
 * @property-read bool $holdsLinks
 * @property-read array<string, resource> $linkResources
 * @property-read array<int|string, array{title: string, locale: string, type: string, hierarchical: bool, withheld: bool}> $linkTitles
 */
abstract class ResourceFormPage extends Component implements HasActions, HasPageWidgets
{
    use ChoosesRelatedRecords;
    use DrawsPageWidgets;
    use HasFormExtensions;
    use HasMenuItemsTree;
    use InteractsWithActions {
        visibleActionsIn as private allVisibleActionsIn;
    }
    use InteractsWithForm {
        fieldReadOnly as formFieldReadOnly;
        fieldBuiltIns as formFieldBuiltIns;
    }
    use InteractsWithPanel;
    use ShowsRelationManagers;
    use ShowsResourceCluster;

    #[Locked]
    public string $resourceKey = '';

    /**
     * The record the page edits; null on the create page.
     */
    #[Locked]
    public ?int $recordId = null;

    /**
     * The parent's edit page this page goes back to (`?return=`, given by a relation manager in pages mode), as
     * accepted when the page opened (`ReturnAddress`); empty without one. Read again on every request that uses it.
     */
    #[Locked]
    public string $returnTo = '';

    /**
     * This request's reading of `returnTo`.
     */
    private ?ReturnAddress $returnAddress = null;

    private bool $returnRead = false;

    /**
     * This request's tie, once checked (`tie()`).
     *
     * @var array<string, mixed>|null
     */
    private ?array $tied = null;

    /**
     * The rows of the `HasManyRepeater` fields: relation → list of `{id: ?int, …sub-field values}`.
     *
     * @var array<string, list<array<string, mixed>>>
     */
    public array $children = [];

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
     * What the rows shared by the translations held when the form read them (relation → `SharedRows::fingerprint()`):
     * rows left as they were are not saved, and a change made meanwhile from another language is not overwritten.
     *
     * @var array<string, string>
     */
    #[Locked]
    public array $rowsSeen = [];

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
     * Whether the saved record is public, once asked in a request (recordIsPublic()).
     */
    private ?bool $recordPublic = null;

    public function mount(string $resource, ?int $record = null): void
    {
        $this->resourceKey = $resource;
        $this->recordId = $record;

        $saved = $this->record;

        abort_unless($this->resource->allows($saved === null ? 'create' : 'view', $this->user(), $saved), 403);

        $return = request()->query('return');

        if (is_string($return) && ReturnAddress::parse($return, app(CurrentPanel::class)->get(), $this->resource) !== null) {
            $this->returnTo = $return;
        }

        if ($this->resource->isTranslatable()) {
            $this->locale = $saved !== null ? (string) $saved->getAttribute('locale') : app(ContentLocales::class)->defaultCode();
            $this->loadedLocale = $saved !== null ? $this->locale : '';

            if ($saved === null && $this->translates() && ! $this->mountTranslation()) {
                return;
            }

            // a new record tied to a translatable parent is made in the parent's language, whatever the address says
            $this->locale = $this->tiedLocale() ?? $this->locale;
        }

        $this->fillForm($saved);
        $this->fillPublication($saved);
        $this->fillAddress($saved);
        $this->decideRelatedModes();
        $this->mountExtensions($saved);
        $this->mountRelationManagers();
    }

    protected function relationOwnerResource(): Resource
    {
        return $this->resource;
    }

    /**
     * The saved record, out of the trash (a record in the trash shows no managers).
     */
    protected function relationOwnerRecord(): ?Model
    {
        return $this->trashed() ? null : $this->record;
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
        // a page the resource does without (`getPages()`)
        abort_if(($resource->getPages()[$this->recordId === null ? 'create' : 'edit'] ?? null) === false, 404);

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
     * The language a new record tied to a parent from its relation manager is made in: the parent's, when both follow
     * one (`ReturnAddress::locale()`); null otherwise, on an edit page, or for a new translation (`?from=`), whose
     * language is the one it was opened for. The language card shows it fixed.
     */
    public function tiedLocale(): ?string
    {
        return $this->recordId === null && $this->fromId === null ? $this->returnAddress()?->locale($this->resource) : null;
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

        // the parent's language holds for a record tied to it: another is ignored
        if (($tied = $this->tiedLocale()) !== null) {
            $this->locale = $tied;

            return;
        }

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
            Notification::refused($exception)->send();

            return;
        }

        $this->unlinkId = null;
        unset($this->record, $this->translationSlots);

        Notification::make()->title(__('hata::resources.translations.unlinked', ['title' => $this->resource->getRecordTitle($target)]))->success()->send();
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
        return $this->formFieldReadOnly($field) || (self::isOfTheGroup($field) && $this->sharedFieldsLocked);
    }

    /**
     * Whether the `shared()` fields are disabled in a form that is otherwise editable: a new translation by a user who
     * may not edit its source, whose save takes the group's shared values and leaves the others alone (`SaveRecord`).
     */
    #[Computed]
    public function sharedFieldsLocked(): bool
    {
        return $this->source !== null
            && collect($this->form->fields())->contains(self::isOfTheGroup(...))
            && ! $this->resource->allows('edit', $this->user(), $this->source);
    }

    /**
     * Whether the field holds what every translation shares: a `shared()` value, or rows `sharedByTranslations()`.
     */
    private static function isOfTheGroup(Field $field): bool
    {
        return $field->isShared || ($field instanceof HasManyRepeater && $field->isSharedByTranslations);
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
     * The record's form saves only through its Save (`formSaveAction()`): a 403 when the form has none (`'save' =>
     * false`, a read-only form), or it is hidden, refused or disabled; "Save and go" only a plain one.
     */
    public function guardFormSave(bool $andGo = false): void
    {
        $save = $this->formSaveAction();

        abort_if($andGo && ($save->hasModal() || $save->hasHooks()), 403);
    }

    /**
     * Saves the form, once its Save allows it (`guardFormSave()`). A new record then opens on its edit page; a saved
     * one stays on the page with its stored values.
     */
    public function save(): void
    {
        $this->guardFormSave();
        $saved = $this->store();

        if ($saved === null) {
            return;
        }

        if ($this->recordId === null) {
            $this->finished = true;

            Notification::make()->title(__('hata::resources.form.created', ['title' => $this->resource->getRecordTitle($saved)]))->success()->send();

            // opened from a relation manager: back to the parent, its tab open; else the record, its form's tab open
            $formTab = $this->resource->hasCombinedRelationManagerTabsWithContent() && $this->formTabIsLast() ? ['relation' => ''] : [];
            $this->redirect($this->returnAddress()?->url() ?? $this->resource->getUrl('edit', ['record' => $saved->getKey(), ...$formTab]), navigate: true);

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

        Notification::make()->title(__('hata::forms.saved'))->success()->send();

        $this->dispatch('record-saved', title: $this->resource->getRecordTitle($saved).' - '.config('app.name'), state: $this->publicationState($saved));
    }

    /**
     * Saves the form and, once it is stored, shows the toast on this page and tells the browser to go on to the page
     * the user was leaving for (`form-leave`): a page of this site, else the resource's list. The browser navigates
     * itself, as `InteractsWithForm::saveAndGo()` explains.
     */
    public function saveAndGo(string $url): void
    {
        $this->guardFormSave(andGo: true);

        if ($this->store() === null) {
            return;
        }

        $this->finished = true;

        Notification::make()->title(__('hata::forms.saved'))->success()->send();

        $this->dispatch('form-leave', url: $this->localUrl($url) ?? $this->resource->getUrl());
    }

    /**
     * A relationship `Repeater`'s built-ins (`HasManyRepeater`, rows at `children.<relation>`): `add`, `delete`
     * (`['item' => <index>]`) and `reorder` (`['item' => …, 'position' => …]`), none on a read-only form; another
     * field's are the form's (a list's row actions).
     *
     * @return array<string, Action>
     */
    protected function fieldBuiltIns(Field $field, ?RowsPath $list, bool $readOnly): array
    {
        if (! $field instanceof HasManyRepeater) {
            return $this->formFieldBuiltIns($field, $list, $readOnly);
        }

        if ($readOnly || $this->readOnly()) {
            return [];
        }

        $relation = $field->relation;

        return [
            'add' => Action::make('add')->label('hata::content.form.rows.add')->icon('plus')
                ->action(fn () => $this->addChildRow($field)),
            'delete' => Action::make('delete')->label('hata::content.form.rows.remove')->icon('trash')->color('danger')->requiresConfirmation(false)
                ->action(fn (array $arguments) => $this->removeChildRow($relation, $this->childRowIndex($relation, $arguments))),
            'reorder' => Action::make('reorder')->label('hata::content.form.rows.reorder')->icon('arrows-up-down')
                ->visible($field->isReorderable)
                ->action(fn (array $arguments) => $this->moveChildRow($relation, $this->childRowIndex($relation, $arguments), is_int($arguments['position'] ?? null) ? $arguments['position'] : -1)),
        ];
    }

    /**
     * Adds an empty row under the rows, up to the field's `maxItems()`.
     */
    private function addChildRow(HasManyRepeater $hasMany): void
    {
        $rows = $this->childRows($hasMany->relation);

        if (count($rows) >= $hasMany->maxRows) {
            return;
        }

        $this->children[$hasMany->relation] = [...$rows, $hasMany->formRow(null, fn (mixed $value): mixed => $value)];
    }

    private function removeChildRow(string $relation, int $index): void
    {
        $rows = $this->childRows($relation);
        unset($rows[$index]);

        $this->children[$relation] = array_values($rows);
    }

    /**
     * Moves the row to the place `$to` (a drag, or one step up or down), the rows between shifting; nothing for a
     * place outside the rows.
     */
    private function moveChildRow(string $relation, int $from, int $to): void
    {
        $rows = $this->childRows($relation);

        if (! array_key_exists($to, $rows) || $from === $to) {
            return;
        }

        $moved = array_splice($rows, $from, 1);
        array_splice($rows, $to, 0, $moved);

        $this->children[$relation] = $rows;
    }

    /**
     * The row the arguments name (`item`: its index; a new row has no id); a 404 for one the rows do not hold.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function childRowIndex(string $relation, array $arguments): int
    {
        $index = $arguments['item'] ?? null;

        abort_unless(is_int($index) && array_key_exists($index, $this->childRows($relation)), 404);

        return $index;
    }

    protected function choosingResource(): Resource
    {
        return $this->resource;
    }

    protected function choosingStored(): ?Model
    {
        return $this->record;
    }

    protected function choosingReadOnly(): bool
    {
        return $this->readOnly();
    }

    protected function choosingLanguage(): Language
    {
        return $this->language();
    }

    protected function choosingUser(): HataUser
    {
        return $this->user();
    }

    /**
     * What a relationship's choices are read for: the saved record, or on the create page a new model in the chosen
     * language (a translatable resource), whose choices follow that language.
     */
    protected function choosingRecord(): ?Model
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
     * Reads the named fields of the form again from the saved record (Filament's), after an action changed it: a header
     * action's `->after(fn ($livewire) => $livewire->refreshFormData(['status']))`. The other fields keep what the
     * editor typed and has not saved, and the form's own state stays (the folded items, the stored blocks of an unknown
     * kind, the values disabled options keep): the saved state is read (`Form::stateFor()`), never filled. A named list
     * keeps its items' keys (its folds), and its stored blocks of an unknown kind are kept as read. Dot paths name
     * nested state; nothing on the create page. One read of the record.
     *
     * @param  list<string>  $attributes
     */
    public function refreshFormData(array $attributes): void
    {
        unset($this->record);
        $record = $this->record;

        if ($record === null) {
            return;
        }

        $saved = $this->form->withRowKeysOf(
            $this->form->stateFor($record, fn (array $data): array => $this->resource->mutateFormDataBeforeFill($data, $record)),
            $this->data,
        );
        $named = [];

        foreach ($attributes as $attribute) {
            $value = data_get($saved, $attribute);
            data_set($this->data, $attribute, $value);
            data_set($named, $attribute, $value);

            if (array_key_exists($attribute, $this->formStored)) {
                $this->formStored[$attribute] = $value;
            }
        }

        $this->keptRows = [...$this->keptRows, ...$this->form->keptRowsOf($named)];
    }

    /**
     * Fills the form and its rows, on mount and after a save: the resource's `beforeFill()`, then the form state of
     * the saved record (through `mutateFormDataBeforeFill()`), else a new record's defaults with the translation's
     * copied values, then `afterFill()`, whose state the form takes. The folded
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

        $this->rowsSeen = [];

        foreach ($this->form->inlineChildren() as $field) {
            if ($field->isSharedByTranslations) {
                $this->rowsSeen[$field->relation] = SharedRows::fingerprint($this->childRows($field->relation));
            }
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
     * The rows the page holds for the relation, those that are arrays, in order (the browser may have sent anything).
     *
     * @return list<array<string, mixed>>
     */
    private function childRows(string $relation): array
    {
        $rows = data_get($this->children, $relation);

        return is_array($rows) ? array_values(array_filter($rows, is_array(...))) : [];
    }

    /**
     * The rows to save: a relation shared by the translations is left out while its rows are those the form read, so a
     * page opened earlier never puts old prices back.
     *
     * @return array<string, mixed>
     */
    private function changedChildren(): array
    {
        return array_filter($this->children, fn (string $relation): bool => ! isset($this->rowsSeen[$relation])
            || SharedRows::fingerprint($this->childRows($relation)) !== $this->rowsSeen[$relation], ARRAY_FILTER_USE_KEY);
    }

    protected function formContext(): FormContext
    {
        $resource = $this->resource;

        return new FormContext($resource->target(), $resource->contentType(), $this->user(), $this->recordId === null, $resource, $resource->isTranslatable() && $this->locale !== '' ? $this->locale : null, $this->record, $this->source, array_keys($this->tie()));
    }

    /**
     * The parent page this page goes back to (`returnTo`, read again: the parent may be gone or no longer the user's);
     * null without one.
     */
    public function returnAddress(): ?ReturnAddress
    {
        if ($this->returnTo === '') {
            return null;
        }

        if (! $this->returnRead) {
            $this->returnRead = true;
            $this->returnAddress = ReturnAddress::parse($this->returnTo, app(CurrentPanel::class)->get(), $this->resource);
        }

        return $this->returnAddress;
    }

    /**
     * What ties a new record to the parent it is added to from a relation manager (its foreign key, or morph type and
     * id): set by `SaveRecord` after the resource's hooks, its fields left out of the form; none on an edit page or
     * without a return. 404 on a create page whose parent is no longer there, 403 when the user may not add a record to
     * it through the manager (`ReturnAddress::allowsCreating()`).
     *
     * @return array<string, mixed>
     */
    public function tie(): array
    {
        if ($this->recordId !== null || $this->returnTo === '') {
            return [];
        }

        if ($this->tied === null) {
            $address = $this->returnAddress() ?? abort(404);
            abort_unless($address->allowsCreating($this->user()), 403);
            $this->tied = $address->fixed();
        }

        return $this->tied;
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

        // a new record tied to a translatable parent is saved in the parent's language
        $this->locale = $this->tiedLocale() ?? $this->locale;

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
            return app(SaveRecord::class)->handle($user, $this->resource, $record, $this->data, fn (Model $saved) => $this->saveCardsHoldingMenuDepth($saved), $this->changedChildren(), $this->newTranslation($record), $this->resource->publishesInForm() ? $this->publication : null, $this->addressForSave($record), $this->tie(), $this->rowsSeen);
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
                Notification::refused($exception)->send();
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
     * The header's "View on site" (the header action `viewOnSite`), or null for none: a new record, one in the trash,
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
        return Validator::make(['data' => $this->data, 'children' => $this->children], $this->form->rules($record ?? $this->choosingRecord(), $this->formContext()), [], $this->form->attributeLabels($this->data))->errors()->toArray();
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

        $this->formErrorRound++;
        $this->dispatch('record-form-invalid');
    }

    /**
     * The title row's actions: on the edit page Hata's `viewOnSite`, `replicate` (off until the map turns it on),
     * `delete`, and for a record in the trash `restore` and `forceDelete` (the same ready actions as the list's rows,
     * each where it allows the record), then the
     * resource's `getHeaderActions('edit')` map (`'create'` on the create page), then a module's
     * `Hata::headerActions('resources.<key>', page: …)`.
     *
     * @param  array<string, mixed>  $context
     * @return list<Action|ActionGroup>
     */
    protected function placementActions(string $placement, array $context): array
    {
        $resource = $this->resource;

        if ($placement === 'form') {
            // a read-only form (a viewer's, a trashed record's) has no bar, and nothing of it runs
            if ($this->readOnly()) {
                return [];
            }

            $base = [
                'save' => SaveAction::make(),
                'cancel' => CancelAction::make()->url(fn (): string => $this->returnAddress()?->url() ?? $resource->getUrl()),
            ];

            return ActionList::compile($base, $resource->getFormActions(), 'form', [$resource->target()], "the resource [{$resource->key()}]", $resource->translationKey('actions'), known: ResourceListActions::NAMES['form'])->all();
        }

        if ($placement !== 'header') {
            return [];
        }

        $page = $this->recordId === null ? 'create' : 'edit';

        return ActionList::compile($page === 'edit' ? $this->editHeaderActions() : [], $resource->getHeaderActions($page), 'header', [$resource->target()], "the resource [{$resource->key()}]", $resource->translationKey('actions'), page: $page, optional: ResourceListActions::OPTIONAL, known: ResourceListActions::HEADER_NAMES[$page])->all();
    }

    /**
     * @return array<string, Action>
     */
    private function editHeaderActions(): array
    {
        $resource = $this->resource;
        $actions = [];

        // "View on site" for a public record, "Preview" for one only an editor may open, by the form's rule
        // (`viewOnSite()`, ViewOnSite::forForm()); the language-off note beside it is the form's
        // View on site, Replicate, Delete and Delete for good stand in the header's "⋮" on every width (`inMenu()`; a resource's
        // `getHeaderActions('edit')` brings one back as a button: `'delete' => fn ($action) => $action->inMenu(false)`)
        $actions['viewOnSite'] = ViewOnSiteAction::make()->resource($resource)
            ->button()
            ->inMenu()
            ->iconPosition('after')
            ->label(fn (): string => $this->viewOnSite?->public ? 'hata::content.form.view' : 'hata::content.form.preview')
            ->url(fn (): ?string => $this->viewOnSite?->url, shouldOpenInNewTab: true)
            ->visible(fn (): bool => $this->viewOnSite?->url !== null)
            ->disabled(false)
            ->tooltip(null)
            ->guard(null)
            ->extraAttributes(['data-test' => 'view-record']);

        // off until the resource's map turns it on (`ResourceListActions::OPTIONAL`)
        $actions['replicate'] = ReplicateAction::make()->resource($resource)->button()->inMenu();

        $actions['delete'] = DeleteAction::make()->resource($resource)
            ->button()
            ->inMenu()
            ->extraAttributes(['data-test' => 'delete-record'])
            ->successRedirectUrl(fn (): string => $this->leaving($this->returnAddress()?->url() ?? $resource->getUrl()));

        if ($resource->trashes()) {
            // as the list's rows: Delete for good, then Restore
            $actions['forceDelete'] = ForceDeleteAction::make()->resource($resource)
                ->button()
                ->inMenu()
                ->extraAttributes(['data-test' => 'force-delete-record'])
                ->successRedirectUrl(fn (): string => $this->leaving($resource->getUrl('index', ['tab' => 'trash'])));

            $actions['restore'] = RestoreAction::make()->resource($resource)
                ->button()
                ->color('primary')
                ->extraAttributes(['data-test' => 'restore-record'])
                ->successRedirectUrl(fn (): string => $resource->getUrl('edit', ['record' => $this->recordId]));
        }

        return $actions;
    }

    /**
     * The address a header action goes to after it removed the record: the leave-page warning is off from here.
     */
    private function leaving(string $url): string
    {
        $this->finished = true;

        return $url;
    }

    /**
     * The page's own header and form actions as drawn, once per request (the view asks the header's twice: for the
     * title row and for the trash callout's hint); read again after an action ran.
     *
     * @var array<string, list<Action|ActionGroup>>
     */
    private array $shownActions = [];

    /**
     * @param  array<string, mixed>  $context
     * @return list<Action|ActionGroup>
     */
    public function visibleActionsIn(string $placement, array $context = [], ?Model $record = null): array
    {
        if ($record !== null || $context !== ['placement' => $placement]) {
            return $this->allVisibleActionsIn($placement, $context, $record);
        }

        return $this->shownActions[$placement] ??= $this->allVisibleActionsIn($placement, $context);
    }

    /**
     * Each action call checks again what opening the page checked: a user who lost `view` (or `create`) since runs
     * nothing.
     */
    protected function authorizeActions(): void
    {
        $saved = $this->record;

        abort_unless($this->resource->allows($saved === null ? 'create' : 'view', $this->user(), $saved), 403);
    }

    /**
     * A header or form action acts on the page's record (one in the trash too); none on the create page.
     *
     * @param  array<string, mixed>  $context
     */
    protected function actionRecord(array $context): ?Model
    {
        abort_if(array_key_exists('record', $context), 404);

        return in_array($context['placement'] ?? null, ['header', 'form'], true) ? $this->record : null;
    }

    /**
     * A header action is told the resource's list, in the Trash tab for a record there.
     *
     * @param  array<string, mixed>  $context
     */
    protected function actionListContext(array $context): ?ListContext
    {
        return $this->listContext(trash: $this->trashed());
    }

    /**
     * After a header action ran and stayed (a refusal): the record is read again.
     *
     * @param  array<string, mixed>  $context
     */
    protected function afterActionCalled(Action $action, array $context): void
    {
        unset($this->record);
        $this->shownActions = [];
    }

    /**
     * @return list<string>
     */
    protected function actionPlacements(): array
    {
        return ['header', 'form', 'field'];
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
