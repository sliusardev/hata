<?php

namespace Hata\Livewire\Account;

use Hata\Actions\Resources\SaveRecord;
use Hata\Concerns\PasswordValidationRules;
use Hata\Concerns\ProfileValidationRules;
use Hata\Contracts\HataUser;
use Hata\Exceptions\FormCardFailed;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Form;
use Hata\Notifications\Notification;
use Hata\Pages\AccountPage;
use Hata\Resources\ResourceForm;
use Hata\Security\ConfirmationLetter;
use Hata\Security\GuestLimits;
use Hata\Support\Admin\Forms\FormContext;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Locked;

/**
 * The account's Profile page (`/settings/profile`, `account.profile`): the signed-in user's name and e-mail address
 * (`ProfileValidationRules`), with the form cards registered under `profile` drawn in the card frame (top, the
 * section of the name and address, main, side), and under the form the delete-account card
 * (`hata::settings.delete-user-form`).
 *
 * The form is a resource's form of the user model (`ProfileResource`, never registered, which allows only `edit` of
 * the signed-in user's own record), so Save goes through `SaveRecord` as a resource's does: the declared fields are
 * validated and written to the user, a relationship field (`CheckboxList::relationship()`, `Select::relationship()`,
 * `saveRelationshipsUsing()`) saves its related records, and the cards are saved in the same transaction. A changed
 * e-mail address clears `email_verified_at` and needs the current password (`emailErrors()`, whatever fields a
 * subclass declares), since a password reset goes to that address. The cards are validated first: their errors and the form's are shown
 * together and nothing is stored; a card's failure rolls everything back and is shown under its fields. Cost: the
 * page's own requests only; one validation and the save's queries per Save.
 *
 * A site replaces it with a subclass named in `hata.account.profile_page` (`HataServiceProvider::profilePageClass()`)
 * whose `form()` adds, removes or reorders fields (`[...parent::form(), Section::make(...)->schema([...])]`), with
 * what a resource's form of the user model takes, except a relationship `Repeater` (`HasManyRepeater`, refused when
 * the form is built: the page neither draws nor saves its rows): each field is named by an attribute of the user
 * model, or by a relation for a relationship field. A field's label is `hata_pages.profile.fields.<name>` unless it sets one. The
 * key, slug, cluster and permission are Hata's (final), so the page stays `account.profile` at `/settings/profile`.
 */
class ProfilePage extends AccountPage
{
    use PasswordValidationRules;
    use ProfileValidationRules;

    /**
     * The stored address, which the browser compares the typed one with to show the current password.
     */
    #[Locked]
    public string $savedEmail = '';

