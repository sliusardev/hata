<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Livewire\Notifications\DatabaseNotifications;
use Hata\Notifications\DatabaseNotification;
use Hata\Notifications\Notification;
use Illuminate\Notifications\DatabaseNotification as StoredNotification;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use Tests\Fixtures\Notifications\SiteBellNotification;
use Tests\Fixtures\Notifications\ToastSender;

it('stores a notification for each user with the type hata and the format marker', function () {
    [$ann, $bob] = User::factory()->count(2)->create();

    Notification::make('n1')->title('Export ready')->body('3 rows')->success()
        ->actions([Action::make('download')->button()->url('/exports/1.csv')->markAsRead()])
        ->sendToDatabase([$ann, $bob]);

    $rows = StoredNotification::query()->orderBy('notifiable_id')->get();

    expect($rows)->toHaveCount(2)
        ->and($rows->pluck('type')->unique()->all())->toBe(['hata'])
        ->and($rows->pluck('notifiable_id')->all())->toBe([$ann->getKey(), $bob->getKey()])
        ->and($rows[0]->getKey())->not->toBe($rows[1]->getKey())
        ->and($rows[0]->data['format'])->toBe('hata')
        ->and($rows[0]->data['title'])->toBe('Export ready')
        ->and($rows[0]->data['body'])->toBe('3 rows')
        ->and($rows[0]->data['actions'][0]['url'])->toBe('/exports/1.csv')
        ->and($rows[0]->data['actions'][0]['shouldMarkAsRead'])->toBeTrue()
        ->and($rows[0]->read_at)->toBeNull();
});

it('accepts one model or a collection', function () {
    $ann = User::factory()->create();

    Notification::make()->title('One')->sendToDatabase($ann);
    Notification::make()->title('Many')->sendToDatabase(User::query()->whereKey($ann->getKey())->get());

    expect(StoredNotification::query()->count())->toBe(2);
});

it('gives the stored payload through getDatabaseMessage()', function () {
    $message = Notification::make('n2')->title('Hi')->warning()->getDatabaseMessage();

    expect($message)->toMatchArray(['id' => 'n2', 'title' => 'Hi', 'status' => 'warning', 'icon' => 'exclamation-triangle', 'format' => 'hata']);
});

it('refuses an empty notification for the database', function () {
    Notification::make()->sendToDatabase(User::factory()->create());
})->throws(LogicException::class);

it('works with Laravel\'s notification fake', function () {
    NotificationFacade::fake();
    $ann = User::factory()->create();

    Notification::make()->title('Faked')->sendToDatabase($ann);

    NotificationFacade::assertSentTo($ann, DatabaseNotification::class, fn (DatabaseNotification $n): bool => $n->data['title'] === 'Faked');
});

it('lets a site\'s own Laravel notification draw in the bell through ShowsInHataBell', function () {
    $ann = User::factory()->create();
    $ann->notify(new SiteBellNotification('Order shipped'));

    $row = StoredNotification::query()->sole();

    expect($row->type)->toBe('hata')
        ->and($row->data['format'])->toBe('hata')
        ->and($row->data['title'])->toBe('Order shipped');

    $this->actingAs($ann);
    Livewire::test(DatabaseNotifications::class)->set('open', true)->assertSee('Order shipped');
});

it('tells the bell to refresh when the current user is a recipient and the event is asked for', function () {
    $this->actingAs(User::factory()->create());
    Livewire::component('test-toast-sender', ToastSender::class);

    $dispatches = fn ($component): array => array_values(array_filter($component->effects['dispatches'] ?? [], fn (array $d): bool => $d['name'] === DatabaseNotifications::CHANGED_EVENT));

    expect($dispatches(Livewire::test(ToastSender::class)->call('sendToMe', true)))->toHaveCount(1)
        ->and($dispatches(Livewire::test(ToastSender::class)->call('sendToMe', false)))->toBe([]);
});

it('does not tell the bell to refresh for another user\'s notification', function () {
    $this->actingAs(User::factory()->create());
    $other = User::factory()->create();

    $component = Livewire::test(new class extends Component
    {
        public int $other = 0;

        public function send(): void
        {
            Notification::make()->title('For someone else')->sendToDatabase(User::query()->findOrFail($this->other), isEventDispatched: true);
        }

        public function render(): string
        {
            return '<div></div>';
        }
    })->set('other', $other->getKey())->call('send');

    expect(collect($component->effects['dispatches'] ?? [])->where('name', DatabaseNotifications::CHANGED_EVENT))->toBeEmpty();
});

it('creates Laravel\'s notifications table only when the site has none, and never drops it', function () {
    $migration = require dirname(__DIR__, 3).'/database/migrations/2026_12_18_000001_create_notifications_table.php';

    Schema::drop('notifications');
    $migration->up();

    expect(Schema::hasTable('notifications'))->toBeTrue()
        ->and(Schema::hasColumns('notifications', ['id', 'type', 'notifiable_type', 'notifiable_id', 'data', 'read_at', 'created_at', 'updated_at']))->toBeTrue();

    $migration->up(); // the table is there (the host's or an earlier run): nothing happens
    $migration->down();

    expect(Schema::hasTable('notifications'))->toBeTrue();
});
