{{--
    The form of a resource's record, shared by the create and edit pages (Hata\Livewire\Admin\ResourceFormPage).

    The resource's fields in their cards (a Section is a card with its heading, the fields between sections share
    one), in the main column or, sent there with aside(), in the side one; the cards a site or module registers
    (Hata::formCards()) after them in their area, the `top` ones above the main column's first card. The fields' cards, the sticky bar
    and the leave dialog are the shared form partials (partials/admin/forms/fields, save-bar, leave-modal); a field's
    view gets $field, $model (`data.<name>`), $readOnly, $images, $locale, $fieldLabel, $record and $context (the
    FormContext, which a Placeholder's view gets too).

    On a publishing resource (a Publishable model): the Publication card first in the side column
    (partials/admin/resources/publication-card), the record's state beside the chips, and Save labelled by what it
    will do (Publish, Schedule, Save draft; `saveLabel()` of `adminForm`).

    A record in the trash (a resource with a trash): read-only, with the "In the trash" badge, a callout of the day it
    is deleted for good, and Restore and Delete for good in the header (the Trash tab's row actions `restore` and
    `force-delete`, each where it allows the record; Delete for good asks first).

    "View on site" in the header (`<x-hata::admin.view-on-site>`, ResourceFormPage::viewOnSite()) when the resource's
    `getPublicUrl()` gives the saved record an address, by content's rule: "View on site" for a public record in a
    switched-on language, else "Preview" for a user who may edit, with the language-off note.

    On a resource whose records have an address (a content type with pages, a resource with `publicAddress()`): the
    address (partials/admin/resources/address-field, its slug in `address.slug`) where `Resource::addressPlacement()`
    puts it: by default a full-width field in the main column right under the title field (`recordTitleAttribute()`,
    drawn by forms/fields after it), or, when the form shows no title in the main column, in a card of its own at the
    top of the main column; with `aside` the Address card in the side column after the Publication and language
    cards (partials/admin/resources/address-card).

    On a translatable resource of a multilingual site: the translation chips under the title, the callout of a new
    translation, the language card first in the side column (partials/admin/resources/language-card), and on the edit
    page the translation picker (`hata::resource-translation-picker`) and the unlink dialog.

    On the edit page of a resource with relation managers (Hata\Livewire\Admin\Concerns\ShowsRelationManagers): their
    tabs (or one's heading) below the form, the full width of both columns, and the open manager's component, mounted
    lazily (partials/admin/relations/tabs). With the form combined into the tabs (hasCombinedRelationManagerTabsWithContent())
    the tab bar stands under the header, the form its first tab: hidden in the browser on another tab, never unmounted,
    so its unsaved values and the leave-page warning stay, and the header's Save and the sticky bar go with it. A page
    without managers draws none of it.

    The header stands before the `<form>` (its Save submits it with form="record-form"). The page's header widgets
    (the edit page's `getRecordHeaderWidgets()`, `<target>.record`, each given the record; the create page's
    `getCreateHeaderWidgets()`, `<target>.create`) are drawn by the shared header, so outside the form, as Filament's:
    a widget's own input or form never submits the record; its footer widgets by the central area, after the form.

    What the browser does without a request (the leave-page warning, Ctrl/Cmd+S, scrolling to the first error) is the
    Alpine component `adminForm` (resources/js/record-form.js), shared with a Hata page's form.
--}}
@php
    $resource = $this->resource;
    $resourceForm = $this->form;
    $record = $this->record;
    $readOnly = $this->readOnly();
    $mainGroups = $this->formGroups('main');
    $sideGroups = $this->formGroups('side');
    $formCards = $this->formCards;
    $formContext = $this->formCardContext;
    $relationTabs = $this->relationTabs;
    $combined = $this->combinesRelationTabs();
    $openRelation = $relationTabs !== [] ? $this->openRelation() : '';
    $formOpen = ! $combined || $openRelation === '';
    $canDelete = $this->canDelete;
    $translates = $this->translates();
    $source = $this->source;
    $images = $this->editorImages;
    $locale = $this->formLocale();
    $richText = $this->richTextNames();
    $publishes = $resource->publishesInForm();
    $showsBadge = $resource->showsFormBadge();
    $trashed = $this->trashed();
    $recordState = $record !== null && $publishes && ! $trashed ? $record->state() : null;
    $canRestore = $trashed && $this->canInTrash('restore');
    $canForceDelete = $trashed && $this->canInTrash('force-delete');
    $addressCard = $this->addressCard;
    $addressAside = $addressCard !== null && $resource->addressPlacement() === 'aside';
    $addressTitle = $addressCard !== null && ! $addressAside ? $resource->recordTitleAttribute() : null;
    // under the title when the main column draws it, else in a card of its own at the top of the main column
    $addressTitle = $addressTitle !== null && collect($mainGroups)->contains(fn (array $group): bool => collect($group['fields'])->contains(fn ($groupField): bool => $groupField->name === $addressTitle && ! $resourceForm->isFieldHidden($groupField, $record, $this->formCardContext))) ? $addressTitle : null;
    $addressOwnCard = $addressCard !== null && ! $addressAside && $addressTitle === null;
    $viewOnSite = $this->viewOnSite;
    // opened from a relation manager (`?return=`): back to the parent, and a new record tied to it
    $returnAddress = $this->returnAddress();
    $tied = $returnAddress !== null && $record === null;
    $hasSide = $sideGroups !== [] || $canDelete || $translates || $publishes || $addressAside || collect($formCards)->contains(fn ($formCard) => in_array($formCard->area, ['side-top', 'side'], true));
    $card = 'rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-700 dark:bg-zinc-900/40';
    $config = [
        'readonly' => $readOnly,
        'address' => $addressCard !== null ? [...Illuminate\Support\Arr::only($addressCard, ['root', 'parents', 'known', 'host']), 'isNew' => $record === null] : null,
        'leaveModal' => 'leave-record-form',
        'editorModels' => $resourceForm->editorNames(),
        'publishing' => $publishes ? [
            'savedState' => $this->publicationState($record),
            'nowLocal' => now()->tz((string) config('hata.panel.timezone'))->format('Y-m-d\TH:i'),
            'saveLabels' => [
                'save' => __('hata::forms.save'),
                'publish' => __('hata::resources.form.save_publish'),
                'schedule' => __('hata::resources.form.save_schedule'),
                'draft' => __('hata::resources.form.save_draft'),
            ],
        ] : null,
    ];
@endphp

@php
    $formWidth = $resource->contentWidth($hasSide ? '7xl' : '3xl');
    // a resource in a cluster: the tab bar above the form lines up with it
    app(\Hata\Pages\ClusterNavigation::class)->useWidth($formWidth);
@endphp
<x-hata::admin.content
    :width="$formWidth"
    x-data="adminForm({{ Illuminate\Support\Js::from($config) }})"
    x-on:keydown.window="onKeydown($event)"
    x-on:rich-text:changed="editorChanged = true"
    x-on:record-form-invalid.window="scrollToError()"
    x-on:record-saved.window="onSaved($event.detail)"
    x-on:form-leave.window="onLeave($event.detail)"
    x-on:address-parent.window="onAddressParent($event.detail)"
    x-on:livewire:navigate.document="onNavigate($event)"
    x-on:beforeunload.window="onUnload($event)"
    data-readonly="{{ $readOnly ? 'true' : 'false' }}"
    data-test="record-form"
>
    {{-- the header and the page's header widgets (drawn by the header) stand before the form, so a widget's input or form never submits the record (Save is the form's through form="record-form") --}}
    <div class="mb-6 space-y-6">
        <x-hata::admin.page-header
            :heading="$record !== null ? $resource->getRecordTitle($record) : $resource->newRecordHeading()"
            :back-url="$returnAddress?->url() ?? ($resource->formBackLabel() !== null ? $resource->getUrl() : null)"
            :back-label="$returnAddress?->title() ?? $resource->formBackLabel()"
        >
            @if ($showsBadge || $trashed || ($translates && $this->translationSlots !== []) || ($recordState !== null && $recordState !== Hata\Enums\EntryState::Published))
                <x-slot:below>
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                        @if ($showsBadge)
                            {{-- the resource's name (a block's type: every block type shares the Blocks list) --}}
                            <flux:badge size="sm" color="indigo" :icon="$resource->navigationIcon()" data-test="block-type-badge">{{ $resource->modelLabel() }}</flux:badge>
                        @endif
                        @if ($trashed)
                            <flux:badge size="sm" color="red" icon="trash" data-test="record-state-trashed">{{ __('hata::resources.trash.badge') }}</flux:badge>
                        @elseif ($recordState === Hata\Enums\EntryState::Draft)
                            <flux:badge size="sm" color="zinc" data-test="record-state-draft">{{ __('hata::content.list.state.draft') }}</flux:badge>
                        @elseif ($recordState === Hata\Enums\EntryState::Scheduled)
                            <flux:badge size="sm" color="sky" data-test="record-state-scheduled">{{ __('hata::content.list.state.scheduled') }}</flux:badge>
                        @endif
                        @if ($translates && $this->translationSlots !== [])
                            <div data-test="header-translations">
                                @include('hata::partials.admin.translations.chips', ['slots' => $this->headerTranslationSlots()])
                            </div>
                        @endif
                    </div>
                </x-slot:below>
            @endif
            @if ($viewOnSite !== null || $canRestore || $canForceDelete || ! $readOnly)
                <x-slot:actions>
                    @if ($viewOnSite !== null)
                        <x-hata::admin.view-on-site :url="$viewOnSite->url" :public="$viewOnSite->public" :language-on="$viewOnSite->languageOn" test="view-record" />
                    @endif
                    @if ($canForceDelete)
                        <flux:button variant="danger" icon="trash" wire:click="confirmForceDelete" data-test="force-delete-record">{{ __('hata::resources.actions.force_delete') }}</flux:button>
                    @endif
                    @if ($canRestore)
                        <flux:button variant="primary" icon="arrow-uturn-left" wire:click="restore" data-test="restore-record">{{ __('hata::resources.actions.restore') }}</flux:button>
                    @endif
                    @unless ($readOnly)
                        <flux:button type="submit" form="record-form" variant="primary" wire:loading.attr="disabled" wire:target="save" data-test="save-record" :x-show="$combined ? '$wire.relation === \'\'' : null" :style="$formOpen ? null : 'display: none'">
                            @if ($publishes)
                                <span x-text="saveLabel()">{{ __('hata::forms.save') }}</span>
                            @else
                                {{ __('hata::forms.save') }}
                            @endif
                        </flux:button>
                    @endunless
                </x-slot:actions>
            @endif
        </x-hata::admin.page-header>
        @if ($tied)
            {{-- the parent a new record is added to from its relation manager: fixed, its field left out of the form --}}
            <flux:callout icon="link" color="zinc" data-test="return-tie">
                <flux:callout.text>{{ __('hata::resources.relations.adding_to', ['title' => $returnAddress->title()]) }}</flux:callout.text>
            </flux:callout>
        @endif
    </div>

    @if ($combined)
        <div class="mb-6">
            @include('hata::partials.admin.relations.tabs', ['tabs' => $relationTabs, 'openTab' => $this->openRelationTab(), 'open' => $openRelation, 'combined' => true, 'formLabel' => $resource->getContentTabLabel()])
        </div>
    @endif

    <form id="record-form" wire:submit="save" x-ref="form" class="space-y-6" novalidate @if ($combined) x-show="$wire.relation === ''" @unless ($formOpen) style="display: none" @endunless data-test="relation-form-panel" @endif>
        @if ($translates && $source !== null)
            {{-- A new translation of a record (an empty form, or a copy of it): nothing is stored until Save. --}}
            <flux:callout icon="language" data-test="translation-callout">
                <flux:callout.heading>{{ __($copy ? 'hata::resources.form.translation.title_copy' : 'hata::resources.form.translation.title_empty', ['title' => $resource->getRecordTitle($source), 'language' => mb_strtoupper((string) $source->getAttribute('locale'))]) }}</flux:callout.heading>
                <flux:callout.text>{{ __('hata::resources.form.translation.text') }}</flux:callout.text>
                @if ($this->sharedFieldsLocked)
                    {{-- The shared fields are disabled: saving takes the group's values (no right to edit the source). --}}
                    <flux:callout.text data-test="shared-locked">{{ __('hata::resources.form.translation.shared_locked') }}</flux:callout.text>
                @endif
            </flux:callout>
        @endif

        @if ($trashed)
            <flux:callout variant="warning" icon="trash" data-test="trashed-callout">
                <flux:callout.heading>{{ __('hata::resources.trash.title') }}</flux:callout.heading>
                <flux:callout.text>
                    {{ __('hata::resources.trash.removal_text', ['date' => Illuminate\Support\Facades\Date::instance($record->getAttribute($record->getDeletedAtColumn()))->addDays((int) config('hata.content.trash_days'))->tz(config('hata.panel.timezone'))->isoFormat('LL')]) }}
                    {{ $canRestore ? __('hata::resources.trash.restore_hint') : __('hata::resources.trash.no_restore') }}
                </flux:callout.text>
            </flux:callout>
        @elseif ($readOnly)
            <flux:callout icon="eye" data-test="read-only-callout">
                <flux:callout.text>{{ __('hata::resources.form.read_only') }}</flux:callout.text>
            </flux:callout>
        @endif

        <div @class(['grid items-start gap-6', 'lg:grid-cols-[minmax(0,1fr)_20rem]' => $hasSide])>
            @foreach (['main' => $mainGroups, 'side' => $sideGroups] as $column => $groups)
                @continue($column === 'side' && ! $hasSide)
                <div class="min-w-0 space-y-6" data-test="form-{{ $column }}">
                    @if ($column === 'side' && $publishes)
                        @include('hata::partials.admin.resources.publication-card', ['card' => $card, 'readOnly' => $readOnly])
                    @endif

                    @if ($column === 'side' && $formCards !== [])
                        {{-- the `side-top` cards: right after the Publication card (a block's Placement) --}}
                        @include('hata::partials.admin.forms.cards', ['cards' => $formCards, 'area' => 'side-top', 'frame' => $card, 'values' => $this->extensions, 'livewire' => true, 'readOnly' => $readOnly, 'record' => $record, 'context' => $formContext])
                    @endif

                    @if ($column === 'side' && $translates)
                        @include('hata::partials.admin.resources.language-card', ['card' => $card, 'record' => $record, 'source' => $source, 'readOnly' => $readOnly])
                    @endif

                    @if ($column === 'side' && $addressAside)
                        @include('hata::partials.admin.resources.address-card', ['card' => $card, 'readOnly' => $readOnly, 'address' => $addressCard])
                    @endif

                    @if ($column === 'main' && $formCards !== [])
                        @include('hata::partials.admin.forms.cards', ['cards' => $formCards, 'area' => 'top', 'frame' => $card, 'values' => $this->extensions, 'livewire' => true, 'readOnly' => $readOnly, 'record' => $record, 'context' => $formContext])
                    @endif

                    @if ($column === 'main' && $addressOwnCard)
                        <div class="{{ $card }} p-5">
                            @include('hata::partials.admin.resources.address-field', ['readOnly' => $readOnly, 'address' => $addressCard])
                        </div>
                    @endif

                    @include('hata::partials.admin.forms.fields', ['form' => $resourceForm, 'column' => $column, 'groups' => $groups, 'images' => $images, 'locale' => $locale, 'record' => $record, 'context' => $formContext, 'card' => $card, 'afterField' => $column === 'main' && $addressTitle !== null ? ['name' => $addressTitle, 'view' => 'hata::partials.admin.resources.address-field', 'data' => ['readOnly' => $readOnly, 'address' => $addressCard]] : null])

                    @if ($formCards !== [])
                        @include('hata::partials.admin.forms.cards', ['cards' => $formCards, 'area' => $column, 'frame' => $card, 'values' => $this->extensions, 'livewire' => true, 'readOnly' => $readOnly, 'record' => $record, 'context' => $formContext])
                    @endif

                    @if ($column === 'side' && $canDelete)
                        <button type="button" wire:click="confirmDelete" class="flex w-full items-center justify-center gap-2 rounded-lg border border-red-200 px-4 py-2 text-sm font-medium text-red-600 transition-colors hover:bg-red-50 focus-visible:outline-2 focus-visible:outline-red-500 dark:border-red-500/30 dark:text-red-400 dark:hover:bg-red-500/10" data-test="delete-record">
                            <flux:icon.trash variant="micro" />
                            {{ __('hata::resources.actions.delete') }}
                        </button>
                    @endif
                </div>
            @endforeach
        </div>

        @unless ($readOnly)
            @include('hata::partials.admin.forms.save-bar')
        @endunless
    </form>

    @if ($relationTabs !== [] && (! $combined || $openRelation !== ''))
        <section @class(['space-y-4', 'mt-10' => ! $combined]) data-test="relation-managers">
            @unless ($combined)
                @include('hata::partials.admin.relations.tabs', ['tabs' => $relationTabs, 'openTab' => $this->openRelationTab(), 'open' => $openRelation, 'combined' => false, 'formLabel' => ''])
            @endunless

            @if ($openRelation !== '')
                <div wire:key="relation-manager-{{ $openRelation }}">
                    @livewire($this->relationManagerClass($openRelation), ['ownerResource' => $resource->key(), 'ownerKey' => $record->getKey(), 'lazy' => 'on-load'], key('relation-manager-'.$openRelation))
                </div>
            @endif
        </section>
    @endif

    @if ($canDelete)
        {{-- why the record may not be deleted (`Resource::deletionDenial()`), asked only while the dialog is open --}}
        @php($deleteDenial = $this->showDeleteModal ? app(\Hata\Actions\Resources\DeleteRecord::class)->denial(auth()->user(), $resource, $record) : null)
        <x-hata::confirm-modal
            wire:model.self="showDeleteModal"
            :heading="$resource->trashes() ? __('hata::resources.trash.move_heading') : __('hata::resources.actions.delete_heading')"
            :confirm-label="$resource->trashes() ? __('hata::resources.trash.move') : __('hata::resources.actions.delete')"
            confirm-action="delete"
            :confirmable="$deleteDenial === null"
            data-test="delete-record-modal"
        >
            @if ($deleteDenial !== null)
                <span data-test="delete-denial">{{ $deleteDenial }}</span>
            @else
                {{ $resource->trashes() ? trans_choice('hata::resources.trash.move_confirm', (int) config('hata.content.trash_days'), ['title' => $resource->getRecordTitle($record)]) : __('hata::resources.actions.delete_confirm', ['title' => $resource->getRecordTitle($record)]) }}
                @if ($this->showDeleteModal && $resource->trashes() && ($below = $this->recordsBelow()) > 0)
                    <span data-test="delete-descendants">{{ trans_choice('hata::resources.trash.with_descendants', $below) }}</span>
                @endif
            @endif
        </x-hata::confirm-modal>
    @endif

    @if ($canForceDelete)
        <x-hata::confirm-modal
            wire:model.self="showForceDeleteModal"
            :heading="__('hata::resources.trash.delete_heading')"
            :confirm-label="__('hata::resources.actions.force_delete')"
            confirm-action="forceDelete"
            data-test="force-delete-record-modal"
        >
            {{ __('hata::resources.trash.delete_record_confirm', ['title' => $resource->getRecordTitle($record)]) }}
            @if ($this->showForceDeleteModal && ($below = $this->recordsBelow()) > 0)
                <span data-test="delete-descendants">{{ trans_choice('hata::resources.trash.with_descendants', $below) }}</span>
            @endif
        </x-hata::confirm-modal>
    @endif

    @if ($translates && $record !== null && ! $readOnly)
        @php($unlinkTarget = $unlinkId !== null ? $this->unlinkTarget($unlinkId) : null)

        <livewire:hata::resource-translation-picker :resource-key="$resource->key()" :record-id="(int) $record->getKey()" key="resource-translation-picker" />

        <x-hata::confirm-modal
            wire:model.self="showUnlinkModal"
            :heading="__('hata::resources.translations.unlink_title')"
            :confirm-label="__('hata::resources.translations.unlink')"
            confirm-action="unlink"
            data-test="unlink-modal"
        >
            {{ __('hata::resources.translations.unlink_confirm', ['title' => $unlinkTarget !== null ? $resource->getRecordTitle($unlinkTarget) : '']) }}
        </x-hata::confirm-modal>
    @endif

    @if ($this->holdsLinks && ! $readOnly)
        {{-- the one record picker of the link fields and a block's Placement card --}}
        <livewire:hata::entry-link-picker key="entry-link-picker" />
    @endif

    @unless ($readOnly)
        @include('hata::partials.admin.forms.leave-modal', ['richText' => $richText, 'leaveModal' => 'leave-record-form'])
    @endunless
</x-hata::admin.content>
