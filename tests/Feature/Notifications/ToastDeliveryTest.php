<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Livewire\Notifications\DatabaseNotifications;
use Hata\Notifications\Notification;
use Hata\Notifications\ToastDelivery;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Fixtures\Notifications\ToastSender;

beforeEach(function () {
    Livewire::component('test-toast-sender', ToastSender::class);

    Route::middleware('web')->get('/_toast-flash', fn () => Blade::render('<x-hata::notifications.flash />'));
    Route::middleware('web')->get('/_toast-send-and-redirect', function () {
        Notification::make()->title('After redirect')->send();

        return redirect('/_toast-flash');
    });
});

/**
 * A session list entry as `Notification::send()` writes it.
 *
 * @return array<string, mixed>
 */
function queuedToast(Notification $notification, ?int $peekedAt = null): array
{
    return ['token' => (string) Str::ulid(), 'notification' => $notification->toArray(), ...($peekedAt === null ? [] : ['peekedAt' => $peekedAt])];
}

/**
 * The `hata-notify` dispatches in a Livewire response's effects.
 *
 * @param  array<string, mixed>  $effects
 * @return list<array<string, mixed>>
 */
function hataNotifyDispatches(array $effects): array
{
    return array_values(array_filter($effects['dispatches'] ?? [], fn (array $d): bool => $d['name'] === Notification::EVENT));
}

it('dispatches one hata-notify with the whole list at the end of a Livewire request', function () {
    $component = Livewire::test(ToastSender::class)->call('notify', 'Saved');

    $dispatches = hataNotifyDispatches($component->effects);

    expect($dispatches)->toHaveCount(1)
        ->and($dispatches[0]['params']['notifications'])->toHaveCount(1)
        ->and($dispatches[0]['params']['notifications'][0]['title'])->toBe('Saved')
        ->and($dispatches[0]['params']['tokens'])->toHaveCount(1)->each->toBeString()
        // a status's icon is printed by the stack, never sent
        ->and($dispatches[0]['params']['icons'])->toBe([])
        ->and(session()->has(Notification::SESSION_KEY))->toBeFalse();
});

it('dispatches at once when the request redirects with navigate', function () {
    $component = Livewire::test(ToastSender::class)->call('notifyAndRedirect', true);

    expect(hataNotifyDispatches($component->effects))->toHaveCount(1)
        ->and(session()->has(Notification::SESSION_KEY))->toBeFalse();
});

it('leaves the list in the session when the request redirects without navigate', function () {
    $component = Livewire::test(ToastSender::class)->call('notifyAndRedirect', false);

    expect(hataNotifyDispatches($component->effects))->toBe([])
        ->and(session(Notification::SESSION_KEY))->toHaveCount(1);
});

it('dispatches once for a batched request of two components', function () {
    $first = Livewire::test(ToastSender::class);
    $second = Livewire::test(ToastSender::class);

    $response = $this->withHeaders(['X-Livewire' => '1'])->postJson(app('livewire')->getUpdateUri(), [
        'components' => [
            ['snapshot' => json_encode($first->snapshot), 'updates' => [], 'calls' => [['method' => 'notify', 'params' => ['One'], 'metadata' => []]]],
            ['snapshot' => json_encode($second->snapshot), 'updates' => [], 'calls' => [['method' => 'notify', 'params' => ['Two'], 'metadata' => []]]],
        ],
    ])->assertOk();

    $dispatches = collect($response->json('components'))->flatMap(fn (array $c): array => hataNotifyDispatches($c['effects'] ?? []));

    expect($dispatches)->toHaveCount(1)
        ->and(collect($dispatches[0]['params']['notifications'])->pluck('title')->all())->toBe(['One', 'Two']);
});

