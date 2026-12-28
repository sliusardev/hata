<?php

use App\Models\User;
use Hata\Livewire\Admin\Security\BlockedAddressesPage;
use Hata\Livewire\Admin\Security\SecurityEventsPage;
use Hata\Livewire\Admin\Security\SecurityStatePage;
use Hata\Livewire\Admin\Security\SecurityStatsWidget;
use Hata\Livewire\Admin\Security\SignUpsPage;
use Hata\Models\BlockedAddress;
use Hata\Models\ChannelConnection;
use Hata\Models\HeldMail;
use Hata\Models\Role;
use Hata\Models\SecurityEvent;
use Hata\Models\SignUp;
use Hata\Security\Blocklist;
use Hata\Security\MailPause;
use Hata\Security\SecurityEventType;
use Hata\Security\SecurityLog;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    seedRolesAndPermissions();
    $this->manager = User::factory()->withPermissions(['admin.access', 'security.view', 'security.manage'])->create(['name' => 'Olena Manager']);
    $this->viewer = User::factory()->withPermissions(['admin.access', 'security.view'])->create();
    $this->actingAs($this->manager);
});

const SECURITY_PAGES = ['security-state', 'security-events', 'blocked-addresses', 'sign-ups'];

function heldLetter(string $kind = MailPause::OTHER, array $attributes = []): HeldMail
{
    return HeldMail::query()->create(['kind' => $kind, 'recipients' => ['olena@example.com'], 'subject' => 'Hello', 'message' => 'x', 'mailer' => 'array', ...$attributes]);
}

function neverConfirmed(string $email, array $signUp = []): SignUp
{
    $user = User::factory()->unverified()->create(['email' => $email]);

    return tap((new SignUp)->forceFill(['user_id' => $user->id, 'ip' => '203.0.113.7', 'must_confirm' => true, ...$signUp]))->save();
}

describe('who may', function () {
    it('open the pages', function () {
        foreach (SECURITY_PAGES as $page) {
            $this->get(route("admin.pages.{$page}"))->assertOk();
        }

        $this->flushSession()->actingAs($this->viewer);
        foreach (SECURITY_PAGES as $page) {
            $this->get(route("admin.pages.{$page}"))->assertOk();
        }

        $this->flushSession()->actingAs(User::factory()->withRole('admin')->create());
        foreach (SECURITY_PAGES as $page) {
            $this->get(route("admin.pages.{$page}"))->assertForbidden();
        }
    });

    it('is a permission no role has by itself', function () {
        expect(Role::query()->where('name', 'admin')->sole()->hasPermissionTo('settings.edit'))->toBeTrue()
            ->and(Role::query()->get()->filter(fn (Role $role): bool => $role->permissions->pluck('name')->intersect(['security.view', 'security.manage'])->isNotEmpty())->pluck('name')->all())->toBe([]);
    });

    it('only look with security.view', function () {
        app(SecurityLog::class)->count(SecurityEventType::Bot, '203.0.113.7');
        $event = SecurityEvent::query()->sole();
        $signUp = neverConfirmed('bot@example.com');
        $block = app(Blocklist::class)->add('198.51.100.7', null, null, null);
        heldLetter(attributes: ['failed_at' => now()]);
        $this->actingAs($this->viewer);

        Livewire::test(SecurityStatePage::class)->assertDontSeeHtml('data-test="save-page"')->assertActionHidden('pauseMail')
            ->call('mountAction', 'pauseMail', [], ['placement' => 'header'])->assertForbidden();
        Livewire::test(SecurityStatePage::class)->set('data.registration_enabled', true)->call('save')->assertForbidden();
        Livewire::test(SecurityEventsPage::class)->assertActionHidden('block', record: $event);
        Livewire::test(BlockedAddressesPage::class)->assertActionHidden('block')->assertActionHidden('unblock', record: $block);
        Livewire::test(SignUpsPage::class)->assertActionHidden('block', record: $signUp)->assertActionHidden('cleanUp', placement: 'toolbar');
        Livewire::test(SignUpsPage::class)->call('cleanUpNext')->assertForbidden();

        expect(app(MailPause::class)->isOn())->toBeFalse();
    });
});

