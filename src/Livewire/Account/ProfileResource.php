<?php

namespace Hata\Livewire\Account;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\Contracts\Container;
use Hata\Forms\Components\Field;
use Hata\Hata;
use Hata\Models\SignUp;
use Hata\Resources\Resource;
use Illuminate\Database\Eloquent\Model;

/**
 * The account's Profile page (`ProfilePage`) as a resource of the user model, so its form is a resource's form
 * (`ResourceForm`: relationship fields included) and its Save goes through `SaveRecord`, as every resource's does.
 * Never registered: no list, no admin pages, no menu item, no permission. The only action it allows is `edit` of the
 * signed-in user's own record; its form is the page's `form()`; before the save it clears `email_verified_at` when
 * the address changes.
 *
 * @internal
 */
final class ProfileResource extends Resource
{
    /**
     * @param  Closure(): list<Field|Container>  $form  the page's `form()`
     */
    public function __construct(private readonly Closure $form) {}

    public static function getModel(): string
    {
        return Hata::userModel();
    }

    public function key(): string
    {
        return 'account-profile';
    }

    /**
     * The form cards' target, as on the page.
     */
    public function target(): string
    {
        return 'profile';
    }

    public function form(): array
    {
        return ($this->form)();
    }

    public function table(): array
    {
        return [];
    }

    /**
     * Only `edit`, and only of the user's own record.
     */
    public function can(string $action, HataUser $user, ?Model $record = null): bool
    {
        return $action === 'edit' && $record !== null && $user instanceof Model && $record->is($user);
    }

    /**
     * A changed e-mail address is no longer verified; that the old one was stays known, so the account is not taken for one
     * that never confirmed any.
     *
     * @param  array<string, mixed>  $data
     */
    public function beforeSave(Model $record, array $data): void
    {
        if (array_key_exists('email', $data) && trim((string) $data['email']) !== (string) $record->getAttribute('email')) {
            if ($record instanceof HataUser && $record->hasConfirmedEmail()) {
                SignUp::confirmed($record);
            }

            $record->setAttribute('email_verified_at', null);
        }
    }
}
