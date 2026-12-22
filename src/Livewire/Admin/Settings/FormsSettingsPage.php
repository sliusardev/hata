<?php

namespace Hata\Livewire\Admin\Settings;

use Hata\Actions\Settings\UpdateSiteSettings;
use Hata\Console\Commands\PruneFormMessages;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Pages\SettingsPage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;

/**
 * The Forms tab of Site settings (`/admin/settings/forms`, `admin.pages.forms-settings`): whether old messages of the
 * public forms are deleted (`hata:forms-prune`), and after how many months. Off on a new site.
 *
 * Cost: one count, by index, for how many the next run would delete.
 */
final class FormsSettingsPage extends SettingsPage
{
    public function title(): string
    {
        return (string) __('hata::site_settings.forms.heading');
    }

    public function navigationIcon(): string
    {
        return 'inbox';
    }

    public function navigationSort(): int
    {
        return 55;
    }

    public function form(): array
    {
        return [
            Toggle::make('forms_prune')->label('hata::site_settings.forms.prune')->helperText('hata::site_settings.forms.prune_hint'),
            TextInput::make('forms_retention_months')
                ->label('hata::site_settings.forms.months')
                ->helperText('hata::site_settings.forms.months_hint')
                ->integer()
                ->rules(['exclude_unless:data.forms_prune,true', 'required_if:data.forms_prune,true', 'between:1,'.PruneFormMessages::MAX_MONTHS])
                ->visibleJs("\$get('forms_prune')"),
            Placeholder::make('forms_prune_count')->blade('hata::partials.admin.settings.forms-prune'),
        ];
    }

    protected function persist(array $changed): void
    {
        $actor = Auth::user();

        if (! $actor instanceof HataUser) {
            throw new AuthorizationException;
        }

        app(UpdateSiteSettings::class)->handle($actor, $changed);
    }
}