describe('the state', function () {
    it('pauses the mail, and every screen says so at once', function () {
        Livewire::test(SecurityStatePage::class)->callAction('pauseMail')->assertRedirect(route('admin.pages.security-state'));

        expect(app(MailPause::class)->state()['by'])->toBe($this->manager->id);
        $this->get(route('admin.pages.security-state'))->assertSee(__('hata::security.state.paused'))->assertSee('Olena Manager')->assertSeeHtml('data-test="mail-paused-bar"');
        $this->get(route('admin.dashboard'))->assertSeeHtml('data-test="mail-paused-bar"');

        $this->flushSession()->actingAs($this->viewer)->get(route('admin.dashboard'))->assertDontSeeHtml('data-test="mail-paused-bar"');
    });

    it('draws the bar with no query of its own', function () {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('admin.pages.blocked-addresses'))->assertOk();

            return count(DB::getQueryLog());
        };
        $count();
        $without = $count();
        app(MailPause::class)->on($this->manager);
        app(SiteSettings::class)->stored();

        expect($count())->toBe($without);
    });

    it('sends everything on resuming unless a kind is chosen', function () {
        app(MailPause::class)->on($this->manager);
        heldLetter();
        heldLetter(ResetPassword::class);

        Livewire::test(SecurityStatePage::class)->mountAction('resumeMail')->assertActionDataSet(['delete' => []])
            ->assertSee(__('hata::security.mail.kinds.reset'))
            ->callMountedAction()->assertRedirect();

        expect(app(MailPause::class)->isOn())->toBeFalse()->and(HeldMail::query()->count())->toBe(2);
    });

    it('deletes the kinds chosen on resuming, and no other', function () {
        app(MailPause::class)->on($this->manager);
        heldLetter();
        heldLetter(ResetPassword::class);

        Livewire::test(SecurityStatePage::class)->callAction('resumeMail', ['delete' => ['nonsense']])->assertHasActionErrors(['delete.0']);
        expect(app(MailPause::class)->isOn())->toBeTrue();

        Livewire::test(SecurityStatePage::class)->callAction('resumeMail', ['delete' => [ResetPassword::class]])->assertHasNoActionErrors();
        expect(HeldMail::query()->pluck('kind')->all())->toBe([MailPause::OTHER]);
    });

    it('tries the failed letters again, or deletes them', function () {
        heldLetter(attributes: ['failed_at' => now(), 'attempts' => 6, 'error' => 'hata::inbox.errors.mail']);
        heldLetter(ResetPassword::class);

        Livewire::test(SecurityStatePage::class)->assertSeeHtml('data-test="failed-letters"')->callAction('retryFailed');
        $letter = HeldMail::query()->where('kind', MailPause::OTHER)->sole();
        expect($letter->failed_at)->toBeNull()->and($letter->attempts)->toBe(0)->and($letter->error)->toBeNull()->and(app(MailPause::class)->failed())->toBe([]);

        $letter->update(['failed_at' => now()]);
        Livewire::test(SecurityStatePage::class)->callAction('deleteFailed');
        expect(HeldMail::query()->pluck('kind')->all())->toBe([ResetPassword::class]);

        Livewire::test(SecurityStatePage::class)->assertDontSeeHtml('data-test="failed-letters"');
    });

    it('keeps the limits and the channels of the notice', function () {
        $channel = ChannelConnection::factory()->create(['name' => 'Owners']);

        Livewire::test(SecurityStatePage::class)->assertSee('Owners')->assertSee(__('hata::security.state.email_waits'))
            ->set('data.security_sign_ups_per_hour', 12)->set('data.security_mails_per_minute', 90)
            ->set('data.security_notice_channels', [(string) $channel->id])->set('data.registration_enabled', false)
            ->call('save')->assertHasNoErrors();

        expect(config('hata.security.sign_ups_per_hour'))->toBe(12)->and(config('hata.security.mails_per_minute'))->toBe(90)
            ->and(config('hata.panel.registration_enabled'))->toBeFalse()
            ->and(app(SiteSettings::class)->value('security_notice_channels'))->toBe([(string) $channel->id])
            // what was not touched still follows the config
            ->and(app(SiteSettings::class)->has('security_resets_per_hour'))->toBeFalse();

        $channel->delete();
        Livewire::test(SecurityStatePage::class)->set('data.security_sign_ups_per_hour', 13)->call('save')->assertHasNoErrors();
    });

    it('stores nothing but its own fields for who may not edit the settings', function () {
        expect($this->manager->can('settings.edit'))->toBeFalse();
        $this->get(route('admin.pages.access-settings'))->assertForbidden();

        Livewire::test(SecurityStatePage::class)
            ->set('data.site_name', 'Taken over')->set('data.default_role', 'admin')->set('data.registration_confirms_email', true)
            ->set('data.security_sign_ups_per_hour', 12)->call('save')->assertHasNoErrors();

        expect(array_keys(app(SiteSettings::class)->stored()))->toBe(['security_sign_ups_per_hour']);
    });

    it('refuses a limit that is no number of its range', function (string $field, mixed $value) {
        Livewire::test(SecurityStatePage::class)->set("data.{$field}", $value)->call('save')->assertHasErrors("data.{$field}");
    })->with([['security_sign_ups_per_hour', -1], ['security_sign_ups_per_hour', ''], ['security_mails_per_minute', 0]]);

    it('warns of a proxy that is not trusted', function () {
        $this->get(route('admin.pages.security-state'))->assertDontSee(__('hata::security.proxy.heading'));
        $this->withHeaders(['X-Forwarded-For' => '198.51.100.7'])->get(route('admin.pages.security-state'))->assertSee(__('hata::security.proxy.heading'));

        TrustProxies::at('*');
        try {
            $this->withHeaders(['X-Forwarded-For' => '198.51.100.7'])->get(route('admin.pages.security-state'))->assertDontSee(__('hata::security.proxy.heading'));
        } finally {
            TrustProxies::flushState();
        }
    });
});

