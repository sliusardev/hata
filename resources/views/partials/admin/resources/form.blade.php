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
    is deleted for good. The header's actions are the page's (`ResourceFormPage::placementActions('header')`, drawn by
    the page header with the actions' modal): View on site, Delete, and in the trash Restore and Delete for good, each
    a ready action where it allows the record ("View on site" for a public record in a switched-on language, else
    "Preview" for a user who may edit; for a record in a switched-off language the language-off note is drawn as text
    beside them).

    On a resource whose records have an address (a content type with pages, a resource with `publicAddress()`): the
    address (partials/admin/resources/address-field, its slug in `address.slug`) where `Resource::addressPlacement()`
    puts it: by default a full-width field in the main column right under the title field (`recordTitleAttribute()`,
    drawn by forms/fields after it), or, when the form shows no title in the main column, in a card of its own at the
    top of the main column; with `aside` the Address card in the side column after the Publication and language
    cards (partials/admin/resources/address-card), or with `modal` that card in a flyout.

    A side card a resource sends to a flyout (`publicationPlacement()`, `languagePlacement()`, `addressPlacement()` on
    `modal`) leaves the side column: a button in the header's actions, before Save (Publication, Language, Address),
    shows its summary (the state, which then replaces the header's Draft/Scheduled badge; the language's code, the
    chips staying; the slug) and opens the card in a flyout drawn inside the form (partials/admin/resources/side-modal),
    so the form's Save saves it. With nothing else in the side column the form takes the narrow width.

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
    $translates = $this->translates();
    $source = $this->source;
    $images = $this->editorImages;
    $locale = $this->formLocale();
    $richText = $this->richTextNames();
    $publishes = $resource->publishesInForm();
    $showsBadge = $resource->showsFormBadge();
    $trashed = $this->trashed();
    $recordState = $record !== null && $publishes && ! $trashed ? $record->state() : null;
    // the callout's hint: whether the header offers Restore (the ready action, where it allows the record)
    $canRestore = $trashed && collect($this->visibleActionsIn('header', ['placement' => 'header']))->contains(fn ($headerAction): bool => $headerAction instanceof \Hata\Actions\Action && $headerAction->getName() === 'restore');
    // the bar's actions (none on a read-only form); its Save is the header's Save too
    $formActions = $this->visibleActionsIn('form', ['placement' => 'form']);
    $saveAction = collect($formActions)->first(fn ($formAction): bool => $formAction instanceof \Hata\Actions\SaveAction);
    // what the form's submit (Save, Enter, Ctrl/Cmd+S) calls: `save`, the runner's mount of a Save with a modal or hooks, or nothing
    $submitCall = $this->formSubmitCall($formActions);
    $addressCard = $this->addressCard;
    $addressPlacement = $addressCard !== null ? $resource->addressPlacement() : null;
    $addressAside = $addressPlacement === 'aside';
    $addressModal = in_array($addressPlacement, ['modal', 'menu'], true);
    $addressTitle = $addressCard !== null && ! $addressAside && ! $addressModal ? $resource->recordTitleAttribute() : null;
    // under the title when the main column draws it, else in a card of its own at the top of the main column
    $addressTitle = $addressTitle !== null && collect($mainGroups)->contains(fn (array $group): bool => collect($group['fields'])->contains(fn ($groupField): bool => $groupField->name === $addressTitle && ! $resourceForm->isFieldHidden($groupField, $record, $this->formCardContext))) ? $addressTitle : null;
    $addressOwnCard = $addressCard !== null && ! $addressAside && ! $addressModal && $addressTitle === null;
    // the side cards a resource sends to a flyout (`publicationPlacement()`, `languagePlacement()`, `addressPlacement()` on `modal`), opened from the header
    $publicationPlacement = $publishes ? $resource->publicationPlacement() : 'aside';
    $languagePlacement = $translates ? $resource->languagePlacement() : 'aside';
    $publicationModal = in_array($publicationPlacement, ['modal', 'menu'], true);
    $languageModal = in_array($languagePlacement, ['modal', 'menu'], true);
    $publicationAside = $publishes && ! $publicationModal;
    $languageAside = $translates && ! $languageModal;
    // the sections sent `inModal()` (a section whose every field is hidden is left out) and the module's `modal` cards, each opened from the header too, after those
    $formStatePath = $resourceForm->getStatePath();
    $sectionModals = [];
    // each named by its place among the inModal() sections, shown or not, so one that comes and goes moves no other's flyout
    foreach ($this->formGroups('modal') as $modalIndex => $modalGroup) {
        $modalSection = $modalGroup['container'];
        $modalFields = $modalSection->children();
        if ($modalFields !== [] && collect($modalFields)->every(fn ($modalField): bool => $resourceForm->isFieldHidden($modalField, $record, $formContext))) {
            continue;
        }
        $sectionModals[] = [
            'name' => 'section-'.$modalIndex,
            'heading' => $modalSection->labelText(),
            'icon' => $modalSection->icon,
            'xShow' => $modalSection->xShow($formStatePath),
            'place' => $modalSection->inMenu === null ? 'auto' : ($modalSection->inMenu ? 'menu' : 'button'),
            'test' => Illuminate\Support\Str::slug($modalSection->labelText()),
            'group' => $modalGroup,
            // its fields' error keys: `data.<name>`, and `children.<name>` of a relationship Repeater's rows
            'errorKeys' => array_values(array_filter($errors->keys(), fn (string $errorKey): bool => collect($modalFields)->contains(fn ($modalField): bool => collect([$formStatePath, 'children'])->contains(fn (string $errorRoot): bool => $errorKey === $errorRoot.'.'.$modalField->name || str_starts_with($errorKey, $errorRoot.'.'.$modalField->name.'.'))))),
        ];
    }
    $cardModals = array_values(array_filter($formCards, fn ($formCard): bool => $formCard->area === 'modal'));
    // each dialog's place in the header: `menu` always an item of its "⋮", `button` always a button, `auto` a button from `sm` up and an item of "⋮" on a phone
    $cardPlace = fn ($formCard): string => $formCard->inMenu === null ? 'auto' : ($formCard->inMenu ? 'menu' : 'button');
    $publicationShown = $publicationModal ? ($publicationPlacement === 'menu' ? 'menu' : 'auto') : null;
    $languageShown = $languageModal ? ($languagePlacement === 'menu' ? 'menu' : 'auto') : null;
    $addressShown = $addressModal ? ($addressPlacement === 'menu' ? 'menu' : 'auto') : null;
    $dialogPlaces = [
        ...array_values(array_filter([$publicationShown, $languageShown, $addressShown])),
        ...array_column($sectionModals, 'place'),
        ...array_map($cardPlace, $cardModals),
    ];
    $sideModals = $dialogPlaces !== [];
    $dialogAuto = count(array_keys($dialogPlaces, 'auto', true));
    $dialogAlways = count(array_keys($dialogPlaces, 'menu', true));
    $dialogButtons = count($dialogPlaces) - $dialogAlways > 0;
    // an `auto` dialog's button hides on a phone when the header folds, its item of "⋮" shows only then (the header's `data-collapsed`/`data-expanded`)
    $buttonClass = fn (string $place): ?string => $place === 'auto' ? 'max-sm:group-data-collapsed/header-actions:hidden' : null;
    $itemClass = fn (string $place): ?string => $place === 'auto' ? 'sm:hidden group-data-expanded/header-actions:hidden' : null;
    if ($publicationModal) {
        $publicationNow = $this->publication;
        $publicationDate = (string) ($publicationNow['published_at'] ?? '');
        $publicationSummary = ($publicationNow['status'] ?? '') !== 'published' ? 'draft' : ($publicationDate !== '' && $publicationDate > now()->tz((string) config('hata.panel.timezone'))->format('Y-m-d\TH:i') ? 'scheduled' : 'published');
        $publicationHeading = __('hata::resources.form.publication.title');
    }
    if ($addressModal) {
        $addressSlug = (string) ($this->address['slug'] ?? '');
        $noAddress = __('hata::resources.form.side_modal.no_address');
        $addressText = '$wire.address?.slug ? \'/\' + $wire.address.slug : '.Illuminate\Support\Js::from($record === null ? $noAddress : '/');
        $addressNow = $addressSlug !== '' ? '/'.$addressSlug : ($record === null ? $noAddress : '/');
    }
    // the note beside the header's "View on site" (its action) for a record in a switched-off language
    $languageOffNote = $this->viewOnSite?->languageOn === false;
    // opened from a relation manager (`?return=`): back to the parent, and a new record tied to it
    $returnAddress = $this->returnAddress();
    $tied = $returnAddress !== null && $record === null;
    $hasSide = $sideGroups !== [] || $languageAside || $publicationAside || $addressAside || collect($formCards)->contains(fn ($formCard) => in_array($formCard->area, ['side-top', 'side'], true));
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
            :back-label="$returnAddress?->backLabel() ?? $resource->formBackLabel()"
        >
            @if ($showsBadge || $trashed || ($translates && $this->translationSlots !== []) || (! $publicationModal && $recordState !== null && $recordState !== Hata\Enums\EntryState::Published))
                <x-slot:below>
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                        @if ($showsBadge)
                            {{-- the resource's name (a block's type: every block type shares the Blocks list) --}}
                            <flux:badge size="sm" color="indigo" :icon="$resource->navigationIcon()" data-test="block-type-badge">{{ $resource->modelLabel() }}</flux:badge>
                        @endif
                        @if ($trashed)
                            <flux:badge size="sm" color="red" icon="trash" data-test="record-state-trashed">{{ __('hata::resources.trash.badge') }}</flux:badge>
                        @elseif ($publicationModal)
                            {{-- the header's Publication button shows the state --}}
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
            @if ($saveAction !== null || $languageOffNote || $sideModals)
                {{-- the page header's own count of what stays a button below `sm`: Save --}}
                <x-slot:actions :primary="$saveAction !== null ? 1 : 0">
                    @if ($languageOffNote)
                        <flux:text class="max-w-64 text-xs max-sm:order-last max-sm:max-w-none max-sm:basis-full" data-test="language-off-note">{{ __('hata::content.form.language_off') }}</flux:text>
                    @endif
                    {{-- the card buttons and Save wrap as one group, so a narrow header never leaves Save alone on a line --}}
                    <div class="flex flex-wrap items-center gap-2">
                    @if ($dialogButtons)
                        {{-- the cards in a flyout, each opened by its button showing the card's summary (no request), but those always in "⋮"; on a phone, when the header folds, the `auto` ones are its items instead (the `menu` slot) --}}
                        <div class="flex flex-wrap items-center gap-2" @if ($combined) x-show="$wire.relation === ''" @unless ($formOpen) style="display: none" @endunless @endif data-test="side-buttons">
                            @if ($publicationShown === 'auto')
                                <flux:modal.trigger name="record-side-publication" :class="$buttonClass($publicationShown)">
                                    <flux:button variant="outline" aria-haspopup="dialog" :title="__('hata::resources.form.side_modal.open', ['card' => $publicationHeading])" data-test="side-button-publication">
                                        @foreach (['draft' => 'bg-zinc-400', 'scheduled' => 'bg-sky-500', 'published' => 'bg-green-500'] as $summaryState => $summaryDot)
                                            <span class="flex items-center gap-2" x-show="publicationSummary() === @js($summaryState)" @if ($summaryState !== $publicationSummary) style="display: none" @endif data-test="side-button-publication-{{ $summaryState }}">
                                                <span class="size-2 shrink-0 rounded-full {{ $summaryDot }}" aria-hidden="true"></span>
                                                {{ __('hata::content.list.state.'.$summaryState) }}
                                            </span>
                                        @endforeach
                                    </flux:button>
                                </flux:modal.trigger>
                            @endif
                            @if ($languageShown === 'auto')
                                <flux:modal.trigger name="record-side-language" :class="$buttonClass($languageShown)">
                                    <flux:button variant="outline" icon="language" aria-haspopup="dialog" :title="__('hata::resources.form.side_modal.open', ['card' => __('hata::content.form.language.title')])" data-test="side-button-language">
                                        <span class="uppercase">{{ $this->language()->code }}</span>
                                    </flux:button>
                                </flux:modal.trigger>
                            @endif
                            @if ($addressShown === 'auto')
                                <flux:modal.trigger name="record-side-address" :class="$buttonClass($addressShown)">
                                    <flux:button variant="outline" icon="link" aria-haspopup="dialog" :title="__('hata::resources.form.side_modal.open', ['card' => __('hata::resources.form.address.title')])" data-test="side-button-address">
                                        <span class="block max-w-40 truncate" x-text="{{ $addressText }}">{{ $addressNow }}</span>
                                    </flux:button>
                                </flux:modal.trigger>
                            @endif
                            @foreach ($sectionModals as $sectionModal)
                                @continue($sectionModal['place'] === 'menu')
                                <flux:modal.trigger :name="'record-side-'.$sectionModal['name']" :x-show="$sectionModal['xShow']" :class="$buttonClass($sectionModal['place'])">
                                    <flux:button variant="outline" :icon="$sectionModal['icon']" aria-haspopup="dialog" :title="__('hata::resources.form.side_modal.open', ['card' => $sectionModal['heading']])" data-test="side-button-section-{{ $sectionModal['test'] }}">
                                        <span class="block max-w-48 truncate">{{ $sectionModal['heading'] }}</span>
                                    </flux:button>
                                </flux:modal.trigger>
                            @endforeach
                            @foreach ($cardModals as $cardModal)
                                @continue($cardPlace($cardModal) === 'menu')
                                @php
                                    $cardModalHeading = Hata\Support\Translation\VendorTranslations::label((string) $cardModal->heading);
                                @endphp
                                <flux:modal.trigger :name="'record-side-card-'.$cardModal->key" :class="$buttonClass($cardPlace($cardModal))">
                                    <flux:button variant="outline" :icon="$cardModal->icon" aria-haspopup="dialog" :title="__('hata::resources.form.side_modal.open', ['card' => $cardModalHeading])" data-test="side-button-card-{{ $cardModal->key }}">
                                        <span class="block max-w-48 truncate">{{ $cardModalHeading }}</span>
                                    </flux:button>
                                </flux:modal.trigger>
                            @endforeach
                        </div>
                    @endif
                    @if ($saveAction !== null)
                        <flux:button type="submit" form="record-form" :variant="$saveAction->getColor() === 'primary' ? 'primary' : 'outline'" :icon="$saveAction->getIcon()" :disabled="$saveAction->isDisabled()" wire:loading.attr="disabled" wire:target="save" data-test="save-record" :x-show="$combined ? '$wire.relation === \'\'' : null" :style="$formOpen ? null : 'display: none'">
                            @if ($publishes)
                                <span x-text="saveLabel()">{{ $saveAction->getLabel() }}</span>
                            @else
                                {{ $saveAction->getLabel() }}
                            @endif
                        </flux:button>
                    @endif
                    </div>
                </x-slot:actions>
            @endif
            @if ($dialogAuto + $dialogAlways > 0)
                {{-- the cards as items of the header's "⋮" menu, "Card: summary": those always there, and on a phone the `auto` ones; choosing one opens the same flyout --}}
                <x-slot:menu :auto="$dialogAuto" :always="$dialogAlways">
                    @php
                        $itemShow = $combined ? '$wire.relation === \'\'' : null;
                        $itemText = fn (string $cardHeading, string $summary): string => __('hata::resources.form.side_modal.menu_item', ['card' => $cardHeading, 'summary' => $summary]);
                    @endphp
                    @if ($publicationShown !== null)
                        @php
                            $publicationTexts = collect(['draft', 'scheduled', 'published'])->mapWithKeys(fn (string $summaryState): array => [$summaryState => $itemText($publicationHeading, __('hata::content.list.state.'.$summaryState))])->all();
                        @endphp
                        <flux:menu.item icon="calendar" :class="$itemClass($publicationShown)" :x-show="$itemShow" x-on:click="$flux.modal('record-side-publication').show()" data-test="menu-side-publication">
                            <span x-text="{{ Illuminate\Support\Js::from($publicationTexts) }}[publicationSummary()]">{{ $publicationTexts[$publicationSummary] }}</span>
                        </flux:menu.item>
                    @endif
                    @if ($languageShown !== null)
                        <flux:menu.item icon="language" :class="$itemClass($languageShown)" :x-show="$itemShow" x-on:click="$flux.modal('record-side-language').show()" data-test="menu-side-language">
                            {{ $itemText(__('hata::content.form.language.title'), mb_strtoupper($this->language()->code)) }}
                        </flux:menu.item>
                    @endif
                    @if ($addressShown !== null)
                        <flux:menu.item icon="link" :class="$itemClass($addressShown)" :x-show="$itemShow" x-on:click="$flux.modal('record-side-address').show()" data-test="menu-side-address">
                            <span class="block max-w-56 truncate">{{ __('hata::resources.form.address.title') }}: <span x-text="{{ $addressText }}">{{ $addressNow }}</span></span>
                        </flux:menu.item>
                    @endif
                    @foreach ($sectionModals as $sectionModal)
                        @continue($sectionModal['place'] === 'button')
                        <flux:menu.item :class="$itemClass($sectionModal['place'])" :icon="$sectionModal['icon'] ?? 'rectangle-stack'" :x-show="$sectionModal['xShow'] !== null && $itemShow !== null ? '('.$sectionModal['xShow'].') && '.$itemShow : ($sectionModal['xShow'] ?? $itemShow)" x-on:click="$flux.modal({{ Illuminate\Support\Js::from('record-side-'.$sectionModal['name']) }}).show()" data-test="menu-side-section-{{ $sectionModal['test'] }}">
                            {{ $sectionModal['heading'] }}
                        </flux:menu.item>
                    @endforeach
                    @foreach ($cardModals as $cardModal)
                        @continue($cardPlace($cardModal) === 'button')
                        <flux:menu.item :class="$itemClass($cardPlace($cardModal))" :icon="$cardModal->icon ?? 'rectangle-stack'" :x-show="$itemShow" x-on:click="$flux.modal({{ Illuminate\Support\Js::from('record-side-card-'.$cardModal->key) }}).show()" data-test="menu-side-card-{{ $cardModal->key }}">
                            {{ Hata\Support\Translation\VendorTranslations::label((string) $cardModal->heading) }}
                        </flux:menu.item>
                    @endforeach
                </x-slot:menu>
            @endif
        </x-hata::admin.page-header>
        @if ($tied)
            {{-- the parent a new record is added to from its relation manager: fixed, its field left out of the form --}}
            <flux:callout icon="link" color="zinc" data-test="return-tie">
                <flux:callout.text>{{ $returnAddress->tieNote() }}</flux:callout.text>
            </flux:callout>
        @endif
    </div>

    @if ($combined)
        <div class="mb-6">
            @include('hata::partials.admin.relations.tabs', ['tabs' => $relationTabs, 'openTab' => $this->openRelationTab(), 'open' => $openRelation, 'combined' => true, 'formLabel' => $resource->getContentTabLabel()])
        </div>
    @endif

    <form id="record-form" @if ($submitCall !== null) wire:submit="{{ $submitCall }}" @else x-on:submit.prevent @endif x-ref="form" class="space-y-6" novalidate @if ($combined) x-show="$wire.relation === ''" @unless ($formOpen) style="display: none" @endunless data-test="relation-form-panel" @endif>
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
                    @if ($column === 'side' && $publicationAside)
                        @include('hata::partials.admin.resources.publication-card', ['card' => $card, 'readOnly' => $readOnly])
                    @endif

                    @if ($column === 'side' && $formCards !== [])
                        {{-- the `side-top` cards: right after the Publication card (a block's Placement) --}}
                        @include('hata::partials.admin.forms.cards', ['cards' => $formCards, 'area' => 'side-top', 'frame' => $card, 'values' => $this->extensions, 'livewire' => true, 'readOnly' => $readOnly, 'record' => $record, 'context' => $formContext])
                    @endif

                    @if ($column === 'side' && $languageAside)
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

                </div>
            @endforeach
        </div>

        @if ($sideModals)
            {{-- the cards sent to a flyout (side cards, `inModal()` sections, `modal` form cards): inside the form, so its Save saves them --}}
            @if ($publicationModal)
                @include('hata::partials.admin.resources.side-modal', ['name' => 'publication', 'view' => 'hata::partials.admin.resources.publication-card', 'data' => ['card' => $card, 'readOnly' => $readOnly], 'errorKeys' => array_values(array_filter($errors->keys(), fn (string $errorKey): bool => str_starts_with($errorKey, 'publication.')))])
            @endif
            @if ($languageModal)
                @include('hata::partials.admin.resources.side-modal', ['name' => 'language', 'view' => 'hata::partials.admin.resources.language-card', 'data' => ['card' => $card, 'record' => $record, 'source' => $source, 'readOnly' => $readOnly], 'errorKeys' => $errors->has('locale') ? ['locale'] : []])
            @endif
            @if ($addressModal)
                @include('hata::partials.admin.resources.side-modal', ['name' => 'address', 'view' => 'hata::partials.admin.resources.address-card', 'data' => ['card' => $card, 'readOnly' => $readOnly, 'address' => $addressCard], 'errorKeys' => array_values(array_filter($errors->keys(), fn (string $errorKey): bool => str_starts_with($errorKey, 'address.')))])
            @endif
            @foreach ($sectionModals as $sectionModal)
                @include('hata::partials.admin.resources.side-modal', ['name' => $sectionModal['name'], 'view' => 'hata::partials.admin.forms.fields', 'width' => 'md:w-[40rem]', 'data' => ['form' => $resourceForm, 'column' => 'modal', 'groups' => [$sectionModal['group']], 'images' => $images, 'locale' => $locale, 'record' => $record, 'context' => $formContext, 'card' => $card, 'keyPrefix' => 'form-modal-'.$sectionModal['name']], 'errorKeys' => $sectionModal['errorKeys']])
            @endforeach
            @foreach ($cardModals as $cardModal)
                @include('hata::partials.admin.resources.side-modal', ['name' => 'card-'.$cardModal->key, 'view' => 'hata::partials.admin.forms.cards', 'data' => ['cards' => [$cardModal], 'area' => 'modal', 'frame' => $card, 'values' => $this->extensions, 'livewire' => true, 'readOnly' => $readOnly, 'record' => $record, 'context' => $formContext], 'errorKeys' => array_values(array_filter($errors->keys(), fn (string $errorKey): bool => str_starts_with($errorKey, "extensions.{$cardModal->key}.")))])
            @endforeach
        @endif

        @unless ($readOnly)
            @include('hata::partials.admin.forms.save-bar', ['formActions' => $formActions])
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
        @include('hata::partials.admin.forms.leave-modal', ['richText' => $richText, 'leaveModal' => 'leave-record-form', 'savesAndGoes' => $submitCall === 'save'])
    @endunless
</x-hata::admin.content>
