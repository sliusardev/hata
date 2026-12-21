{{--
    What an editable form (Hata\Forms\Form) draws after itself: the detached image picker of its rich text editors,
    when it has any ($richText, the names of its rich text fields), and the dialog shown when the user leaves with
    unsaved changes (Leave / Cancel / Save and go), named $leaveModal (default `leave-record-form`) for the Alpine form
    component. "Save and go" only when $savesAndGoes (default true): the form's Save is plain (no modal, no hooks,
    `InteractsWithActions::formSubmitCall()`), as the server allows.
--}}
@if ($richText !== [])
    <livewire:hata::media-picker detached accept="image" key="record-detached-picker" />
@endif

<flux:modal name="{{ $leaveModal ?? 'leave-record-form' }}" class="max-w-lg md:min-w-lg">
    <div class="space-y-6">
        <div class="space-y-2">
            <flux:heading size="lg">{{ __('hata::forms.leave.title') }}</flux:heading>
            <flux:text>{{ __('hata::forms.leave.body') }}</flux:text>
        </div>
        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
            <flux:button variant="ghost" x-on:click="leave()" class="text-red-600! hover:bg-red-50! dark:text-red-400! dark:hover:bg-red-400/10!" data-test="leave-without-saving">{{ __('hata::forms.leave.submit') }}</flux:button>
            <div class="flex flex-col-reverse gap-3 sm:flex-row">
                <flux:modal.close>
                    <flux:button variant="outline" class="w-full sm:w-auto">{{ __('hata::common.actions.cancel') }}</flux:button>
                </flux:modal.close>
                @if ($savesAndGoes ?? true)
                    <flux:button variant="primary" x-on:click="saveAndGo()" data-test="save-and-go">{{ __('hata::forms.leave.save') }}</flux:button>
                @endif
            </div>
        </div>
    </div>
</flux:modal>