it('counts over the state', function () {
    neverConfirmed('bot@example.com');
    neverConfirmed('old@example.com', ['created_at' => now()->subHours(3)]);

    Livewire::withoutLazyLoading()->test(SecurityStatsWidget::class)->assertSeeInOrder([__('hata::security.stats.hour'), '1', __('hata::security.stats.day'), '2', __('hata::security.stats.refused'), '0', __('hata::security.stats.waiting'), '0'])->assertDontSee('hata::');
});

describe('blocked addresses', function () {
    it('are added by hand, for a time, and removed', function () {
        Livewire::test(BlockedAddressesPage::class)->assertSee(__('hata::security.blocked.by_hand'))
            ->callAction('block', ['network' => '198.51.100.0/24', 'term' => 'day', 'reason' => 'A flood'])->assertHasNoActionErrors()
            ->assertSee('198.51.100.0/24');

        $row = BlockedAddress::query()->sole();
        expect($row->until->diffInHours(now(), true))->toEqualWithDelta(24, 0.1)->and($row->user_id)->toBe($this->manager->id);

        Livewire::test(BlockedAddressesPage::class)->callAction('unblock', record: $row);
        expect(BlockedAddress::query()->count())->toBe(0)->and(app(Blocklist::class)->has('198.51.100.7'))->toBeFalse();
    });

    it('do not take the admin\'s own address', function () {
        Livewire::test(BlockedAddressesPage::class)->callAction('block', ['network' => '127.0.0.0/24', 'term' => 'hour'])->assertHasActionErrors(['network']);

        expect(BlockedAddress::query()->count())->toBe(0);
    });

    it('are blocked from an event and a sign-up as they are written there', function () {
        app(SecurityLog::class)->count(SecurityEventType::Bot, '2001:db8:1:1:5::9');
        $event = SecurityEvent::query()->sole();
        $signUp = neverConfirmed('bot@example.com');

        Livewire::test(SecurityEventsPage::class)->mountAction('block', record: $event)->assertActionDataSet(['network' => '2001:db8:1:1::/64'])->callMountedAction()->assertHasNoActionErrors();
        Livewire::test(SignUpsPage::class)->callAction('block', record: $signUp)->assertHasNoActionErrors();

        expect(BlockedAddress::query()->pluck('network')->sort()->values()->all())->toBe(['2001:db8:1:1::/64', '203.0.113.7/32'])
            ->and(app(Blocklist::class)->has('2001:db8:1:1:7::1'))->toBeTrue();
        // nothing to block twice, nor where there is no address
        Livewire::test(SecurityEventsPage::class)->assertActionHidden('block', record: $event);
    });

    it('does not offer to block what has no address', function () {
        app(SecurityLog::class)->count(SecurityEventType::ResetCeiling, null);

        Livewire::test(SecurityEventsPage::class)->assertActionHidden('block', record: SecurityEvent::query()->sole());
    });
});

