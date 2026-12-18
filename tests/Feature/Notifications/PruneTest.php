<?php

use App\Models\User;
use Hata\Notifications\Notification;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Notifications\DatabaseNotification as StoredNotification;
use Tests\Fixtures\Notifications\PlainDatabaseNotification;

it('deletes the Hata rows read over the configured days ago, and nothing else', function () {
    $ann = User::factory()->create();

    foreach (['old read', 'new read', 'old unread'] as $title) {
        Notification::make()->title($title)->sendToDatabase($ann);
    }
    $ann->notify(new PlainDatabaseNotification);

    $rows = StoredNotification::query()->get()->keyBy(fn (StoredNotification $row): string => $row->data['title']);
    $rows['old read']->forceFill(['read_at' => now()->subDays(31)])->save();
    $rows['new read']->forceFill(['read_at' => now()->subDays(29)])->save();
    $rows['old unread']->forceFill(['created_at' => now()->subDays(90)])->save();
    $rows["Not Hata's"]->forceFill(['read_at' => now()->subDays(90)])->save();

    $this->artisan('hata:notifications-prune')->assertSuccessful();

    expect(StoredNotification::query()->get()->map(fn (StoredNotification $row): string => $row->data['title'])->sort()->values()->all())
        ->toBe(["Not Hata's", 'new read', 'old unread']);
});

it('keeps everything when the setting is null', function () {
    config()->set('hata.notifications.prune_read_after_days', null);
    $ann = User::factory()->create();
    Notification::make()->title('kept')->sendToDatabase($ann);
    StoredNotification::query()->update(['read_at' => now()->subYears(2)]);

    $this->artisan('hata:notifications-prune')->assertSuccessful();

    expect(StoredNotification::query()->count())->toBe(1);
});

it('runs daily from Hata\'s schedule', function () {
    $events = collect(app(Schedule::class)->events())->filter(fn ($event): bool => str_contains((string) $event->command, 'hata:notifications-prune'));

    expect($events)->toHaveCount(1)->and($events->first()->expression)->toBe('0 0 * * *');
});

it('defaults to 30 days in the config', function () {
    expect(require dirname(__DIR__, 3).'/config/hata.php')->toHaveKey('notifications.prune_read_after_days', 30);
});

it('refuses a setting that is not a whole number of days, and deletes nothing', function (mixed $days) {
    config()->set('hata.notifications.prune_read_after_days', $days);
    Notification::make()->title('kept')->sendToDatabase(User::factory()->create());
    StoredNotification::query()->update(['read_at' => now()->subYears(2)]);

    $this->artisan('hata:notifications-prune')->assertFailed();

    expect(StoredNotification::query()->count())->toBe(1);
})->with(['a word' => 'thirty', 'negative' => -5, 'a fraction' => '1.5', 'empty' => '', 'true' => true, 'false' => false, 'a whole float' => 30.0, 'an array' => [[30]]]);

it('accepts the days as a numeric string', function () {
    config()->set('hata.notifications.prune_read_after_days', '30');
    Notification::make()->title('old')->sendToDatabase(User::factory()->create());
    StoredNotification::query()->update(['read_at' => now()->subDays(31)]);

    $this->artisan('hata:notifications-prune')->assertSuccessful();

    expect(StoredNotification::query()->count())->toBe(0);
});
