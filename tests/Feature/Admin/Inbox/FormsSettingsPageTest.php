<?php

use App\Models\User;
use Hata\Livewire\Admin\Settings\FormsSettingsPage;
use Hata\Models\InboxMessage;
use Hata\Models\Setting;
use Livewire\Livewire;

beforeEach(function () {
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withRole('admin')->create());
});

it('is in Site settings, off on a new site', function () {
    $this->get('/admin/settings/forms')->assertOk()->assertSee('cron');

    Livewire::test(FormsSettingsPage::class)->assertSet('data.forms_prune', false)->assertSet('data.forms_retention_months', 12);
});

it('needs settings.edit', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'forms.edit', 'form-messages.delete'])->create());

    $this->get('/admin/settings/forms')->assertForbidden();
});

it('stores the switch and the months', function () {
    Livewire::test(FormsSettingsPage::class)->set('data.forms_prune', true)->set('data.forms_retention_months', 6)->call('save')->assertHasNoErrors();

    expect(Setting::query()->pluck('value', 'key')->only(['forms_prune', 'forms_retention_months'])->all())->toEqual(['forms_prune' => '1', 'forms_retention_months' => '6'])
        ->and(config('hata.forms.prune'))->toBeTrue()->and(config('hata.forms.retention_months'))->toBe(6);
});

it('needs 1 to 120 months, only when on', function (mixed $months) {
    Livewire::test(FormsSettingsPage::class)->set('data.forms_prune', true)->set('data.forms_retention_months', $months)->call('save')->assertHasErrors('data.forms_retention_months');
    Livewire::test(FormsSettingsPage::class)->set('data.forms_prune', false)->set('data.forms_retention_months', $months)->call('save')->assertHasNoErrors();

    expect(config('hata.forms.retention_months'))->toBe(12);
})->with([0, 121, '', '1.5']);

it('shows how many the next run would delete', function () {
    InboxMessage::factory()->count(3)->create(['created_at' => now()->subMonths(13)]);
    InboxMessage::factory()->create(['created_at' => now()->subMonths(11)]);

    Livewire::test(FormsSettingsPage::class)->assertSee(trans_choice('hata::site_settings.forms.would_delete', 3, ['months' => 12]));
    config(['hata.forms.prune' => true]);
    Livewire::test(FormsSettingsPage::class)->assertSee(trans_choice('hata::site_settings.forms.will_delete', 3, ['months' => 12]));
});