describe('events', function () {
    it('are listed with who, where and how many, and filtered by kind', function () {
        app(SecurityLog::class)->count(SecurityEventType::Bot, '203.0.113.7');
        app(SecurityLog::class)->count(SecurityEventType::Bot, '203.0.113.7');
        app(SecurityLog::class)->add(SecurityEventType::AccountsDeleted, $this->manager, ['count' => 7341]);

        Livewire::test(SecurityEventsPage::class)->assertSee('203.0.113.7')->assertSee('Olena Manager')->assertSee('7341')
            ->set('filters.type', 'bot')->assertSee('203.0.113.7')->assertDontSee('7341');
    });

    it('show the busiest addresses of the last day first', function () {
        $log = app(SecurityLog::class);
        $log->count(SecurityEventType::ResetRequest, '192.0.2.99');
        $this->travel(25)->hours();
        $log->count(SecurityEventType::ResetRequest, '198.51.100.1');
        foreach (range(1, 4) as $i) {
            $log->count(SecurityEventType::ResetRequest, '2001:db8:1:1::'.$i);
        }
        foreach (range(1, 2) as $i) {
            $log->count(SecurityEventType::ResetRequest, '203.0.113.7');
        }
        $log->count(SecurityEventType::ResetCeiling, null);

        $page = Livewire::withQueryParams(['tab' => 'busiest'])->test(SecurityEventsPage::class)
            ->assertSeeInOrder(['2001:db8:1:1::/64', '203.0.113.7', '198.51.100.1'])->assertDontSee('192.0.2.99');
        expect($page->instance()->getTableRecords()->total())->toBe(3);
        // on a phone the count has no column of its own
        $page->assertSeeInOrder(['2001:db8:1:1::/64 × 4', '203.0.113.7 × 2'])->assertDontSee('× 1');
        $page->assertActionVisible('block', record: SecurityEvent::query()->where('ip', '2001:db8:1:1::/64')->sole());
    });

    it('have an empty state', function () {
        Livewire::test(SecurityEventsPage::class)->assertSee(__('hata::security.events_page.empty.heading'));
    });
});

