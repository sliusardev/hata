{{--
    The whole form of a Hata page (Hata\Forms\Form::toHtml(), `{{ $this->form }}`), drawn inside a component that uses
    InteractsWithForm: <form id="page-form"> with the cards of the main column and, when the form
    sends fields there with aside(), of the side one (partials/admin/forms/fields), the sticky Save bar, then the leave
    dialog and, with rich text, the detached image picker (forms/leave-modal). A Save outside the form (the page
    header's) submits it with form="page-form". The submit (Save, Enter, Ctrl/Cmd+S) calls what the form's Save allows
    (`InteractsWithActions::formSubmitCall()`): `save` for a plain one, the runner's mount of `save` for one with a modal
    or hooks, nothing when the form has no Save to run; the leave dialog offers "Save and go" only for a plain one.

    Receives $form, $readOnly (false on a page), $record (null on a page) and $context (the FormContext, target
    `pages.<key>`, or the page's formCardTarget()). A page with a formCardTarget() draws its form cards
    (partials/admin/forms/cards) in the same frame: top before the form's cards, main after them, side in the side
    column, or after main when the form has none. Its sections sent `inModal()` are drawn in flyouts inside the form,
    opened from the page header (<x-hata::admin.page-header> draws their buttons). What the browser does without a request (the unsaved mark, the leave dialog, Ctrl/Cmd+S,
    scrolling to the first error) is the Alpine component `adminForm` (resources/js/record-form.js).
--}}
@php
    $mainGroups = $form->groups('main');
    $sideGroups = $form->groups('side');
    $formCards = $this instanceof Hata\Pages\Page ? $this->formCards : [];
    $cardRecord = $formCards !== [] ? $this->formCardRecord() : null;
    $hasSide = $sideGroups !== [];
    $images = $this->editorImages;
    $locale = $this->formLocale();
    $richText = $form->richTextNames();
    $card = 'rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-700 dark:bg-zinc-900/40';
    // a Hata page's form actions, its Save among them; what the form's submit (Save, Enter, Ctrl/Cmd+S) calls
    $formActions = $this instanceof Hata\Pages\Page && ! $readOnly ? $this->visibleActionsIn('form', ['placement' => 'form']) : null;
    $submitCall = $formActions !== null ? $this->formSubmitCall($formActions) : 'save';
    $config = [
        'readonly' => $readOnly,
        'leaveModal' => 'leave-page-form',
        'editorModels' => $form->editorNames(),
    ];
@endphp

<div
    x-data="adminForm({{ Illuminate\Support\Js::from($config) }})"
    x-on:keydown.window="onKeydown($event)"
    x-on:rich-text:changed="editorChanged = true"
    x-on:record-form-invalid.window="scrollToError()"
    x-on:record-saved.window="onSaved($event.detail)"
    x-on:form-leave.window="onLeave($event.detail)"
    x-on:livewire:navigate.document="onNavigate($event)"
    x-on:beforeunload.window="onUnload($event)"
    data-test="page-form-root"
>
    <form id="page-form" @if ($submitCall !== null) wire:submit="{{ $submitCall }}" @else x-on:submit.prevent @endif x-ref="form" class="space-y-6" novalidate>
        <div @class(['grid items-start gap-6', 'lg:grid-cols-[minmax(0,1fr)_20rem]' => $hasSide])>
            @foreach (['main' => $mainGroups, 'side' => $sideGroups] as $column => $groups)
                @continue($column === 'side' && ! $hasSide)
                <div class="min-w-0 space-y-6" data-test="form-{{ $column }}">
                    @if ($column === 'main' && $formCards !== [])
                        @include('hata::partials.admin.forms.cards', ['cards' => $formCards, 'area' => 'top', 'frame' => $card, 'values' => $this->extensions, 'livewire' => true, 'readOnly' => $readOnly, 'record' => $cardRecord, 'context' => $context])
                    @endif
                    @include('hata::partials.admin.forms.fields', ['form' => $form, 'column' => $column, 'groups' => $groups, 'images' => $images, 'locale' => $locale, 'record' => $record, 'context' => $context, 'card' => $card])
                    @if ($formCards !== [])
                        @foreach ($column === 'side' ? ['side-top', 'side', 'modal'] : ($hasSide ? ['main'] : ['main', 'side-top', 'side', 'modal']) as $cardArea)
                            @include('hata::partials.admin.forms.cards', ['cards' => $formCards, 'area' => $cardArea, 'frame' => $card, 'values' => $this->extensions, 'livewire' => true, 'readOnly' => $readOnly, 'record' => $cardRecord, 'context' => $context])
                        @endforeach
                    @endif
                </div>
            @endforeach
        </div>

        @include('hata::partials.admin.forms.section-dialogs', ['sections' => $this->sectionDialogs(), 'form' => $form, 'images' => $images, 'locale' => $locale, 'record' => $record, 'context' => $context, 'card' => $card])

        @unless ($readOnly)
            @include('hata::partials.admin.forms.save-bar', $formActions !== null ? ['formActions' => $formActions] : [])
        @endunless
    </form>

    @unless ($readOnly)
        @include('hata::partials.admin.forms.leave-modal', ['richText' => $richText, 'leaveModal' => 'leave-page-form', 'savesAndGoes' => $submitCall === 'save'])
    @endunless
</div>