it('dispatches nothing in a batch where one component redirects without navigate, and keeps the list', function () {
    $first = Livewire::test(ToastSender::class);
    $second = Livewire::test(ToastSender::class);

    $response = $this->withHeaders(['X-Livewire' => '1'])->postJson(app('livewire')->getUpdateUri(), [
        'components' => [
            ['snapshot' => json_encode($first->snapshot), 'updates' => [], 'calls' => [['method' => 'notify', 'params' => ['One'], 'metadata' => []]]],
            ['snapshot' => json_encode($second->snapshot), 'updates' => [], 'calls' => [['method' => 'notifyAndRedirect', 'params' => [false], 'metadata' => []]]],
        ],
    ])->assertOk();

    expect(collect($response->json('components'))->flatMap(fn (array $c): array => hataNotifyDispatches($c['effects'] ?? [])))->toBeEmpty()
        ->and(collect(session(Notification::SESSION_KEY))->pluck('notification.title')->all())->toBe(['One', 'Moved']);
});

it('never lets a poll carry the toast in a batch: the poll may be cancelled in the browser', function () {
    $sender = Livewire::test(ToastSender::class);
    $poller = Livewire::test(ToastSender::class);

    $response = $this->withHeaders(['X-Livewire' => '1'])->postJson(app('livewire')->getUpdateUri(), [
        'components' => [
            ['snapshot' => json_encode($sender->snapshot), 'updates' => [], 'calls' => [['method' => 'notify', 'params' => ['Saved'], 'metadata' => []]]],
            ['snapshot' => json_encode($poller->snapshot), 'updates' => [], 'calls' => [['method' => '$refresh', 'params' => [], 'metadata' => ['type' => 'poll']]]],
        ],
    ])->assertOk();

    $components = $response->json('components');

    expect(hataNotifyDispatches($components[0]['effects']))->toHaveCount(1)
        ->and(hataNotifyDispatches($components[1]['effects']))->toBe([]);
});

it('leaves the list in the session when only polls are in the request', function () {
    $poller = Livewire::test(ToastSender::class);
    session()->push(Notification::SESSION_KEY, queuedToast(Notification::make()->title('Waiting')) + ['sentAt' => now()->getTimestamp()]);

    $response = $this->withHeaders(['X-Livewire' => '1'])->postJson(app('livewire')->getUpdateUri(), [
        'components' => [
            ['snapshot' => json_encode($poller->snapshot), 'updates' => [], 'calls' => [['method' => '$refresh', 'params' => [], 'metadata' => ['type' => 'poll']]]],
        ],
    ])->assertOk();

    expect(hataNotifyDispatches($response->json('components.0.effects')))->toBe([])
        ->and(collect(session(Notification::SESSION_KEY))->pluck('notification.title')->all())->toBe(['Waiting']);
});

it('lets a model.live sync carry the toast only when nothing better is in the request', function () {
    $live = Livewire::test(ToastSender::class);
    $sender = Livewire::test(ToastSender::class);

    $response = $this->withHeaders(['X-Livewire' => '1'])->postJson(app('livewire')->getUpdateUri(), [
        'components' => [
            ['snapshot' => json_encode($sender->snapshot), 'updates' => [], 'calls' => [['method' => 'notify', 'params' => ['Saved'], 'metadata' => []]]],
            ['snapshot' => json_encode($live->snapshot), 'updates' => [], 'calls' => [['method' => '$refresh', 'params' => [], 'metadata' => ['type' => 'model.live']]]],
        ],
    ])->assertOk();

    expect(hataNotifyDispatches($response->json('components.0.effects')))->toHaveCount(1)
        ->and(hataNotifyDispatches($response->json('components.1.effects')))->toBe([]);

    session()->push(Notification::SESSION_KEY, queuedToast(Notification::make()->title('Live')) + ['sentAt' => now()->getTimestamp()]);

    $response = $this->withHeaders(['X-Livewire' => '1'])->postJson(app('livewire')->getUpdateUri(), [
        'components' => [
            ['snapshot' => json_encode($live->snapshot), 'updates' => [], 'calls' => [['method' => '$refresh', 'params' => [], 'metadata' => ['type' => 'model.live']]]],
        ],
    ])->assertOk();

    expect(hataNotifyDispatches($response->json('components.0.effects')))->toHaveCount(1);
});

