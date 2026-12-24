<?php

use App\Models\User;
use Hata\Channels\Deliverer;
use Hata\Channels\DeliveryFailed;
use Hata\Hata;
use Hata\Models\ChannelConnection;
use Hata\Models\InboxForm;
use Hata\Models\InboxMessage;
use Hata\Testing\AssertsListQueries;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Inbox\RecordingChannel;

uses(AssertsListQueries::class);

beforeEach(function () {
    seedRolesAndPermissions();
    RecordingChannel::reset();
    Hata::channels()->add(RecordingChannel::class);
    config(['hata.channels.allow_private_webhooks' => true]);
});

function channelsPage(array $permissions = ['channels.view', 'channels.create', 'channels.edit', 'channels.delete']): Testable
{
    test()->actingAs(User::factory()->withPermissions(['admin.access', ...$permissions])->create());

    return Livewire::test('hata::admin.resources.index', ['resource' => 'channels']);
}

/**
 * Settings nobody can read any more: `APP_KEY` was changed.
 */
function unreadable(ChannelConnection $channel): ChannelConnection
{
    DB::table('channel_connections')->where('id', $channel->id)->update(['settings' => 'not encrypted']);

    return $channel->refresh();
}

function webhook(array $settings = []): ChannelConnection
{
    return ChannelConnection::factory()->create(['name' => 'Office', 'type' => 'webhook', 'settings' => ['url' => 'http://127.0.0.1/a', 'authorization' => 'bearer', 'token' => 'top-secret', 'secret' => 'sign-secret', 'extra' => 'kept', ...$settings]]);
}

it('is for its own permissions, which the admin has and the editor has not', function () {
    $this->actingAs(User::factory()->withRole('editor')->create())->get('/admin/channels')->assertForbidden();
    $this->actingAs(User::factory()->withRole('admin')->create())->get('/admin/channels')->assertOk()->assertSee(__('hata::inbox.channels.empty.heading'));
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'forms.view', 'forms.edit'])->create())->get('/admin/channels')->assertForbidden();
    expect(Route::has('admin.channels.create'))->toBeFalse()->and(Route::has('admin.channels.edit'))->toBeFalse();
});

it('has an action for each registered type', function () {
    $page = channelsPage()->assertSee([__('hata::inbox.channels.add'), 'Telegram', 'Slack', 'Recording']);

    foreach (['addEmail', 'addTelegram', 'addSlack', 'addWebhook', 'addRecording'] as $action) {
        $page->assertActionVisible($action, placement: 'header');
    }

    channelsPage(['channels.view'])->assertDontSee(__('hata::inbox.channels.add'));
});

it('adds one', function () {
    channelsPage()->mountAction('addEmail', placement: 'header')->callMountedAction()->assertHasActionErrors(['recipients', 'channel_name']);
    channelsPage()->callAction('addEmail', ['channel_name' => 'Office', 'recipients' => "a@example.com\nb@example.com"], placement: 'header')
        ->assertHasNoActionErrors()->assertSee('Office')->assertSee('a@example.com, b@example.com');

    $channel = ChannelConnection::query()->sole();
    expect($channel->only(['name', 'type', 'is_active']))->toBe(['name' => 'Office', 'type' => 'email', 'is_active' => true])
        ->and($channel->readSettings())->toBe(['recipients' => ['a@example.com', 'b@example.com']]);
});

it('checks what Telegram and Slack need', function (string $action, array $data, string $field) {
    channelsPage()->callAction($action, ['channel_name' => 'x', ...$data], placement: 'header')->assertHasActionErrors([$field]);
    expect(ChannelConnection::query()->count())->toBe(0);
})->with([
    ['addTelegram', ['token' => '12:ab/cd'], 'token'],
    ['addSlack', ['url' => 'http://hooks.slack.com/services/T1/B1/x'], 'url'],
    ['addSlack', ['url' => 'https://hooks.slack.com.evil.test/services/T1/B1/x'], 'url'],
    ['addSlack', ['url' => 'https://evil.test/services/T1/B1/x'], 'url'],
    ['addSlack', ['url' => 'https://hooks.slack.com@evil.test/services/T1/B1/x'], 'url'],
]);

