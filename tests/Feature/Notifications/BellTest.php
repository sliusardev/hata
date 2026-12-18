<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Livewire\Notifications\DatabaseNotifications;
use Hata\Notifications\Notification;
use Hata\Panels\Panel;
use Hata\Panels\Panels;
use Illuminate\Database\QueryException;
use Illuminate\Notifications\DatabaseNotification as StoredNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Fixtures\Notifications\PlainDatabaseNotification;

beforeEach(fn () => seedRolesAndPermissions());

/**
 * The queries a callback runs against the `notifications` table.
 *
 * @return list<string>
 */
function notificationQueries(Closure $callback): array
{
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        if (preg_match('/\bnotifications\b/', $query->sql) === 1) {
            $queries[] = $query->sql;
        }
    });

    $callback();

    return $queries;
}

function bellRow(User $user, string $title = 'Hello', bool $read = false): StoredNotification
{
    Notification::make()->title($title)->sendToDatabase($user);

    $row = StoredNotification::query()->latest('created_at')->latest('id')->where('data', 'like', '%'.$title.'%')->firstOrFail();

    if ($read) {
        $row->markAsRead();
    }

    return $row;
}

it('draws the bell in the admin top bar and the mobile header with one count query and no list', function () {
    $admin = User::factory()->withRole('super-admin')->create();
    bellRow($admin, 'Unread one');
    bellRow($admin, 'Read one', read: true);
    $this->actingAs($admin);

    $response = null;
    $queries = notificationQueries(function () use (&$response): void {
        $response = $this->get(route('admin.dashboard'))->assertOk();
    });

    expect($queries)->toHaveCount(1)
        ->and($queries[0])->toContain('count(')
        ->and($response->getContent())->toContain('data-test="hata-bell"')
        ->toContain('data-test="hata-bell-badge"')
        ->not->toContain('wire:poll') // no polling by default: the count is read when a page renders
        ->not->toContain('Unread one');

    $bell = substr_count($response->getContent(), 'data-test="hata-bell-button"');
    expect($bell)->toBe(1);
});

it('shows the top bar for the bell even without registry items', function () {
    $this->actingAs(User::factory()->withRole('super-admin')->create());

    $this->get(route('admin.dashboard'))->assertSee('data-test="admin-topbar"', false);
});

it('counts only the user\'s own unread Hata rows', function () {
    $ann = User::factory()->create();
    $bob = User::factory()->create();
    bellRow($ann, 'A1');
    bellRow($ann, 'A2');
    bellRow($ann, 'A3', read: true);
    bellRow($bob, 'B1');
    $ann->notify(new PlainDatabaseNotification);
    $this->actingAs($ann);

    Livewire::test(DatabaseNotifications::class)
        ->assertSet('open', false)
        ->assertViewHas('unreadCount', 2)
        ->assertSeeHtml('data-test="hata-bell-badge"');
});

