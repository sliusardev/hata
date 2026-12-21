{{--
    The sticky bar under a form (Hata\Forms\Form): the unsaved-changes mark and the Ctrl/Cmd+S hint of the Alpine form
    component, then the form's actions (`$formActions`: the page's `placementActions('form')`, Hata's `save` and
    `cancel` with the owner's `getFormActions()` and a module's `Hata::formActions()`; Save alone when the form's owner
    has none). Save (`Hata\Actions\SaveAction`) submits the form it sits in (whose submit calls `save`, or mounts a Save
    with a modal or hooks through the runner: `formSubmitCall()`), labelled as the header's (`saveLabel()`:
    Publish, Schedule, Save draft on a publishing resource's form; its own label elsewhere); any other action is drawn
    as everywhere (a link, or a button through the runner with the context `placement: form`).
--}}
@php
    $formActions ??= [\Hata\Actions\SaveAction::make()];
@endphp
<div class="sticky bottom-4 z-10 flex items-center justify-end gap-3 rounded-xl border border-zinc-200 bg-white/95 px-4 py-3 shadow-lg backdrop-blur dark:border-zinc-700 dark:bg-zinc-900/95" data-test="save-bar">
    <span class="me-auto flex items-center gap-2 text-sm text-zinc-500 dark:text-zinc-400" x-show="isDirty()" x-cloak>
        <span class="size-2 rounded-full bg-amber-400"></span>{{ __('hata::forms.unsaved') }}
    </span>
    <span class="hidden text-xs text-zinc-400 sm:inline dark:text-zinc-500" x-text="shortcutHint(@js(__('hata::forms.shortcut')))"></span>
    @foreach ($formActions as $formAction)
        @if ($formAction instanceof \Hata\Actions\ActionGroup)
            <x-hata::actions.group :group="$formAction" :context="['placement' => 'form']" wire:key="form-group-{{ $loop->index }}" />
        @elseif ($formAction instanceof \Hata\Actions\SaveAction)
            <flux:button type="submit" :variant="$formAction->getColor() === 'primary' ? 'primary' : 'outline'" :icon="$formAction->getIcon()" :disabled="$formAction->isDisabled()" wire:key="form-action-save" data-test="{{ $formAction->getExtraAttributes()['data-test'] ?? 'save-bar-button' }}"><span x-text="saveLabel() || @js($formAction->getLabel())">{{ $formAction->getLabel() }}</span></flux:button>
        @else
            <x-hata::actions.button :action="$formAction" :context="['placement' => 'form']" size="base" wire:key="form-action-{{ $formAction->getName() }}" data-test="{{ $formAction->getExtraAttributes()['data-test'] ?? 'form-action-'.$formAction->getName() }}" />
        @endif
    @endforeach
</div>