it('never sends a stored secret to the browser and keeps it when the field stays empty', function () {
    $channel = webhook();
    $page = channelsPage()->mountAction('edit', record: $channel)->assertActionDataSet(['channel_name' => 'Office', 'url' => 'http://127.0.0.1/a', 'token' => '', 'secret' => ''])->assertSeeHtml(__('hata::inbox.channels.secret_kept'));
    expect($page->html().json_encode($page->snapshot))->not->toContain('top-secret')->not->toContain('sign-secret');

    $page->setActionData(['channel_name' => 'Sales', 'secret' => 'new-secret', 'channel_is_active' => false])->callMountedAction()->assertHasNoActionErrors();
    expect($channel->refresh()->readSettings())->toMatchArray(['url' => 'http://127.0.0.1/a', 'token' => 'top-secret', 'secret' => 'new-secret', 'extra' => 'kept'])
        ->and($channel->only(['name', 'is_active']))->toBe(['name' => 'Sales', 'is_active' => false])
        ->and($page->html().json_encode($page->snapshot))->not->toContain('new-secret');
});

it('keeps a required secret left empty', function () {
    $channel = ChannelConnection::factory()->create(['type' => 'telegram', 'settings' => ['token' => '12:abcd', 'people' => [['id' => '5', 'name' => 'Olena', 'about' => null, 'chosen' => true]]]]);

    channelsPage()->mountAction('edit', record: $channel)->setActionData(['channel_name' => 'Sales'])->callMountedAction()->assertHasNoActionErrors();
    expect($channel->refresh()->readSettings())->toMatchArray(['token' => '12:abcd'])->and($channel->chosenPeople())->toBe([5 => 'Olena']);
});

