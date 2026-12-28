<?php

use App\Models\User;
use Hata\Models\HeldMail;
use Hata\Models\SignUp;
use Hata\Security\MailPause;
use Hata\Security\SecurityEventType;
use Hata\Security\SecurityLog;
use Illuminate\Auth\Notifications\ResetPassword;

beforeEach(function () {
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withRole('super-admin')->create());
});

it('pauses the mail, shows the bar on every screen, and resumes it', function () {
    foreach ([MailPause::OTHER, ResetPassword::class] as $kind) {
        HeldMail::query()->create(['kind' => $kind, 'recipients' => ['olena@example.com'], 'subject' => 'Hello', 'message' => 'x', 'mailer' => 'array']);
    }

    $page = visit('/admin/site-security/state')->assertNoJavaScriptErrors()->assertMissing('[data-test="mail-paused-bar"]');
    $page->click('[data-test="header-action-pauseMail"]')->assertSee(__('hata::security.pause.heading'))
        ->click('[data-test="action-modal-submit"]')
        ->assertVisible('[data-test="mail-paused-bar"]');
    expect(app(MailPause::class)->isOnNow())->toBeTrue();

    $page->navigate('/admin/site-security/blocked')->assertVisible('[data-test="mail-paused-bar"]')
        ->click(__('hata::security.bar.link'))
        ->click('[data-test="header-action-resumeMail"]')->assertSee(__('hata::security.resume.heading'))
        ->click(__('hata::security.mail.kinds.reset'))
        ->click('[data-test="action-modal-submit"]')
        ->assertSee(__('hata::security.state.sending'))->assertMissing('[data-test="mail-paused-bar"]')->assertNoJavaScriptErrors();

    expect(HeldMail::query()->pluck('kind')->all())->toBe([MailPause::OTHER]);
});

it('goes on with the clean-up by itself', function () {
    foreach (range(1, 3) as $i) {
        SignUp::query()->create(['user_id' => User::factory()->unverified()->create()->id, 'ip' => '203.0.113.7', 'must_confirm' => true]);
    }

    visit('/admin/site-security/sign-ups')->click(__('hata::security.sign_ups.clean_up.action'))
        ->click('[data-test="action-modal-submit"]')
        ->assertSee(trans_choice('hata::security.sign_ups.clean_up.deleted', 3))->assertNoJavaScriptErrors();

    expect(SignUp::query()->count())->toBe(0);
});

it('keeps the row actions within reach on a phone', function () {
    app(SecurityLog::class)->count(SecurityEventType::SignUpLimit, '2001:db8:1:1::5');
    SignUp::query()->create(['user_id' => User::factory()->unverified()->create(['email' => 'a-rather-long-mailbox@mail.example.com'])->id, 'ip' => '2001:db8:1:1::/64', 'must_confirm' => true]);

    foreach (['events', 'sign-ups'] as $tab) {
        $page = visit("/admin/site-security/{$tab}")->on()->mobile()->assertSee('2001:db8:1:1::/64');
        expect($page->script("(() => { const buttons = [...document.querySelectorAll('tbody button')].map((button) => button.getBoundingClientRect()).filter((box) => box.width > 0); return buttons.length > 0 && buttons.every((box) => box.right <= innerWidth); })()"))->toBeTrue();
    }
});