it('lets the bell refresh ride on a poll when nothing else is in the request', function () {
    $this->actingAs(User::factory()->create());
    $poller = Livewire::test(ToastSender::class);

    $response = $this->withHeaders(['X-Livewire' => '1'])->postJson(app('livewire')->getUpdateUri(), [
        'components' => [
            ['snapshot' => json_encode($poller->snapshot), 'updates' => [], 'calls' => [['method' => 'sendToMe', 'params' => [true], 'metadata' => ['type' => 'poll']]]],
        ],
    ])->assertOk();

    $names = collect($response->json('components.0.effects.dispatches'))->pluck('name')->all();

    expect($names)->toBe([DatabaseNotifications::CHANGED_EVENT]);
});

it('sends both toasts when the same id is sent twice, each with its own token', function () {
    $component = Livewire::test(ToastSender::class)->call('notifyTwiceWithOneId');

    $dispatch = hataNotifyDispatches($component->effects)[0];

    expect(collect($dispatch['params']['notifications'])->pluck('id')->all())->toBe(['same', 'same'])
        ->and(array_unique($dispatch['params']['tokens']))->toHaveCount(2);
});

it('stamps a peeked list and drops what was peeked over a minute ago', function () {
    $this->freezeSecond();

    $this->withSession([Notification::SESSION_KEY => [queuedToast(Notification::make('p1')->title('Kept'))]])
        ->withHeaders(['X-Livewire-Navigate' => '1'])
        ->get('/_toast-flash')
        ->assertSee('Kept');

    expect(session(Notification::SESSION_KEY)[0]['peekedAt'])->toBe(now()->getTimestamp());

    // a second navigate within the minute still shows it (the page it was shown on may have been a dropped prefetch)
    $this->travel(30)->seconds();
    $this->withHeaders(['X-Livewire-Navigate' => '1'])->get('/_toast-flash')->assertSee('Kept');

    $this->travel(31)->seconds();
    $this->get('/_toast-flash')->assertDontSee('Kept');

    expect(session()->has(Notification::SESSION_KEY))->toBeFalse();
});

it('drops a toast sent over two minutes ago, wherever it waited, and keeps a newer one', function () {
    $this->freezeSecond();

    Notification::make('old')->title('Sent before the public site')->send();

    expect(session(Notification::SESSION_KEY)[0]['sentAt'])->toBe(now()->getTimestamp());

    $this->travel(ToastDelivery::MAX_AGE_SECONDS + 1)->seconds();
    Notification::make('new')->title('Sent just now')->send();

    $this->get('/_toast-flash')
        ->assertOk()
        ->assertDontSee('Sent before the public site')
        ->assertSee('Sent just now');

    expect(session()->has(Notification::SESSION_KEY))->toBeFalse();
});

it('shows a toast that waited under two minutes', function () {
    $this->freezeSecond();

    Notification::make()->title('Still fresh')->send();
    $this->travel(ToastDelivery::MAX_AGE_SECONDS - 1)->seconds();

    $this->get('/_toast-flash')->assertOk()->assertSee('Still fresh');
});

it('drops an entry peeked over a minute ago and shows a fresh one beside it', function () {
    $this->withSession([Notification::SESSION_KEY => [
        queuedToast(Notification::make('old')->title('Old one'), now()->getTimestamp() - 120),
        queuedToast(Notification::make('new')->title('New one')),
    ]])
        ->get('/_toast-flash')
        ->assertDontSee('Old one')
        ->assertSee('New one');
});

it('adds nothing to a Livewire request that sent no toast', function () {
    $component = Livewire::test(ToastSender::class)->call('$refresh');

    expect(hataNotifyDispatches($component->effects))->toBe([]);
});

it('prints the flash element on a full page render and pulls the list', function () {
    $this->withSession([Notification::SESSION_KEY => [queuedToast(Notification::make('f1')->title('From the session')->warning())]])
        ->get('/_toast-flash')
        ->assertOk()
        ->assertSee('data-test="hata-notifications-flash"', false)
        ->assertSee('From the session')
        ->assertSessionMissing(Notification::SESSION_KEY);
});

it('prints nothing on a full page render with no toast', function () {
    $this->get('/_toast-flash')->assertOk()->assertDontSee('hata-notifications-flash');
});