describe('who gets Telegram\'s messages', function () {
    /**
     * @param  list<array{int, string}>  $people
     */
    function botHeard(array $people): void
    {
        Http::swap(new HttpFactory);
        Http::preventStrayRequests();
        Http::fake([
            '*/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'shop_bot']]),
            '*/getUpdates' => Http::response(['ok' => true, 'result' => array_map(fn (array $person): array => ['message' => ['chat' => ['id' => $person[0], 'type' => 'private', 'first_name' => $person[1]]]], $people)]),
            '*/sendMessage' => Http::response(['ok' => true]),
        ]);
    }

    it('is asked right after the bot is added', function () {
        $page = channelsPage()->callAction('addTelegram', ['channel_name' => 'Bot', 'token' => '12:abcd'], placement: 'header')->assertHasNoActionErrors();
        expect(json_encode($page->effects['xjs'] ?? []))->toContain('people');

        $page = channelsPage(['channels.view', 'channels.create'])->callAction('addTelegram', ['channel_name' => 'Bot', 'token' => '12:abcd'], placement: 'header');
        expect($page->effects['xjs'] ?? [])->toBe([]);
    });

    it('is ticked among those who wrote, found when the dialog opens and on demand', function () {
        $channel = ChannelConnection::factory()->create(['type' => 'telegram', 'settings' => ['token' => '12:abcd']]);
        botHeard([[5, 'Olena']]);
        $page = channelsPage()->assertSee(__('hata::inbox.channels.people.nobody'))
            ->mountAction('people', record: $channel)->assertSee('Olena')->assertSee('https://t.me/shop_bot')->assertActionDataSet(['people' => []]);

        // Telegram has forgotten the first by now
        botHeard([[6, '<b>Ivan']]);
        $page->call('mountAction', 'refresh', [], ['placement' => 'field', 'form' => 'mountedActionsData.0', 'path' => 'people'])
            ->assertSee('Olena')->assertSee('<b>Ivan')->assertDontSeeHtml('<b>Ivan');

        $page->setActionData(['people' => ['5']])->callMountedAction()->assertHasNoActionErrors();
        expect($channel->refresh()->chosenPeople())->toBe([5 => 'Olena'])->and($channel->people())->toHaveCount(2)
            ->and($channel->readSettings()['token'])->toBe('12:abcd');
        channelsPage()->assertSee('Olena')->mountAction('people', record: $channel)->assertActionDataSet(['people' => ['5']]);

        channelsPage()->mountAction('people', record: $channel)->setActionData(['people' => ['99']])->callMountedAction()->assertHasActionErrors();
    });

    it('says what is wrong: nobody wrote, or the token is no bot\'s', function () {
        $channel = ChannelConnection::factory()->create(['type' => 'telegram', 'settings' => ['token' => '12:abcd']]);
        Http::fake(['*' => Http::response(['ok' => false], 401)]);
        channelsPage()->mountAction('people', record: $channel)->assertSee(__('hata::inbox.channels.people.no_bot'))->assertDontSee(__('hata::inbox.channels.people.how'));

        botHeard([]);
        channelsPage()->mountAction('people', record: $channel)->assertSee(__('hata::inbox.channels.people.empty'))->assertSee(__('hata::inbox.channels.people.how'));
    });

    it('stays as it was when Telegram does not answer', function () {
        $channel = ChannelConnection::factory()->create(['type' => 'telegram', 'settings' => ['token' => '12:abcd', 'people' => [['id' => '5', 'name' => 'Olena', 'about' => null, 'chosen' => true]]]]);
        Http::fake(['*' => Http::response(['ok' => false], 401)]);

        channelsPage()->mountAction('people', record: $channel)->assertSee('Olena')->assertActionDataSet(['people' => ['5']])->assertNotified(toastOf('danger', __('hata::inbox.channels.people.failed')));
    });

    it('is tested on each of them, a failure told with the name', function () {
        $person = fn (string $id, string $name): array => ['id' => $id, 'name' => $name, 'about' => null, 'chosen' => true];
        $channel = ChannelConnection::factory()->create(['type' => 'telegram', 'settings' => ['token' => '12:abcd', 'people' => [$person('5', 'Olena'), $person('6', 'Ivan')]]]);
        Http::fake(fn ($request) => $request['chat_id'] === '5' ? Http::response(['ok' => false], 403) : Http::response(['ok' => true]));

        expect(fn () => app(Deliverer::class)->test($channel))->toThrow(DeliveryFailed::class, 'Olena: '.__('hata::inbox.errors.telegram_access'));
        Http::assertSentCount(2);

        $channel->choosePeople([])->save();
        expect(fn () => app(Deliverer::class)->test($channel))->toThrow(DeliveryFailed::class, 'hata::inbox.errors.nobody_chosen');
    });

    it('is not for who may not edit channels, nor for other types', function () {
        $telegram = ChannelConnection::factory()->create(['type' => 'telegram', 'settings' => ['token' => '12:abcd']]);

        channelsPage()->assertActionHidden('people', record: ChannelConnection::factory()->create());
        channelsPage(['channels.view'])->mountAction('people', record: $telegram)->assertForbidden();
    });
});

describe('a webhook\'s new address', function () {
    it('needs the secrets in use again', function () {
        $channel = webhook();
        $page = channelsPage()->mountAction('edit', record: $channel)->setActionData(['channel_name' => 'Renamed', 'url' => 'http://127.0.0.1/b'])->callMountedAction()
            ->assertHasActionErrors(['token', 'secret'])->assertSee(__('hata::inbox.channels.secret_again'));
        expect($channel->refresh()->readSettings()['url'])->toBe('http://127.0.0.1/a')->and($channel->name)->toBe('Office');

        $page->setActionData(['token' => 't2', 'secret' => 's2'])->callMountedAction()->assertHasNoActionErrors();
        expect($channel->refresh()->readSettings())->toMatchArray(['url' => 'http://127.0.0.1/b', 'token' => 't2', 'secret' => 's2', 'extra' => 'kept']);
    });

    it('deletes the secrets not in use, so they cannot be switched on later', function () {
        $channel = webhook(['authorization' => 'none', 'secret' => null, 'password' => 'old-password']);

        channelsPage()->mountAction('edit', record: $channel)->setActionData(['url' => 'http://127.0.0.1/b'])->callMountedAction()->assertHasNoActionErrors();
        expect($channel->refresh()->readSettings())->not->toHaveKey('token')->not->toHaveKey('password')->toMatchArray(['url' => 'http://127.0.0.1/b']);
    });
});

