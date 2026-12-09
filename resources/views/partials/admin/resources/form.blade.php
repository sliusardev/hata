{{--
    The form of a resource's record, shared by the create and edit pages (Hata\Livewire\Admin\ResourceFormPage).

    The resource's fields in their cards (a Section is a card with its heading, the fields between sections share
    one), in the main column or, sent there with aside(), in the side one; the cards a site or module registers
    (Hata::formCards()) after them in their area, the `top` ones above the main column's first card; on the edit page the related lists (a relationship Repeater's asList()) come as
    cards of their own after the main column's fields, before the registered cards. A field's view gets $field,
    $model (`data.<name>`), $readOnly, $images, $locale, $fieldLabel, $record and $context (the FormContext, which an
    Placeholder's view gets too).

    What the browser does without a request (the leave-page warning, Ctrl/Cmd+S, scrolling to the first error) is the
    Alpine component `resourceForm` (resources/js/record-form.js).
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
    $images = $this->editorImages;
    $locale = $this->formLocale();
    $richText = $this->richTextNames();
    $hasSide = $sideGroups !== [] || $canDelete || collect($formCards)->contains(fn ($formCard) => $formCard->area === 'side');
    $card = 'rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-700 dark:bg-zinc-900/40';
    $config = [
        'readonly' => $readOnly,
        'leaveModal' => 'leave-record-form',
        'editorModels' => $richText,
    ];
@endphp

<x-hata::admin.content
    :width="$resource->contentWidth($hasSide ? '7xl' : '3xl')"
    x-data="resourceForm({{ Illuminate\Support\Js::from($config) }})"
    x-on:keydown.window="onKeydown($event)"
    x-on:rich-text:changed="editorChanged = true"
    x-on:record-form-invalid.window="scrollToError()"
    x-on:record-saved.window="onSaved($event.detail)"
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
            @unless ($readOnly)
                <x-slot:actions>
                    <flux:button type="submit" variant="primary" data-test="save-record">{{ __('hata::resources.form.save') }}</flux:button>
                </x-slot:actions>
            @endunless
        </x-hata::admin.page-header>

        @if ($readOnly)
            <flux:callout icon="eye" data-test="read-only-callout">
                <flux:callout.text>{{ __('hata::resources.form.read_only') }}</flux:callout.text>
            </flux:callout>
        @endif

        <div @class(['grid items-start gap-6', 'lg:grid-cols-[minmax(0,1fr)_20rem]' => $hasSide])>
            @foreach (['main' => $mainGroups, 'side' => $sideGroups] as $column => $groups)
                @continue($column === 'side' && ! $hasSide)
                <div class="min-w-0 space-y-6" data-test="form-{{ $column }}">
                    @if ($column === 'main' && $formCards !== [])
                        @include('hata::partials.admin.forms.cards', ['cards' => $formCards, 'area' => 'top', 'frame' => $card, 'values' => $this->extensions, 'livewire' => true, 'readOnly' => $readOnly, 'record' => $record, 'context' => $formContext])
                    @endif

                    @foreach ($groups as $group)
                        <div
                            class="{{ $card }} p-5"
                            wire:key="form-{{ $column }}-group-{{ $loop->index }}"
                            @if ($group['section'] !== null) data-test="form-section-{{ Illuminate\Support\Str::slug($group['section']->labelText()) }}" @endif
                        >
                            @if ($group['section'] !== null)
                                <flux:heading level="2" class="mb-5">{{ $group['section']->labelText() }}</flux:heading>
                            @endif
                            <div class="space-y-6">
                                @foreach ($group['fields'] as $field)
                                    <div wire:key="field-{{ $field->name }}" data-test="field-{{ $field->name }}">
                                        @include($field->viewName(), [
                                            'field' => $field,
                                            'model' => 'data.'.$field->name,
                                            'readOnly' => $readOnly,
                                            'images' => $images,
                                            'locale' => $locale,
                                            'fieldLabel' => $field instanceof Hata\Forms\Components\Placeholder ? $resourceForm->headingFor($field) : $resourceForm->labelFor($field),
                                            'record' => $record,
                                            'context' => $formContext,
                                        ])
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach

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
            <div class="sticky bottom-4 z-10 flex items-center justify-end gap-3 rounded-xl border border-zinc-200 bg-white/95 px-4 py-3 shadow-lg backdrop-blur dark:border-zinc-700 dark:bg-zinc-900/95" data-test="save-bar">
                <span class="me-auto flex items-center gap-2 text-sm text-zinc-500 dark:text-zinc-400" x-show="isDirty()" x-cloak>
                    <span class="size-2 rounded-full bg-amber-400"></span>{{ __('hata::resources.form.unsaved') }}
                </span>
                <span class="hidden text-xs text-zinc-400 sm:inline dark:text-zinc-500" x-text="shortcutHint(@js(__('hata::resources.form.shortcut')))"></span>
                <flux:button type="submit" variant="primary">{{ __('hata::resources.form.save') }}</flux:button>
            </div>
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

    @unless ($readOnly)
        @if ($richText !== [])
            <livewire:hata::media-picker detached accept="image" key="record-detached-picker" />
        @endif

        <flux:modal name="leave-record-form" class="max-w-lg md:min-w-lg">
            <div class="space-y-6">
                <div class="space-y-2">
                    <flux:heading size="lg">{{ __('hata::resources.form.leave.title') }}</flux:heading>
                    <flux:text>{{ __('hata::resources.form.leave.body') }}</flux:text>
                </div>
                <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <flux:button variant="ghost" x-on:click="leave()" class="text-red-600! hover:bg-red-50! dark:text-red-400! dark:hover:bg-red-400/10!" data-test="leave-without-saving">{{ __('hata::resources.form.leave.submit') }}</flux:button>
                    <div class="flex flex-col-reverse gap-3 sm:flex-row">
                        <flux:modal.close>
                            <flux:button variant="outline" class="w-full sm:w-auto">{{ __('hata::common.actions.cancel') }}</flux:button>
                        </flux:modal.close>
                        <flux:button variant="primary" x-on:click="saveAndGo()" data-test="save-and-go">{{ __('hata::resources.form.leave.save') }}</flux:button>
                    </div>
                </div>
            </div>
        </flux:modal>
    @endunless
</x-hata::admin.content>
