<?php

use Hata\Actions\Action;
use Hata\Notifications\Notification;
use PHPUnit\Framework\AssertionFailedError;

it('builds a notification with Filament\'s names and turns it into an array', function () {
    $notification = Notification::make('n1')
        ->title('Saved')
        ->body('The page was saved.')
        ->success()
        ->seconds(3)
        ->actions([Action::make('view')->label('View')->url('/admin/pages/1')]);

    expect($notification->toArray())->toBe([
        'id' => 'n1',
        'title' => 'Saved',
        'body' => 'The page was saved.',
        'status' => 'success',
        'icon' => 'check-circle',
        'iconColor' => 'success',
        'color' => null,
        'duration' => 3000,
        'actions' => [Action::make('view')->label('View')->url('/admin/pages/1')->toArray()],
    ]);
});

it('gives every status its icon and colour, and lets icon() and iconColor() override them', function (string $status, string $icon) {
    expect(Notification::make()->title('x')->{$status}()->toArray())
        ->icon->toBe($icon)
        ->iconColor->toBe($status)
        ->status->toBe($status);

    expect(Notification::make()->title('x')->status($status)->icon('bell')->iconColor('gray')->toArray())
        ->icon->toBe('bell')
        ->iconColor->toBe('gray');
})->with([
    ['success', 'check-circle'],
    ['warning', 'exclamation-triangle'],
    ['danger', 'x-circle'],
    ['info', 'information-circle'],
]);

it('defaults to a random ULID id, no icon and 6 seconds', function () {
    $array = Notification::make()->title('Hello')->toArray();

    expect($array['id'])->toMatch('/^[0-9A-HJKMNP-TV-Z]{26}$/')
        ->and($array['icon'])->toBeNull()
        ->and($array['status'])->toBeNull()
        ->and($array['duration'])->toBe(6000)
        ->and(Notification::make()->title('a')->getId())->not->toBe(Notification::make()->title('a')->getId());
});

it('sets the lifetime by milliseconds, seconds or as persistent', function () {
    expect(Notification::make()->duration(2500)->getDuration())->toBe(2500)
        ->and(Notification::make()->seconds(1.5)->getDuration())->toBe(1500)
        ->and(Notification::make()->persistent()->getDuration())->toBe('persistent')
        ->and(Notification::make()->duration('persistent')->getDuration())->toBe('persistent');
});

it('refuses a lifetime that is neither a positive number nor persistent', function (int|string $duration) {
    Notification::make()->duration($duration);
})->with([0, -5, 'forever'])->throws(InvalidArgumentException::class);

it('evaluates closures for the title and body only when turned into an array', function () {
    $calls = 0;
    $notification = Notification::make()->title(function () use (&$calls) {
        $calls++;

        return 'Late';
    })->body(fn () => 'Body');

    expect($calls)->toBe(0);

    expect($notification->toArray())->title->toBe('Late')->body->toBe('Body')
        ->and($calls)->toBe(1);
});

it('round-trips through toArray and fromArray', function () {
    $notification = Notification::make('n2')
        ->title('Export ready')
        ->body('12 rows')
        ->info()
        ->color('info')
        ->persistent()
        ->actions([
            Action::make('download')->label('Download')->button()->icon('arrow-down-tray')->color('primary')->url('https://example.com/file.csv', true),
            Action::make('dismiss')->label('Dismiss')->close(),
        ]);

    $array = $notification->toArray();

    expect(Notification::fromArray($array)->toArray())->toBe($array)
        ->and(Notification::fromArray(json_decode(json_encode($array), true))->toArray())->toBe($array);
});

it('refuses an icon name that is not a plain Flux name', function (string $icon) {
    Notification::make()->title('x')->icon($icon)->toArray();
})->with(['<svg>', 'check circle', 'Check', '../x', 'x"onload'])->throws(InvalidArgumentException::class);

it('refuses a colour or status outside the palette', function (Closure $build) {
    $build(Notification::make()->title('x'))->toArray();
})->with([
    'colour' => [fn (Notification $n) => $n->color('red; background:url(x)')],
    'icon colour' => [fn (Notification $n) => $n->iconColor('pink')],
    'status' => [fn (Notification $n) => $n->status('fatal')],
])->throws(InvalidArgumentException::class);

it('refuses to send a notification with neither title nor body', function () {
    Notification::make()->success()->send();
})->throws(LogicException::class);

it('makes a danger toast from a refusal, with a generic title when its message is blank', function () {
    expect(Notification::refused(new RuntimeException('Not this one'))->toArray())
        ->title->toBe('Not this one')
        ->status->toBe('danger')
        ->and(Notification::refused('Not these')->getTitle())->toBe('Not these')
        ->and(Notification::refused(new RuntimeException(''))->getTitle())->toBe(__('hata::notifications.refused'))
        ->and(Notification::refused('  ')->getTitle())->toBe(__('hata::notifications.refused'))
        ->and(Notification::refused()->getTitle())->toBe(__('hata::notifications.refused'));

    Notification::refused(new RuntimeException(''))->send();

    Notification::assertNotified(__('hata::notifications.refused'));
});

it('sends a toast onto the session list', function () {
    Notification::make('a')->title('First')->send();
    Notification::make('b')->body('Second')->danger()->send();

    $list = session(Notification::SESSION_KEY);

    expect(collect($list)->pluck('notification.id')->all())->toBe(['a', 'b'])
        ->and($list[1]['notification']['status'])->toBe('danger')
        ->and($list[0]['token'])->toBeString()->not->toBe($list[1]['token']);
});

it('gives every send its own delivery token, so the same id sent twice is two toasts', function () {
    $notification = Notification::make('export-ready')->title('Export ready');

    $notification->send();
    $notification->send();

    $list = session(Notification::SESSION_KEY);

    expect($list)->toHaveCount(2)
        ->and(collect($list)->pluck('notification.id')->unique()->all())->toBe(['export-ready'])
        ->and($list[0]['token'])->not->toBe($list[1]['token']);
});

it('asserts what was sent in the test, by any, by title or by the whole notification', function () {
    Notification::assertNotNotified();

    Notification::make()->title('Saved')->body('Done')->success()->send();

    Notification::assertNotified();
    Notification::assertNotified('Saved');
    Notification::assertNotNotified('Deleted');
    Notification::assertNotified(Notification::make()->title('Saved')->body('Done')->success());
    Notification::assertNotNotified(Notification::make()->title('Saved')->body('Other')->success());
});

it('asserts by a closure over the notification\'s array', function () {
    Notification::make()->title('Saved')->warning()->send();

    Notification::assertNotified(fn (array $toast): bool => $toast['status'] === 'warning');
    Notification::assertNotNotified(fn (array $toast): bool => $toast['status'] === 'danger');
});

it('fails the assertion when nothing matches', function () {
    Notification::make()->title('Saved')->send();

    Notification::assertNotified('Deleted');
})->throws(AssertionFailedError::class);

it('fails the negative assertion when one matches', function () {
    Notification::make()->title('Saved')->send();

    Notification::assertNotNotified('Saved');
})->throws(AssertionFailedError::class);