    /**
     * The profile resource of this request (`profileResource()`); not public, never in the state.
     */
    private ?ProfileResource $profileResource = null;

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
                    TextInput::make('name')->label('hata::common.fields.name')->autocomplete('name')->required()->rules(fn (): array => $this->nameRules()),
                    TextInput::make('email')->label('hata::common.fields.email')->email()->autocomplete('email')->required()->rules(fn (): array => $this->emailRules((int) Auth::id())),
                    TextInput::make('current_password')
                        ->label('hata::common.fields.current_password')
                        ->helperText('hata::settings.profile.email_password')
                        ->password()
                        ->autocomplete('current-password')
                        ->revealable()
                        ->dehydrated(false)
                        ->visibleJs("\$get('email').trim() !== \$wire.savedEmail"),
                ]),
        ];
    }

    public function mount(): void
    {
        $user = $this->user();

        $this->form->fill($user);
        $this->savedEmail = (string) $user->getAttribute('email');
        $this->mountExtensions($user);
    }

    /**
     * Stores the user and the cards through `SaveRecord` (one transaction), or shows why it could not: the form's and
     * the cards' errors together (nothing stored), or a card's failure (rolled back, the user read again).
     */
    public function save(): void
    {
        $user = $this->user();

        // Each save reports what is wrong now: errors of an earlier attempt that were fixed go away.
        $this->resetErrorBag();
        // a block of an unknown kind is saved only as it was stored (`HasRows::$keptRows`)
        $this->data = $this->form->withKeptRows($this->data, $this->keptRows);

        $otherErrors = [...$this->emailErrors($user), ...$this->extensionErrors()];

        if ($otherErrors !== []) {
            $this->showErrors([...$this->formErrors($user), ...$otherErrors]);

            return;
        }

        try {
            app(SaveRecord::class)->handle($user, $this->profileResource(), $user, $this->data, fn (Model $saved) => $this->saveExtensions($saved));
        } catch (ValidationException $exception) {
            $this->showErrors($exception->errors());

            return;
        } catch (FormCardFailed $failure) {
            // The transaction rolled the row back; the signed-in user in memory still holds the unsaved values.
            $user->refresh();

            $this->showCardFailure($failure);
            $this->dispatch('record-form-invalid');

            return;
        }

        $this->data['current_password'] = '';
        $addressChanged = $this->savedEmail !== (string) $user->getAttribute('email');
        $this->savedEmail = (string) $user->getAttribute('email');

        if ($addressChanged && ! $user->hasVerifiedEmail()) {
            $this->askToConfirm($user);

            return;
        }

        // getState() was not called (SaveRecord validates), so the browser is told here that the form is saved.
        $this->dispatch('record-saved', title: null);

        Notification::make()->title(__('hata::settings.profile.saved'))->success()->send();
    }

    public function render(): View
    {
        return view('hata::admin.account.profile');
    }

    /**
     * Who signed up themselves confirms the new address too, and waits on the notice page; over the limit of letters it
     * offers to ask again later.
     */
    private function askToConfirm(HataUser $user): void
    {
        if (app(GuestLimits::class)->confirmation(request(), $user) === null) {
            app(ConfirmationLetter::class)->send($user);
        }

        $this->redirectRoute('verification.notice');
    }

    protected function formCardRecord(): Model
    {
        return $this->user();
    }

    /**
     * The form is the profile resource's (`ResourceForm`, so relationship fields apply), labelled as a page's:
     * `hata_pages.profile.fields.<name>` unless a field sets its own.
     */
    protected function makeForm(): ResourceForm
    {
        $form = ResourceForm::for($this->profileResource());
        $form->labelsUsing(...$this->formLabels());

        if ($form->inlineChildren() !== []) {
            throw new InvalidArgumentException('The profile page ['.static::class.'] declares a relationship Repeater (HasManyRepeater): the profile page neither draws nor saves its rows. Use a CheckboxList or Select relationship() instead.');
        }

        self::ensurePlaceholdersShowSomething($form);

        return $form;
    }

    /**
     * What the form's fields and cards are told: the target `profile`, the signed-in user, not a create form, and the
     * profile resource (a relationship field reads its model from it).
     */
    protected function formContext(): FormContext
    {
        return new FormContext('profile', null, $this->user(), false, $this->profileResource());
    }

    /**
     * The record the form's fields are told about (a relationship field's choices, `disabled()` closures): the user.
     */
    protected function formRecord(): Model
    {
        return $this->user();
    }

    /**
     * The profile as a resource of the user model, made once per request.
     */
    protected function profileResource(): ProfileResource
    {
        return $this->profileResource ??= new ProfileResource(fn (): array => $this->form());
    }

    /**
     * What is wrong with the current password while the address changes, under its field, or under the address where a
     * subclass's form has no such field.
     *
     * @return array<string, list<string>>
     */
    private function emailErrors(Model $user): array
    {
        $email = $this->data['email'] ?? null;

        if (! array_key_exists('email', $this->data) || (is_string($email) && trim($email) === (string) $user->getAttribute('email'))) {
            return [];
        }

        /** @var list<string> $errors */
        $errors = Validator::make(
            ['password' => $this->data['current_password'] ?? null],
            ['password' => ['bail', ...$this->currentPasswordRules()]],
            [],
            ['password' => (string) __('hata::common.fields.current_password')],
        )->errors()->get('password');

        $asked = array_filter($this->form->valueFields(), fn (Field $field): bool => $field->name === 'current_password') !== [];

        return $errors === [] ? [] : [Form::STATE_PATH.'.'.($asked ? 'current_password' : 'email') => $errors];
    }

    /**
     * The form's errors without writing (the cards failed, so the save is not tried).
     *
     * @return array<string, list<string>>
     */
    private function formErrors(Model $user): array
    {
        $form = $this->form;

        /** @var array<string, list<string>> */
        return Validator::make([Form::STATE_PATH => $this->data], $form->rules($user, $this->formContext()), [], $form->attributeLabels($this->data))->errors()->toArray();
    }

    /**
     * Puts errors on the form's fields and the cards' and tells the browser to scroll to the first.
     *
     * @param  array<string, array<int, string>>  $errors
     */
    private function showErrors(array $errors): void
    {
        foreach ($errors as $key => $messages) {
            foreach ($messages as $message) {
                $this->addError($key, $message);
            }
        }

        // the exception was caught: a round is counted here, so a closed flyout or folded card opens on the same error again
        $this->formErrorRound++;
        $this->dispatch('record-form-invalid');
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
