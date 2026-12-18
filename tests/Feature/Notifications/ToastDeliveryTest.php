<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Notifications\Notification;
use Hata\Notifications\ToastDelivery;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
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
        ->and($dispatches[0]['params']['icons'])->toHaveKey('outline:check-circle')
        ->and($dispatches[0]['params']['icons']['outline:check-circle'])->toContain('<svg')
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

it('adds nothing to a Livewire request that sent no toast', function () {
    $component = Livewire::test(ToastSender::class)->call('$refresh');

    expect(hataNotifyDispatches($component->effects))->toBe([]);
});

it('prints the flash element on a full page render and pulls the list', function () {
    $this->withSession([Notification::SESSION_KEY => [Notification::make('f1')->title('From the session')->warning()->toArray()]])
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
    $this->withSession([Notification::SESSION_KEY => [Notification::make('p1')->title('Kept')->toArray()]])
        ->withHeaders(['X-Livewire-Navigate' => '1'])
        ->get('/_toast-flash')
        ->assertOk()
        ->assertSee('Kept')
        ->assertSessionHas(Notification::SESSION_KEY);
});

it('escapes the text in the flash element', function () {
    $this->withSession([Notification::SESSION_KEY => [Notification::make()->title('<script>alert(1)</script>')->toArray()]])
        ->get('/_toast-flash')
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false);
});

it('drops a stored toast that no longer passes the checks', function () {
    $this->withSession([Notification::SESSION_KEY => [
        ['id' => 'bad', 'title' => 'Bad', 'icon' => '<svg onload=x>'],
        Notification::make('good')->title('Good')->toArray(),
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
        ->assertSee('x-data="hataToasts', false);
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
        Notification::make()->title('x')->icon('no-such-icon-anywhere')->actions([Action::make('a')->icon('arrow-down-tray')])->toArray(),
    ]);

    expect($detail['icons'])->toHaveKey('micro:arrow-down-tray')
        ->not->toHaveKey('outline:no-such-icon-anywhere');
});