it('shows 99+ above 99 unread and no badge with none', function () {
    $ann = User::factory()->create();
    $this->actingAs($ann);

    Livewire::test(DatabaseNotifications::class)->assertDontSeeHtml('data-test="hata-bell-badge"');

    $rows = collect(range(1, 100))->map(fn (int $i): array => [
        'id' => (string) Str::uuid(), 'type' => 'hata', 'notifiable_type' => $ann->getMorphClass(), 'notifiable_id' => $ann->getKey(),
        'data' => json_encode(['title' => "N{$i}", 'format' => 'hata']), 'read_at' => null, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('notifications')->insert($rows->all());

    Livewire::test(DatabaseNotifications::class)->assertSeeHtml('99+');
});

it('lists the newest first, 20 at a time, only once opened, and skips other formats', function () {
    $ann = User::factory()->create();
    foreach (range(1, 22) as $i) {
        $this->travel(1)->minutes();
        bellRow($ann, "Note {$i}");
    }
    $ann->notify(new PlainDatabaseNotification);
    $this->actingAs($ann);

    $bell = Livewire::test(DatabaseNotifications::class)->assertDontSee('Note 22');

    // titles reach the browser as JSON (`@js`), each closed by an escaped quote
    $html = $bell->set('open', true)->html();
    $at = fn (string $title): int|false => strpos($html, $title.'\u0022');

    expect($at('Note 22'))->toBeInt()->toBeLessThan($at('Note 21'))
        ->and($at('Note 21'))->toBeLessThan($at('Note 3'))
        ->and($at('Note 2'))->toBeFalse()
        ->and($at('Note 1'))->toBeFalse()
        ->and($html)->not->toContain("Not Hata's")->toContain('data-test="hata-bell-more"')
        ->and(substr_count($html, 'data-test="hata-bell-item"'))->toBe(20);

    $html = $bell->call('loadMore')->html();

    expect(strpos($html, 'Note 1\u0022'))->toBeInt()
        ->and(substr_count($html, 'data-test="hata-bell-item"'))->toBe(22)
        ->and($html)->not->toContain('data-test="hata-bell-more"');
});

it('shows the empty state', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(DatabaseNotifications::class)->set('open', true)
        ->assertSee(__('hata::notifications.bell.empty'));
});

it('marks one as read and unread, and all as read', function () {
    $ann = User::factory()->create();
    $one = bellRow($ann, 'One');
    $two = bellRow($ann, 'Two');
    $this->actingAs($ann);

    $bell = Livewire::test(DatabaseNotifications::class)->set('open', true);

    $bell->call('markAsRead', $one->getKey())->assertViewHas('unreadCount', 1);
    expect($one->fresh()->read_at)->not->toBeNull();

    $bell->call('markAsUnread', $one->getKey())->assertViewHas('unreadCount', 2);
    expect($one->fresh()->read_at)->toBeNull();

    $bell->call('markAllNotificationsAsRead')->assertViewHas('unreadCount', 0);
    expect($two->fresh()->read_at)->not->toBeNull();
});

it('deletes one and clears all of the user\'s Hata rows, leaving the rest', function () {
    $ann = User::factory()->create();
    $bob = User::factory()->create();
    $one = bellRow($ann, 'One');
    bellRow($ann, 'Two');
    bellRow($bob, 'Bob\'s');
    $ann->notify(new PlainDatabaseNotification);
    $this->actingAs($ann);

    $bell = Livewire::test(DatabaseNotifications::class)->set('open', true);

    $bell->call('removeNotification', $one->getKey())->assertDontSee('One');
    expect(StoredNotification::query()->whereKey($one->getKey())->exists())->toBeFalse();

    $bell->call('clearNotifications')->assertSee(__('hata::notifications.bell.empty'));
    expect(StoredNotification::query()->where('notifiable_id', $ann->getKey())->pluck('type')->all())->not->toContain('hata')
        ->and(StoredNotification::query()->where('notifiable_id', $ann->getKey())->count())->toBe(1)
        ->and(StoredNotification::query()->where('notifiable_id', $bob->getKey())->count())->toBe(1);
});

it('marks all as read without touching another format', function () {
    $ann = User::factory()->create();
    bellRow($ann, 'One');
    $ann->notify(new PlainDatabaseNotification);
    $this->actingAs($ann);

    Livewire::test(DatabaseNotifications::class)->call('markAllNotificationsAsRead');

    expect(StoredNotification::query()->where('type', '!=', 'hata')->sole()->read_at)->toBeNull();
});

it('refreshes on the changed event', function () {
    $ann = User::factory()->create();
    $this->actingAs($ann);

    $bell = Livewire::test(DatabaseNotifications::class)->assertViewHas('unreadCount', 0);
    bellRow($ann, 'Later');

    $bell->dispatch(DatabaseNotifications::CHANGED_EVENT)->assertViewHas('unreadCount', 1);
});

it('polls only at an interval it is given, and not at all by default', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(DatabaseNotifications::class)->assertDontSeeHtml('wire:poll');
    Livewire::test(DatabaseNotifications::class, ['pollingInterval' => '10s'])->assertSeeHtml('wire:poll.10s');
    Livewire::test(DatabaseNotifications::class, ['pollingInterval' => null])->assertDontSeeHtml('wire:poll');
});

it('refuses a polling interval Livewire cannot read', function () {
    (new Panel)->databaseNotificationsPolling('every minute');
})->throws(InvalidArgumentException::class);

it('draws each item through the shared item partial, with the stored text escaped as data', function () {
    $ann = User::factory()->create();
    Notification::make()->title('<img src=x onerror=alert(1)>')->body('</script><b>bold</b>')
        ->actions([Action::make('open')->url('/admin')])
        ->sendToDatabase($ann);
    $this->actingAs($ann);

    $html = Livewire::test(DatabaseNotifications::class)->set('open', true)->html();

    expect($html)->toContain('data-test="hata-notification"')
        ->not->toContain('<img src=x')
        ->not->toContain('<b>bold</b>')
        ->not->toContain('</script><b>');
});