it('stays usable when the settings cannot be read', function () {
    $channel = unreadable(webhook());

    channelsPage()->assertSee(__('hata::inbox.channels.unreadable'))
        ->mountAction('edit', record: $channel)->assertSee(__('hata::inbox.channels.unreadable_help'))
        ->setActionData(['url' => 'http://127.0.0.1/a', 'token' => 'again'])->callMountedAction()->assertHasNoActionErrors();
    expect($channel->refresh()->readSettings())->toMatchArray(['url' => 'http://127.0.0.1/a', 'token' => 'again']);

    channelsPage()->callAction('delete', record: unreadable($channel));
    expect(ChannelConnection::query()->count())->toBe(0);
});

it('shows a type nobody registers any more, to be deleted only', function () {
    $channel = ChannelConnection::factory()->create(['type' => 'gone', 'settings' => ['a' => 'b']]);

    channelsPage()->assertSee('gone')->assertActionHidden('edit', record: $channel)->assertActionHidden('sendTest', record: $channel)->assertActionVisible('delete', record: $channel);
});

it('sends a test and says how it went, without secrets', function () {
    $channel = ChannelConnection::factory()->create(['type' => 'recording', 'settings' => ['room' => 'one']]);

    channelsPage()->callAction('sendTest', record: $channel)->assertNotified(__('hata::inbox.channels.test_sent'));
    expect(RecordingChannel::$sent)->toHaveCount(1);

    RecordingChannel::$onSend = fn () => throw new RuntimeException('top-secret');
    channelsPage()->callAction('sendTest', record: $channel)->assertNotified(toastOf('danger', __('hata::inbox.channels.test_failed')))->assertDontSee('top-secret');

    RecordingChannel::$onSend = fn () => throw new DeliveryFailed('hata::inbox.errors.unreachable');
    channelsPage()->callAction('sendTest', record: $channel)->assertNotified(toastOf('danger', __('hata::inbox.channels.test_failed')));
    expect(InboxMessage::query()->count())->toBe(0);
});

it('says how many forms use it before it is deleted, and leaves them', function () {
    $form = InboxForm::factory()->create();
    $channel = ChannelConnection::factory()->usedBy($form)->create();

    channelsPage()->mountAction('delete', record: $channel)->assertSee(trans_choice('hata::inbox.channels.delete_forms', 1))->callMountedAction();
    expect($channel->fresh())->toBeNull()->and($form->fresh())->not->toBeNull()->and(DB::table('inbox_channel_form')->count())->toBe(0);
});

it('refuses each forged action without its permission', function () {
    $channel = ChannelConnection::factory()->create(['type' => 'recording', 'settings' => ['room' => 'one']]);

    channelsPage(['channels.view'])->mountAction('addEmail', placement: 'header')->assertForbidden();

    foreach (['edit', 'sendTest', 'delete'] as $action) {
        channelsPage(['channels.view', 'channels.create', 'forms.edit'])->mountAction($action, record: $channel)->assertForbidden();
    }

    expect(RecordingChannel::$sent)->toBe([])->and($channel->fresh())->not->toBeNull();
});

it('lists them with a fixed number of queries', function () {
    channelsPage();
    $this->assertListQueriesStable(fn (int $count) => ChannelConnection::factory()->count($count)->usedBy(InboxForm::factory()->create())->create(), fn () => $this->get('/admin/channels')->assertOk());
});
