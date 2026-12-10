{{--
    The form of a resource's record, shared by the create and edit pages (Hata\Livewire\Admin\ResourceFormPage).

    The resource's fields in their cards (a Section is a card with its heading, the fields between sections share
    one), in the main column or, sent there with aside(), in the side one; the cards a site or module registers
    (Hata::formCards()) after them in their area, the `top` ones above the main column's first card; on the edit page the related lists (a relationship Repeater's asList()) come as
    cards of their own after the main column's fields, before the registered cards. The fields' cards, the sticky bar
    and the leave dialog are the shared form partials (partials/admin/forms/fields, save-bar, leave-modal); a field's
    view gets $field, $model (`data.<name>`), $readOnly, $images, $locale, $fieldLabel, $record and $context (the
    FormContext, which a Placeholder's view gets too).

    On a publishing resource (a Publishable model): the Publication card first in the side column
    (partials/admin/resources/publication-card), the record's state beside the chips, and Save labelled by what it
    will do (Publish, Schedule, Save draft; `saveLabel()` of `adminForm`).

    On a translatable resource of a multilingual site: the translation chips under the title, the callout of a new
    translation, the language card first in the side column (partials/admin/resources/language-card), and on the edit
    page the translation picker (`hata::resource-translation-picker`) and the unlink dialog.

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
    $relatedLists = $record !== null ? $resourceForm->relatedLists() : [];
    $canDelete = $this->canDelete;
    $translates = $this->translates();
    $source = $this->source;
    $images = $this->editorImages;
    $locale = $this->formLocale();
    $richText = $this->richTextNames();
    $publishes = $resource->publishes();
    $recordState = $record !== null && $publishes ? $record->state() : null;
    $hasSide = $sideGroups !== [] || $canDelete || $translates || $publishes || collect($formCards)->contains(fn ($formCard) => $formCard->area === 'side');
    $card = 'rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-700 dark:bg-zinc-900/40';
    $config = [
        'readonly' => $readOnly,
        'leaveModal' => 'leave-record-form',
        'editorModels' => $richText,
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

<x-hata::admin.content
    :width="$resource->contentWidth($hasSide ? '7xl' : '3xl')"
    x-data="adminForm({{ Illuminate\Support\Js::from($config) }})"
    x-on:keydown.window="onKeydown($event)"
    x-on:rich-text:changed="editorChanged = true"
    x-on:record-form-invalid.window="scrollToError()"
    x-on:record-saved.window="onSaved($event.detail)"
    x-on:form-leave.window="onLeave($event.detail)"
    x-on:livewire:navigate.document="onNavigate($event)"
    x-on:beforeunload.window="onUnload($event)"
    data-readonly="{{ $readOnly ? 'true' : 'false' }}"
    data-test="record-form"
>
    <form wire:submit="save" x-ref="form" class="space-y-6" novalidate>
        <x-hata::admin.page-header
            :heading="$record !== null ? $resource->getRecordTitle($record) : __('hata::resources.form.new', ['label' => $resource->modelLabel()])"
            :back-url="route('admin.resources.index', ['resource' => $resource->key()])"
            :back-label="$resource->pluralModelLabel()"
        >
            @if (($translates && $this->translationSlots !== []) || ($recordState !== null && $recordState !== Hata\Enums\EntryState::Published))
                <x-slot:below>
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                        @if ($recordState === Hata\Enums\EntryState::Draft)
                            <flux:badge size="sm" color="zinc" data-test="record-state-draft">{{ __('hata::content.list.state.draft') }}</flux:badge>
                        @elseif ($recordState === Hata\Enums\EntryState::Scheduled)
                            <flux:badge size="sm" color="sky" data-test="record-state-scheduled">{{ __('hata::content.list.state.scheduled') }}</flux:badge>
                        @endif
                        @if ($translates && $this->translationSlots !== [])
                            <div data-test="header-translations">
                                @include('hata::partials.admin.translations.chips', ['slots' => $this->translationSlots])
                            </div>
                        @endif
                    </div>
                </x-slot:below>
            @endif
            @unless ($readOnly)
                <x-slot:actions>
                    <flux:button type="submit" variant="primary" data-test="save-record">
                        @if ($publishes)
                            <span x-text="saveLabel()">{{ __('hata::forms.save') }}</span>
                        @else
                            {{ __('hata::forms.save') }}
                        @endif
                    </flux:button>
                </x-slot:actions>
            @endunless
        </x-hata::admin.page-header>

        @if ($translates && $source !== null)
            {{-- A new translation of a record (an empty form, or a copy of it): nothing is stored until Save. --}}
            <flux:callout icon="language" data-test="translation-callout">
                <flux:callout.heading>{{ __($copy ? 'hata::resources.form.translation.title_copy' : 'hata::resources.form.translation.title_empty', ['title' => $resource->getRecordTitle($source), 'language' => mb_strtoupper((string) $source->getAttribute('locale'))]) }}</flux:callout.heading>
                <flux:callout.text>{{ __('hata::resources.form.translation.text') }}</flux:callout.text>
            </flux:callout>
        @endif

        @if ($readOnly)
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

                    @if ($column === 'side' && $translates)
                        @include('hata::partials.admin.resources.language-card', ['card' => $card, 'record' => $record, 'source' => $source, 'readOnly' => $readOnly])
                    @endif

                    @if ($column === 'main' && $formCards !== [])
                        @include('hata::partials.admin.forms.cards', ['cards' => $formCards, 'area' => 'top', 'frame' => $card, 'values' => $this->extensions, 'livewire' => true, 'readOnly' => $readOnly, 'record' => $record, 'context' => $formContext])
                    @endif

                    @include('hata::partials.admin.forms.fields', ['form' => $resourceForm, 'column' => $column, 'groups' => $groups, 'images' => $images, 'locale' => $locale, 'record' => $record, 'context' => $formContext, 'card' => $card])

                    @if ($column === 'main')
                        @foreach ($relatedLists as $relatedField)
                            @php($relatedList = $this->relatedList($relatedField))
                            @if ($relatedList !== null)
                                @include($relatedField->viewName(), ['field' => $relatedField, 'list' => $relatedList, 'card' => $card])
                            @endif
                        @endforeach
                    @endif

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

    @if ($canDelete)
        <x-hata::confirm-modal
            wire:model.self="showDeleteModal"
            :heading="__('hata::resources.actions.delete_heading')"
            :confirm-label="__('hata::resources.actions.delete')"
            confirm-action="delete"
            data-test="delete-record-modal"
        >
            {{ __('hata::resources.actions.delete_confirm', ['title' => $resource->getRecordTitle($record)]) }}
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

    @unless ($readOnly)
        @include('hata::partials.admin.forms.leave-modal', ['richText' => $richText, 'leaveModal' => 'leave-record-form'])
    @endunless
</x-hata::admin.content>
