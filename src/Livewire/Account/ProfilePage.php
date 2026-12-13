<?php

namespace Hata\Livewire\Account;

use Flux\Flux;
use Hata\Concerns\ProfileValidationRules;
use Hata\Contracts\HataUser;
use Hata\Exceptions\FormCardFailed;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Form;
use Hata\Pages\AccountPage;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The account's Profile page (`/settings/profile`, `account.profile`): the signed-in user's name and e-mail address
 * (`ProfileValidationRules`), with the form cards registered under `profile` drawn in the card frame (top, the
 * section of the name and address, main, side), and under the form the delete-account card (`hata::settings.delete-user-form`).
 *
 * Save validates the form and the cards together (both sets of errors at once), then stores the user and the cards
 * in one transaction; a changed e-mail address clears `email_verified_at`. A card's failure rolls everything back and
 * is shown under its fields. Cost: the page's own requests only; filling reads the cards' values from the user
 * already loaded.
 *
 * A site replaces it with a subclass named in `hata.account.profile_page` (`HataServiceProvider::profilePageClass()`)
 * whose `form()` adds, removes or reorders fields (`[...parent::form(), Section::make(...)->schema([...])]`). Each
 * value field is named by an attribute of the user model: the form opens with the user's values and Save writes every
 * validated value to the user (`mutateFormDataBeforeSave()` changes them first). A subclass keeps `name` and `email`
 * unless it overrides `mutateFormDataBeforeSave()` to do without them. The key, slug, cluster and permission are
 * Hata's (final), so the page stays `account.profile` at `/settings/profile`.
 */
class ProfilePage extends AccountPage
{
    use ProfileValidationRules;

    final public function key(): string
    {
        return 'profile';
    }

    final public function slug(): string
    {
        return 'profile';
    }

    final public function cluster(): ?string
    {
        return parent::cluster();
    }

    final public function permission(): ?string
    {
        return null;
    }

    public function title(): string
    {
        return (string) __('hata::settings.nav.profile');
    }

    public function navigationIcon(): string
    {
        return 'user';
    }

    public function navigationSort(): int
    {
        return 10;
    }

    final public function formCardTarget(): string
    {
        return 'profile';
    }

    public function form(): array
    {
        return [
            Section::make('hata::settings.profile.section')
                ->schema([
                    TextInput::make('name')->label('hata::common.fields.name')->required()->rules(fn (): array => $this->nameRules()),
                    TextInput::make('email')->label('hata::common.fields.email')->email()->required()->rules(fn (): array => $this->emailRules((int) Auth::id())),
                ]),
        ];
    }

    public function mount(): void
    {
        $user = $this->user();

        $this->form->fill($user);
        $this->mountExtensions($user);
    }

    /**
     * Stores the name, the e-mail address and the cards, or shows why it could not.
     */
    public function save(): void
    {
        $user = $this->user();
        $data = $this->validateWithCards(fn (): array => $this->form->getState());

        if ($data === null) {
            // getState() told the browser when the form failed; a card's own errors are told here
            if (Form::stateTaken($this)) {
                $this->dispatch('record-form-invalid');
            }

            return;
        }

        try {
            DB::transaction(function () use ($user, $data): void {
                // the fields are declared in code, each named by an attribute of the user model
                $user->forceFill($this->mutateFormDataBeforeSave($data));

                if ($user->isDirty('email')) {
                    $user->email_verified_at = null;
                }

                $user->save();

                FormCardFailed::guard(fn () => $this->saveExtensions($user));
            });
        } catch (FormCardFailed $failure) {
            // The transaction rolled the row back; the signed-in user in memory still holds the unsaved values.
            $user->refresh();

            $this->showCardFailure($failure);

            return;
        }

        Flux::toast(variant: 'success', text: __('hata::settings.profile.saved'));
    }

    /**
     * The validated values before they are written to the user (Filament's name): `$data` is `getState()`'s, by field
     * name.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $data;
    }

    public function render(): View
    {
        return view('hata::admin.account.profile');
    }

    protected function formCardRecord(): Model
    {
        return $this->user();
    }

    /**
     * The signed-in user: the page's guard (`GuardsPage`) has made sure there is one.
     */
    private function user(): HataUser&Model
    {
        /** @var HataUser&Model $user */
        $user = Auth::user();

        return $user;
    }
}
