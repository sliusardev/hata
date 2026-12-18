<?php

use App\Models\User;
use Hata\Livewire\Notifications\DatabaseNotifications;
use Hata\Notifications\Notification;
use Hata\Pages\BrowserCalls;
use Illuminate\Notifications\DatabaseNotification as StoredNotification;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Fixtures\Notifications\PlainDatabaseNotification;

function bobsRow(): StoredNotification
{
    $bob = User::factory()->create();
    Notification::make()->title('Bob\'s secret')->sendToDatabase($bob);

    return StoredNotification::query()->where('notifiable_id', $bob->getKey())->sole();
}

it('answers 404 and changes nothing for another user\'s notification', function (string $method, bool $read) {
    $row = bobsRow();
    $readAt = $read ? now()->subDay()->startOfSecond() : null;
    $row->forceFill(['read_at' => $readAt])->save();
    $this->actingAs(User::factory()->create());

    Livewire::test(DatabaseNotifications::class)->call($method, $row->getKey())->assertNotFound();

    $fresh = StoredNotification::query()->find($row->getKey());
    expect($fresh)->not->toBeNull()
        ->and($fresh->read_at?->getTimestamp())->toBe($readAt?->getTimestamp());
})->with([
    'mark as read an unread row' => ['markAsRead', false],
    'mark as unread a read row' => ['markAsUnread', true],
    'delete' => ['removeNotification', false],
]);

it('answers 404 for a row of another format, even the user\'s own', function (string $method) {
    $ann = User::factory()->create();
    $ann->notify(new PlainDatabaseNotification);
    $row = StoredNotification::query()->sole();
    $this->actingAs($ann);

    Livewire::test(DatabaseNotifications::class)->call($method, $row->getKey())->assertNotFound();

    expect(StoredNotification::query()->find($row->getKey()))->not->toBeNull()->read_at->toBeNull();
})->with(['markAsRead', 'markAsUnread', 'removeNotification']);

it('answers 404 for an unknown id', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(DatabaseNotifications::class)->call('markAsRead', 'no-such-id')->assertNotFound();
});

it('leaves other users\' rows alone on mark-all and clear', function () {
    $row = bobsRow();
    $this->actingAs(User::factory()->create());

    Livewire::test(DatabaseNotifications::class)->call('markAllNotificationsAsRead')->call('clearNotifications');

    expect(StoredNotification::query()->find($row->getKey()))->not->toBeNull()->read_at->toBeNull();
});

it('does not let the browser raise the page size', function () {
    $this->actingAs(User::factory()->create());

    expect(fn () => Livewire::test(DatabaseNotifications::class)->set('limit', 100000))->toThrow(CannotUpdateLockedPropertyException::class);
});

it('lets the browser call only the bell\'s actions', function () {
    $bell = new DatabaseNotifications;

    foreach (['markAsRead', 'markAsUnread', 'removeNotification', 'markAllNotificationsAsRead', 'clearNotifications', 'loadMore'] as $action) {
        BrowserCalls::guard($bell, $action);
    }

    expect(fn () => BrowserCalls::guard($bell, 'render'))->toThrow(MethodNotFoundException::class)
        ->and(fn () => BrowserCalls::guard($bell, 'mount'))->toThrow(MethodNotFoundException::class);
});
