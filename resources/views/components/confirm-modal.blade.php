{{--
    Shared confirmation dialog for destructive actions in the admin panel.

    Usage:
    <x-hata::confirm-modal wire:model.self="showDeleteModal" :heading="..." :confirm-label="..." confirm-action="deleteUser">
        Body text
    </x-hata::confirm-modal>

    Optional: `variant` of the confirm button (`danger` by default, `primary` for a confirmation that destroys nothing),
    an `extra` slot for content below the text (lists, inputs), and `confirm-disabled`,
    an Alpine expression that disables the confirm button while it is true.
--}}
@props([
    'heading',
    'confirmLabel',
    'confirmAction',
    'confirmable' => true,
    'confirmDisabled' => null,
    'variant' => 'danger',
])

<flux:modal {{ $attributes->class('max-w-md md:min-w-md') }}>
    <div class="space-y-6">
        <div class="space-y-2">
            <flux:heading size="lg">{{ $heading }}</flux:heading>
            <flux:text>{{ $slot }}</flux:text>
        </div>

        @isset($extra)
            {{ $extra }}
        @endisset

        <div class="flex justify-end gap-3">
            <flux:modal.close>
                <flux:button variant="outline">{{ __('hata::common.actions.cancel') }}</flux:button>
            </flux:modal.close>

            @if ($confirmable)
                <flux:button :variant="$variant" wire:click="{{ $confirmAction }}" :x-bind:disabled="$confirmDisabled" data-test="confirm-modal-button">
                    {{ $confirmLabel }}
                </flux:button>
            @endif
        </div>
    </div>
</flux:modal>
