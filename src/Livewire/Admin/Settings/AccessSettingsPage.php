<?php

namespace Hata\Livewire\Admin\Settings;

use Hata\Actions\Settings\UpdateSiteSettings;
use Hata\Console\Commands\PruneUnconfirmedUsers;
use Hata\Contracts\HataUser;
use Hata\Enums\SystemRole;
use Hata\Exceptions\ProtectedActionException;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Models\Role;
use Hata\Pages\SettingsPage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * The Access tab of Site settings (`/admin/settings/access`, `admin.pages.access-settings`): public registration,
 * whether new users confirm their email and when an account that did not is deleted, and the role of new users. A
 * warning shows while sign-up is open to unconfirmed addresses. The role is any role but super-admin; the roles the actor cannot assign (rule 5) are
 * disabled, and `UpdateSiteSettings` refuses them again. A warning shows, without a request, while the chosen role
 * opens the admin panel.
 *
 * Cost: on the page's own requests, one query for the roles with their permissions (the options, which the actor may
 * assign, and which open the admin).
 */
final class AccessSettingsPage extends SettingsPage
{
    public function title(): string
    {
        return (string) __('hata::site_settings.access.heading');
    }

    public function navigationIcon(): string
    {
        return 'lock-closed';
    }

    public function navigationSort(): int
    {
        return 40;
    }

    public function form(): array
    {
        $user = Auth::user();
        $roles = Role::query()
            ->with('permissions')
            ->where('name', '!=', SystemRole::SuperAdmin->value)
            ->orderByDesc('is_system')
            ->orderBy('id')
            ->get();
        $options = [];
        $unassignable = [];
        $openAdmin = [];

        foreach ($roles as $role) {
            $assignable = $user instanceof HataUser && $user->can('assign', $role);
            $options[$role->name] = $role->displayName().($assignable ? '' : ' — '.__('hata::site_settings.access.role_unavailable'));

            if (! $assignable) {
                $unassignable[] = $role->name;
            }

            if ($role->hasPermissionTo('admin.access')) {
                $openAdmin[] = $role->name;
            }
        }

        return [
            Toggle::make('registration_enabled')->label('hata::site_settings.access.registration')->helperText('hata::site_settings.access.registration_description'),
            Toggle::make('registration_confirms_email')->label('hata::site_settings.access.confirms_email')->helperText('hata::site_settings.access.confirms_email_description'),
            Placeholder::make('unconfirmed_sign_up')
                ->blade('hata::partials.admin.settings.open-sign-up-warning')
                ->visibleJs("\$get('registration_enabled') && ! \$get('registration_confirms_email')"),
            TextInput::make('security_unconfirmed_days')
                ->label('hata::site_settings.access.unconfirmed_days')
                ->helperText('hata::site_settings.access.unconfirmed_days_description')
                ->integer()
                ->rules(['exclude_unless:data.registration_confirms_email,true', 'required_if:data.registration_confirms_email,true', 'between:0,'.PruneUnconfirmedUsers::MAX_DAYS])
                ->visibleJs("\$get('registration_confirms_email')"),
            Select::make('default_role')
                ->label('hata::site_settings.access.default_role')
                ->helperText('hata::site_settings.access.default_role_description')
                ->placeholder('hata::site_settings.access.no_role')
                ->options($options)
                ->disableOptionWhen(fn (string $value): bool => in_array($value, $unassignable, true), 'hata::site_settings.messages.role_unavailable'),
            Placeholder::make('default_role_opens_admin')
                ->blade('hata::partials.admin.settings.admin-access-warning')
                ->visibleJs(json_encode($openAdmin, JSON_THROW_ON_ERROR).".includes(\$get('default_role'))"),
        ];
    }

    protected function persist(array $changed): void
    {
        $actor = Auth::user();

        if (! $actor instanceof HataUser) {
            throw new AuthorizationException;
        }

        try {
            app(UpdateSiteSettings::class)->handle($actor, $changed);
        } catch (ProtectedActionException $exception) {
            throw ValidationException::withMessages(['data.default_role' => $exception->getMessage()]);
        }
    }
}
