<?php

use Hata\Actions\Users\DeleteOwnAccount;
use Hata\Concerns\PasswordValidationRules;
use Hata\Exceptions\ProtectedActionException;
use Hata\Livewire\Actions\Logout;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

new class extends Component {
    use PasswordValidationRules;

    public string $password = '';

    /**
     * Deletes the signed-in user's account and signs them out, or says in the dialog why it stays.
     */
    public function deleteUser(DeleteOwnAccount $delete, Logout $logout): void
    {
        $this->validate([
            'password' => $this->currentPasswordRules(),
        ]);

        try {
            $delete->handle(Auth::user());
        } catch (ProtectedActionException $exception) {
            $this->addError('password', $exception->getMessage());

            return;
        }

        $logout();

        $this->redirect('/', navigate: true);
    }
}; ?>

<flux:modal name="confirm-user-deletion" :show="$errors->isNotEmpty()" focusable class="max-w-lg">
    <form method="POST" wire:submit="deleteUser" class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('hata::settings.delete_account.confirm_title') }}</flux:heading>

            <flux:subheading>
                {{ __('hata::settings.delete_account.confirm_description') }}
            </flux:subheading>
        </div>

        <flux:input wire:model="password" :label="__('hata::common.fields.password')" type="password" viewable />

        <div class="flex justify-end space-x-2 rtl:space-x-reverse">
            <flux:modal.close>
                <flux:button variant="filled">{{ __('hata::common.actions.cancel') }}</flux:button>
            </flux:modal.close>

            <flux:button variant="danger" type="submit" data-test="confirm-delete-user-button">
                {{ __('hata::settings.delete_account.button') }}
            </flux:button>
        </div>
    </form>
</flux:modal>