it('drops a stored row that no longer passes the checks', function () {
    $ann = User::factory()->create();
    bellRow($ann, 'Good');
    DB::table('notifications')->insert([
        'id' => (string) Str::uuid(), 'type' => 'hata', 'notifiable_type' => $ann->getMorphClass(), 'notifiable_id' => $ann->getKey(),
        'data' => json_encode(['title' => 'Evil', 'format' => 'hata', 'actions' => [['name' => 'x', 'url' => 'javascript:alert(1)']]]),
        'read_at' => null, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->actingAs($ann);

    Livewire::test(DatabaseNotifications::class)->set('open', true)
        ->assertSee('Good')
        ->assertDontSee('Evil')
        ->assertDontSee('javascript:');
});

it('draws the bell in the top navigation layout too', function () {
    app(Panels::class)->get('admin')->topNavigation();
    $this->actingAs(User::factory()->withRole('super-admin')->create());

    $html = $this->get(route('admin.dashboard'))->assertOk()->assertSee('data-test="panel-top-navigation"', false)->getContent();

    expect(substr_count($html, 'data-test="hata-bell-button"'))->toBe(1);
});

it('keeps mark-all and clear reachable when the only unread rows are ones the list drops', function () {
    $ann = User::factory()->create();
    DB::table('notifications')->insert([
        'id' => (string) Str::uuid(), 'type' => 'hata', 'notifiable_type' => $ann->getMorphClass(), 'notifiable_id' => $ann->getKey(),
        'data' => json_encode(['title' => 'Evil', 'format' => 'hata', 'actions' => [['name' => 'x', 'url' => 'javascript:alert(1)']]]),
        'read_at' => null, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->actingAs($ann);

    $bell = Livewire::test(DatabaseNotifications::class)->set('open', true)
        ->assertSeeHtml('data-test="hata-bell-badge"')
        ->assertSeeHtml('data-test="hata-bell-mark-all"')
        ->assertSeeHtml('data-test="hata-bell-clear"');

    $bell->call('markAllNotificationsAsRead')
        ->assertDontSeeHtml('data-test="hata-bell-badge"')
        ->assertDontSeeHtml('data-test="hata-bell-mark-all"')
        ->assertSeeHtml('data-test="hata-bell-clear"');

    $bell->call('clearNotifications')->assertDontSeeHtml('data-test="hata-bell-clear"');
    expect(StoredNotification::query()->count())->toBe(0);
});

it('registers the icons once per list, not per row', function () {
    $ann = User::factory()->create();
    bellRow($ann, 'One');
    bellRow($ann, 'Two');
    Notification::make()->title('Three')->icon('truck')->sendToDatabase($ann);
    Notification::make()->title('Four')->icon('truck')->sendToDatabase($ann);
    Notification::make()->title('Five')->success()->sendToDatabase($ann); // a status icon: the toast stack prints it
    $this->actingAs($ann);

    $html = Livewire::test(DatabaseNotifications::class)->set('open', true)->html();

    expect(substr_count($html, 'hataBellIcons('))->toBe(1)
        ->and(substr_count($html, '\u003Csvg'))->toBe(1)
        ->and($html)->toContain('outline:truck')
        ->not->toContain('outline:check-circle');
});

it('keeps the admin and the Maintenance page open before the notifications table exists, and reports it once', function () {
    Exceptions::fake();
    $admin = User::factory()->withRole('super-admin')->create();
    Schema::drop('notifications');
    $this->actingAs($admin);

    $this->get(route('admin.dashboard'))->assertOk()->assertSee('data-test="hata-bell-button"', false)
        ->assertDontSee('data-test="hata-bell-badge"', false);
    $this->get(route('admin.pages.maintenance-actions'))->assertOk()->assertSee('data-test="hata-bell-button"', false);

    Livewire::test(DatabaseNotifications::class)->set('open', true)
        ->assertSeeHtml('data-test="hata-bell-empty"')
        ->call('markAllNotificationsAsRead')
        ->call('clearNotifications')
        ->call('markAsRead', (string) Str::uuid())
        ->assertOk();

    Exceptions::assertReported(fn (QueryException $e): bool => str_contains($e->getMessage(), 'notifications'));
    Exceptions::assertReportedCount(1);
})->skip(fn () => DB::getDriverName() !== 'sqlite', 'Dropping a table ends the test transaction on this driver.');

it('offers mark-all and clear only once the flyout is open, not above the loading spinner', function () {
    $ann = User::factory()->create();
    bellRow($ann, 'Unread one');
    $this->actingAs($ann);

    Livewire::test(DatabaseNotifications::class)
        ->assertSeeHtml('data-test="hata-bell-loading"')
        ->assertDontSeeHtml('data-test="hata-bell-mark-all"')
        ->assertDontSeeHtml('data-test="hata-bell-clear"')
        ->set('open', true)
        ->assertSeeHtml('data-test="hata-bell-mark-all"')
        ->assertSeeHtml('data-test="hata-bell-clear"');
});
