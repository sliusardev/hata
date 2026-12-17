{{--
    The account's Security page (Hata\Livewire\Account\SecurityPage): the shared page header with Save, the password
    form (partials/admin/forms/form), then, when Fortify has them on, the two-factor authentication card and the
    passkeys card, and the passkey removal dialog.
--}}
@php
    $card = 'rounded-xl border border-zinc-200 bg-white p-5 shadow-xs dark:border-zinc-700 dark:bg-zinc-900/40';
@endphp

<x-hata::admin.content :width="$this->contentWidth($this->naturalContentWidth())" class="space-y-6" data-test="page-{{ $this->key() }}">
    <x-hata::admin.page-header :heading="$this->title()">
        <x-slot:actions>
            <flux:button type="submit" form="page-form" variant="primary" wire:loading.attr="disabled" wire:target="save" data-test="save-page">{{ __('hata::forms.save') }}</flux:button>
        </x-slot:actions>
    </x-hata::admin.page-header>

    {{ $this->form }}

    @if ($canManageTwoFactor)
        <section class="{{ $card }}" data-test="two-factor">
            <flux:heading level="2">{{ __('hata::settings.two_factor.heading') }}</flux:heading>
            <flux:text class="mt-1">{{ __('hata::settings.two_factor.description') }}</flux:text>

            <div class="mt-5 flex w-full flex-col space-y-6 text-sm" wire:cloak>
                @if ($twoFactorEnabled)
                    <div class="space-y-4">
                        <flux:text>
                            {{ __('hata::settings.two_factor.enabled_text') }}
                        </flux:text>

                        <div class="flex justify-start">
                            <flux:button
                                variant="danger"
                                wire:click="disable"
                            >
                                {{ __('hata::settings.two_factor.disable') }}
                            </flux:button>
                        </div>

                        <livewire:hata::settings.two-factor.recovery-codes :$requiresConfirmation />
                    </div>
                @else
                    <div class="space-y-4">
                        <flux:text variant="subtle">
                            {{ __('hata::settings.two_factor.disabled_text') }}
                        </flux:text>

                        <flux:modal.trigger name="two-factor-setup-modal">
                            <flux:button
                                variant="primary"
                                wire:click="$dispatch('start-two-factor-setup')"
                            >
                                {{ __('hata::settings.two_factor.enable') }}
                            </flux:button>
                        </flux:modal.trigger>

                        <livewire:hata::settings.two-factor-setup-modal :requires-confirmation="$requiresConfirmation" />
                    </div>
                @endif
            </div>
        </section>
    @endif

    @if ($canManagePasskeys)
        <section class="{{ $card }}" data-test="passkeys">
            <flux:heading level="2">{{ __('hata::settings.passkeys.heading') }}</flux:heading>
            <flux:text class="mt-1">{{ __('hata::settings.passkeys.description') }}</flux:text>

            <div class="mt-5 flex w-full flex-col space-y-6 text-sm" wire:cloak>
                <div class="border rounded-lg border-zinc-200 dark:border-zinc-700 overflow-hidden">
                    @forelse ($passkeys as $passkey)
                        <div class="flex items-center justify-between p-4 {{ ! $loop->last ? 'border-b border-zinc-200 dark:border-zinc-700' : '' }}">
                            <div class="flex items-center gap-4">
                                <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-zinc-100 dark:bg-zinc-800">
                                    <flux:icon.key class="size-5 text-zinc-500 dark:text-zinc-400" />
                                </div>
                                <div class="space-y-1">
                                    <div class="flex items-center gap-2.5">
                                        <p class="font-medium tracking-tight">{{ $passkey['name'] }}</p>
                                        @if ($passkey['authenticator'])
                                            <flux:badge size="sm">{{ $passkey['authenticator'] }}</flux:badge>
                                        @endif
                                    </div>
                                    <p class="text-zinc-500 dark:text-zinc-400 text-xs">
                                        {{ __('hata::settings.passkeys.added', ['time' => $passkey['created_at_diff']]) }}
                                        @if ($passkey['last_used_at_diff'])
                                            <span class="opacity-50 mx-1">/</span>
                                            {{ __('hata::settings.passkeys.last_used', ['time' => $passkey['last_used_at_diff']]) }}
                                        @endif
                                    </p>
                                </div>
                            </div>

                            <flux:button
                                variant="ghost"
                                size="sm"
                                icon="trash"
                                icon:variant="outline"
                                wire:click="confirmDelete({{ $passkey['id'] }})"
                                class="text-red-500 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-950/50"
                            />
                        </div>
                    @empty
                        <div class="p-8 text-center">
                            <div class="mx-auto mb-4 flex size-14 items-center justify-center rounded-2xl bg-zinc-100 dark:bg-zinc-800">
                                <flux:icon.key class="size-7 text-zinc-400 dark:text-zinc-500" />
                            </div>
                            <p class="font-medium">{{ __('hata::settings.passkeys.empty_title') }}</p>
                            <flux:text class="mt-1">{{ __('hata::settings.passkeys.empty_description') }}</flux:text>
                        </div>
                    @endforelse
                </div>

                <x-hata::passkey-registration />
            </div>
        </section>
    @endif

    <flux:modal
        name="delete-passkey-modal"
        class="max-w-md md:min-w-md"
        @close="closeDeleteModal"
        wire:model="showDeleteModal"
    >
        <div class="space-y-6">
            <div class="space-y-2">
                <flux:heading size="lg">{{ __('hata::settings.passkeys.remove') }}</flux:heading>
                <flux:text>
                    {{ __('hata::settings.passkeys.remove_confirm', ['name' => $deletingPasskeyName]) }}
                </flux:text>
            </div>

            <div class="flex gap-3 justify-end">
                <flux:button
                    variant="outline"
                    wire:click="closeDeleteModal"
                >
                    {{ __('hata::common.actions.cancel') }}
                </flux:button>
                <flux:button
                    variant="danger"
                    wire:click="deletePasskey"
                >
                    {{ __('hata::settings.passkeys.remove') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>
</x-hata::admin.content>
