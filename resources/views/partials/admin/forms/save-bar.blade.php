{{--
    The sticky bar under a form (Hata\Forms\Form): the unsaved-changes mark and the Ctrl/Cmd+S hint of the Alpine form
    component, and Save, which submits the form it sits in, labelled as the header's (`saveLabel()`: Publish, Schedule,
    Save draft on a publishing resource's form; plain Save elsewhere).
--}}
<div class="sticky bottom-4 z-10 flex items-center justify-end gap-3 rounded-xl border border-zinc-200 bg-white/95 px-4 py-3 shadow-lg backdrop-blur dark:border-zinc-700 dark:bg-zinc-900/95" data-test="save-bar">
    <span class="me-auto flex items-center gap-2 text-sm text-zinc-500 dark:text-zinc-400" x-show="isDirty()" x-cloak>
        <span class="size-2 rounded-full bg-amber-400"></span>{{ __('hata::forms.unsaved') }}
    </span>
    <span class="hidden text-xs text-zinc-400 sm:inline dark:text-zinc-500" x-text="shortcutHint(@js(__('hata::forms.shortcut')))"></span>
    <flux:button type="submit" variant="primary" data-test="save-bar-button"><span x-text="saveLabel() || @js(__('hata::forms.save'))">{{ __('hata::forms.save') }}</span></flux:button>
</div>