describe('sign-ups', function () {
    beforeEach(fn () => config(['hata.panel.registration_confirms_email' => true]));

    it('are deleted when they never confirmed, the rest are spared and counted', function () {
        neverConfirmed('one@example.com');
        neverConfirmed('two@example.com');
        neverConfirmed('done@example.com', ['confirmed_at' => now()]);
        neverConfirmed('old@example.com', ['must_confirm' => false]);
        User::query()->where('email', neverConfirmed('staff@example.com')->user->email)->sole()->assignRole('editor');

        Livewire::test(SignUpsPage::class)->mountAction('cleanUp', placement: 'toolbar')->assertSee(trans_choice('hata::security.sign_ups.clean_up.question', 3))
            ->callMountedAction()->call('cleanUpNext')->assertSet('cleaning', null)
            ->assertNotified(toastOf('success', trans_choice('hata::security.sign_ups.clean_up.deleted', 2)));

        expect(User::query()->whereIn('email', ['one@example.com', 'two@example.com'])->count())->toBe(0)
            ->and(User::query()->whereIn('email', ['done@example.com', 'old@example.com', 'staff@example.com'])->count())->toBe(3)
            ->and(SecurityEvent::query()->where('type', SecurityEventType::AccountsDeleted)->sole()->data)->toBe(['count' => 2])
            ->and(SecurityEvent::query()->sole()->user_id)->toBe($this->manager->id);
    });

    it('are deleted only from the time and the address shown', function () {
        neverConfirmed('fresh@example.com');
        neverConfirmed('other@example.com', ['ip' => '198.51.100.7']);
        neverConfirmed('before@example.com', ['created_at' => now()->subDays(2)]);

        Livewire::test(SignUpsPage::class)->set('filters.created_at', '24h')->callAction('onlyFrom', record: SignUp::query()->first())
            ->assertSet('address', '203.0.113.7')->assertSee('fresh@example.com')->assertDontSee('other@example.com')->assertDontSee('before@example.com')
            ->callAction('cleanUp', placement: 'toolbar')
            // what the list shows by now does not matter
            ->call('clearFilters')->call('cleanUpNext');

        expect(User::query()->where('email', 'fresh@example.com')->exists())->toBeFalse()
            ->and(User::query()->whereIn('email', ['other@example.com', 'before@example.com'])->count())->toBe(2);
    });

    it('are said to have had no way to confirm while the mail is paused', function () {
        neverConfirmed('olena@example.com');
        $warning = __('hata::security.sign_ups.clean_up.paused');
        Livewire::test(SignUpsPage::class)->mountAction('cleanUp', placement: 'toolbar')->assertDontSee($warning);
        app(MailPause::class)->on($this->manager);

        Livewire::test(SignUpsPage::class)->mountAction('cleanUp', placement: 'toolbar')->assertSee($warning);
    });

    it('leave whoever signs up after the question', function () {
        neverConfirmed('bot@example.com');
        $page = Livewire::test(SignUpsPage::class)->callAction('cleanUp', placement: 'toolbar');
        neverConfirmed('late@example.com');
        $page->call('cleanUpNext');

        expect(User::query()->where('email', 'late@example.com')->exists())->toBeTrue();
    });

    it('go in short steps, however many there are', function () {
        foreach (range(1, 5) as $i) {
            neverConfirmed("bot{$i}@example.com");
        }

        // each account takes three seconds
        User::deleted(fn () => $this->travel(3)->seconds());
        $page = Livewire::test(SignUpsPage::class)->callAction('cleanUp', placement: 'toolbar')->call('cleanUpNext');

        expect($page->get('cleaning'))->not->toBeNull()->and(SignUp::query()->count())->toBeGreaterThan(0)->toBeLessThan(5);
        $page->assertSeeHtml('data-test="clean-up-progress"');

        for ($i = 0; $i < 5 && $page->get('cleaning') !== null; $i++) {
            $page->call('cleanUpNext');
        }

        expect(SignUp::query()->count())->toBe(0)->and(SecurityEvent::query()->where('type', SecurityEventType::AccountsDeleted)->get()->sum('data.count'))->toBe(5);
    });

    it('does nothing when the browser asks for a step nobody started', function () {
        neverConfirmed('bot@example.com');
        Livewire::test(SignUpsPage::class)->call('cleanUpNext');

        expect(SignUp::query()->count())->toBe(1);
    });
});

describe('an email confirmed by hand', function () {
    it('is done by who may edit the user', function () {
        config(['hata.panel.registration_confirms_email' => true]);
        $user = neverConfirmed('olena@example.com')->user;
        $this->actingAs(User::factory()->withPermissions(['admin.access', 'users.view', 'users.edit'])->create());

        Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->callAction('confirmEmail', record: $user);

        expect($user->fresh()->hasConfirmedEmail())->toBeTrue()->and(SignUp::query()->sole()->confirmed_at)->not->toBeNull();
    });
});

it('has its texts in both languages', function () {
    foreach (['en', 'uk'] as $locale) {
        expect(__('hata::permissions.items.security.manage', locale: $locale))->not->toStartWith('hata::');
    }
});
