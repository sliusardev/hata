<?php

use App\Models\User;
use Hata\Hata;
use Hata\Models\InboxForm;
use Hata\Models\InboxMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

function formsOff(): void
{
    Hata::features()->switch(['forms' => false]);
}

it('is on until somebody switches it off', function () {
    expect(Hata::features()->active('forms'))->toBeTrue()
        ->and(Hata::features()->find('forms')?->category)->toBe('site');
});

it('gives no address while forms are off, asking and logging nothing', function () {
    InboxForm::factory()->create(['key' => 'contact']);
    formsOff();
    Log::spy();
    DB::enableQueryLog();

    expect(hata_form_url('contact'))->toBe('')
        ->and(DB::getQueryLog())->toBe([]);
    Log::shouldNotHaveReceived('warning');
});

it('answers as a form that is switched off and stores nothing', function () {
    $form = InboxForm::factory()->create();
    formsOff();

    $this->postJson("/f/{$form->code}", ['name' => 'Ann'])->assertStatus(410)->assertExactJson(['ok' => false, 'error' => 'inactive']);
    $this->post("/f/{$form->code}", ['name' => 'Ann'])->assertStatus(410);

    expect(InboxMessage::query()->count())->toBe(0);

    Hata::features()->switch(['forms' => true]);
    $this->postJson("/f/{$form->code}", ['name' => 'Ann'])->assertOk();
});

it('says so on the forms\' pages of the admin, which stay open', function () {
    seedRolesAndPermissions();
    $form = InboxForm::factory()->create();
    InboxMessage::factory()->create(['form_id' => $form->id]);
    $this->actingAs(User::factory()->withRole('admin')->create());
    $pages = [
        route('admin.forms.index'),
        route('admin.forms.edit', $form),
        route('admin.form-messages.index'),
        route('admin.form-channels.index'),
    ];
    $heading = __('hata::features.forms.off_heading');

    foreach ($pages as $page) {
        $this->get($page)->assertOk()->assertDontSee($heading);
    }

    formsOff();

    foreach ($pages as $page) {
        $this->get($page)->assertOk()->assertSee($heading)->assertSee(route('admin.pages.features'), false);
    }
});

it('leaves out the link for who may not see the features', function () {
    seedRolesAndPermissions();
    formsOff();

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'forms.view'])->create())
        ->get(route('admin.forms.index'))
        ->assertOk()
        ->assertSee(__('hata::features.forms.off_heading'))
        ->assertDontSee(route('admin.pages.features'), false);
});
