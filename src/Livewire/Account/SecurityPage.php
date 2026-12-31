<?php

namespace Hata\Livewire\Account;

use Hata\Concerns\PasswordValidationRules;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\TextInput;
use Hata\Notifications\Notification;
use Hata\Pages\AccountPage;
use Hata\Security\Impersonation;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Passkeys\Actions\DeletePasskey;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

/**
 * The account's Security page (`/settings/security`, `account.security`, behind `password.confirm`): the password
 * change as the page's form (the current password, the new one typed twice, Fortify's rules through
 * `PasswordValidationRules`; the fields are emptied after a failed validation and after a success), then, when
 * Fortify has them on, the two-factor authentication card (the setup modal and the recovery codes are their own
 * components, `hata::settings.two-factor-setup-modal` and `hata::settings.two-factor.recovery-codes`) and the
 * passkeys card. The passkey well-known endpoints point here.
 *
 * Cost: the page's own requests only; with passkeys on, one query for the user's passkeys.
 */
final class SecurityPage extends AccountPage
{
    use PasswordValidationRules;

    public bool $canManageTwoFactor = false;

    public bool $twoFactorEnabled = false;

    public bool $requiresConfirmation = false;

    #[Locked]
    public bool $canManagePasskeys = false;

    /**
     * @var list<array{id: int, name: string, authenticator: string|null, created_at_diff: string, last_used_at_diff: string|null}>
     */
    #[Locked]
    public array $passkeys = [];

    public bool $showDeleteModal = false;

    #[Locked]
    public ?int $deletingPasskeyId = null;

    #[Locked]
    public string $deletingPasskeyName = '';

    public function key(): string
    {
        return 'security';
    }

    public function title(): string
    {
        return (string) __('hata::settings.nav.security');
    }

    public function navigationIcon(): string
    {
        return 'shield-check';
    }

    public function navigationSort(): int
    {
        return 30;
    }

    public function routeMiddleware(): array
    {
        return ['password.confirm'];
    }

    public function form(): array
    {
        return [
            Section::make('hata::settings.security.password_heading')
                ->description('hata::settings.security.password_description')
                ->schema([
                    TextInput::make('current_password')->label('hata::common.fields.current_password')->password()->autocomplete('current-password')->revealable()->required()->rules(fn (): array => $this->currentPasswordRules()),
                    TextInput::make('password')->label('hata::common.fields.new_password')->password()->revealable()->confirmed()->required()->rules(fn (): array => $this->passwordRules()),
                ]),
        ];
    }

    /**
     * Not for who is signed in as this user; asked on every request of the page.
     */
    public function boot(Impersonation $impersonation): void
    {
        $impersonation->refuse();
    }

    public function mount(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        $user = Auth::user();

        $this->canManageTwoFactor = Features::canManageTwoFactorAuthentication();

        if ($this->canManageTwoFactor) {
            if (Fortify::confirmsTwoFactorAuthentication() && is_null($user->two_factor_confirmed_at)) {
                $disableTwoFactorAuthentication($user);
            }

            $this->twoFactorEnabled = $user->hasEnabledTwoFactorAuthentication();
            $this->requiresConfirmation = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
        }

        $this->canManagePasskeys = Features::canManagePasskeys();

        if ($this->canManagePasskeys) {
            $this->loadPasskeys();
        }
    }

    /**
     * Changes the signed-in user's password; the fields are emptied whether it passed or not.
     */
    public function save(): void
    {
        try {
            $data = $this->form->getState();
        } catch (ValidationException $exception) {
            $this->clearPasswords();

            throw $exception;
        }

        Auth::user()->update(['password' => $data['password']]);

        $this->clearPasswords();

        Notification::make()->title(__('hata::settings.security.password_updated'))->success()->send();
    }

    /**
     * Loads the user's passkeys.
     */
    public function loadPasskeys(): void
    {
        $this->passkeys = array_values(Auth::user()->passkeys()
            ->select(['id', 'name', 'credential', 'created_at', 'last_used_at'])
            ->latest()
            ->get()
            ->map(fn ($passkey): array => [
                'id' => $passkey->id,
                'name' => $passkey->name,
                'authenticator' => $passkey->authenticator,
                'created_at_diff' => $passkey->created_at->diffForHumans(),
                'last_used_at_diff' => $passkey->last_used_at?->diffForHumans(),
            ])
            ->all());
    }

    /**
     * Opens the confirmation of a passkey's removal.
     */
    public function confirmDelete(int $passkeyId): void
    {
        $passkey = Auth::user()->passkeys()->findOrFail($passkeyId);

        $this->deletingPasskeyId = $passkey->id;
        $this->deletingPasskeyName = $passkey->name;
        $this->showDeleteModal = true;
    }

    /**
     * Removes the passkey being confirmed.
     */
    public function deletePasskey(DeletePasskey $deletePasskey): void
    {
        if (! $this->deletingPasskeyId) {
            return;
        }

        $passkey = Auth::user()->passkeys()->findOrFail($this->deletingPasskeyId);

        $deletePasskey(Auth::user(), $passkey);

        $this->closeDeleteModal();
        $this->loadPasskeys();
    }

    public function closeDeleteModal(): void
    {
        $this->showDeleteModal = false;
        $this->deletingPasskeyId = null;
        $this->deletingPasskeyName = '';
    }

    #[On('two-factor-enabled')]
    public function onTwoFactorEnabled(): void
    {
        $this->twoFactorEnabled = true;
    }

    /**
     * Turns two-factor authentication off for the signed-in user.
     */
    public function disable(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        $disableTwoFactorAuthentication(Auth::user());

        $this->twoFactorEnabled = false;
    }

    public function render(): View
    {
        return view('hata::admin.account.security');
    }

    private function clearPasswords(): void
    {
        $this->data['current_password'] = '';
        $this->data['password'] = '';
        $this->data['password_confirmation'] = '';
    }
}
