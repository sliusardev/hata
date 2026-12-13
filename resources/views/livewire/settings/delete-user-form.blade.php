<?php

use Livewire\Component;

new class extends Component {}; ?>

{{-- The danger zone under the account's Profile form: deleting the account, confirmed with the password in delete-user-modal. --}}
<section class="rounded-xl border border-red-200 bg-white p-5 shadow-xs dark:border-red-400/30 dark:bg-zinc-900/40" data-test="delete-account">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="flex min-w-0 items-start gap-4">
            <div class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-red-50 text-red-600 dark:bg-red-400/10 dark:text-red-400">
                <flux:icon name="exclamation-triangle" variant="outline" class="size-5" />
            </div>
            <div class="min-w-0">
                <flux:heading level="2">{{ __('hata::settings.delete_account.heading') }}</flux:heading>
                <flux:text class="mt-1">{{ __('hata::settings.delete_account.description') }}</flux:text>
            </div>
        </div>

        <flux:modal.trigger name="confirm-user-deletion">
            <flux:button variant="danger" data-test="delete-user-button">
                {{ __('hata::settings.delete_account.button') }}
            </flux:button>
        </flux:modal.trigger>
    </div>

    <livewire:hata::settings.delete-user-modal />
</section>