it('carries a toast through a plain HTTP redirect to the next page', function () {
    $this->followingRedirects()->get('/_toast-send-and-redirect')
        ->assertOk()
        ->assertSee('After redirect');

    expect(session()->has(Notification::SESSION_KEY))->toBeFalse();
});

it('shows but does not pull the list on a wire:navigate request, which may be a prefetch', function () {
    $this->withSession([Notification::SESSION_KEY => [queuedToast(Notification::make('p1')->title('Kept'))]])
        ->withHeaders(['X-Livewire-Navigate' => '1'])
        ->get('/_toast-flash')
        ->assertOk()
        ->assertSee('Kept')
        ->assertSessionHas(Notification::SESSION_KEY);
});

it('escapes the text in the flash element', function () {
    $this->withSession([Notification::SESSION_KEY => [queuedToast(Notification::make()->title('<script>alert(1)</script>'))]])
        ->get('/_toast-flash')
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false);
});

it('drops a stored toast that no longer passes the checks', function () {
    $this->withSession([Notification::SESSION_KEY => [
        ['token' => 'bad', 'notification' => ['id' => 'bad', 'title' => 'Bad', 'icon' => '<svg onload=x>']],
        'not an entry',
        queuedToast(Notification::make('good')->title('Good')),
    ]])
        ->get('/_toast-flash')
        ->assertOk()
        ->assertSee('Good')
        ->assertDontSee('onload=x', false);
});

it('draws Hata\'s toast stack in the admin layout', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $this->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('data-test="hata-toasts"', false)
        ->assertSee('x-data="hataToasts"', false)
        ->assertSee('data-icon="outline:check-circle"><svg', false);
});

it('draws the stack in the sign-in layout', function () {
    $this->get(route('login'))->assertOk()->assertSee('data-test="hata-toasts"', false);
});

it('asserts a toast through the Livewire testable macro, in the dispatch or in the session', function () {
    Livewire::test(ToastSender::class)
        ->assertNotNotified()
        ->call('notify', 'Saved')
        ->assertNotified()
        ->assertNotified('Saved')
        ->assertNotified(Notification::make()->title('Saved')->success())
        ->assertNotNotified('Deleted');

    Livewire::test(ToastSender::class)
        ->call('notifyAndRedirect', false)
        ->assertNotified('Moved');
});

it('sends the icons of the notification and its actions, and skips a name Flux does not have', function () {
    $detail = app(ToastDelivery::class)->detail([
        queuedToast(Notification::make()->title('x')->icon('no-such-icon-anywhere')->actions([Action::make('a')->icon('arrow-down-tray')])),
    ]);

    expect($detail['icons'])->toHaveKey('micro:arrow-down-tray')
        ->not->toHaveKey('outline:no-such-icon-anywhere');
});

it('leaves the four status icons out of the event and the bell: the stack prints them', function () {
    $detail = app(ToastDelivery::class)->detail([
        queuedToast(Notification::make()->title('a')->success()),
        queuedToast(Notification::make()->title('b')->info()->icon('x-circle')),
        queuedToast(Notification::make()->title('c')->warning()->icon('truck')->actions([Action::make('a')->icon('check-circle')])),
    ]);

    expect(array_keys($detail['icons']))->toEqualCanonicalizing(['outline:truck', 'micro:check-circle']);
});

it('never renders an icon Flux has no view for, so the page being drawn keeps its state', function () {
    $factory = view();
    $factory->startSection('hata-probe');
    echo 'kept';

    $icons = app(ToastDelivery::class)->icons([
        ['icon' => 'no-such-icon-anywhere', 'actions' => [['icon' => 'index']]],
    ]);

    $factory->stopSection();

    expect($icons)->toBe([])
        ->and($factory->yieldContent('hata-probe'))->toBe('kept');
});

it('draws a full page with a toast that names an unknown icon', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());
    Notification::make()->title('Odd icon')->icon('no-such-icon-anywhere')->send();

    $this->get(route('admin.dashboard'))->assertOk()->assertSee('Odd icon')->assertSee('data-test="hata-toasts"', false);
});
