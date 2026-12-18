<?php

use Hata\Actions\Action;
use Hata\Notifications\Notification;

it('builds a notification action with Filament\'s names', function () {
    $action = Action::make('download')
        ->label('Download')
        ->icon('arrow-down-tray')
        ->color('primary')
        ->button()
        ->size('md')
        ->url('/exports/1', shouldOpenInNewTab: true)
        ->markAsRead()
        ->close()
        ->dispatch('export-opened', ['id' => 1]);

    expect($action->toArray())->toBe([
        'name' => 'download',
        'label' => 'Download',
        'icon' => 'arrow-down-tray',
        'color' => 'primary',
        'view' => 'button',
        'size' => 'md',
        'url' => '/exports/1',
        'shouldOpenUrlInNewTab' => true,
        'shouldMarkAsRead' => true,
        'shouldMarkAsUnread' => false,
        'shouldClose' => true,
        'event' => 'export-opened',
        'eventData' => ['id' => 1],
    ]);
});

it('defaults to a small link labelled by its name', function () {
    expect(Action::make('view_report')->toArray())
        ->label->toBe('View report')
        ->view->toBe('link')
        ->size->toBe('sm')
        ->url->toBeNull()
        ->shouldOpenUrlInNewTab->toBeFalse()
        ->shouldClose->toBeFalse()
        ->event->toBeNull();
});

it('opens a URL in a new tab through openUrlInNewTab()', function () {
    expect(Action::make('a')->url('/x')->openUrlInNewTab()->toArray()['shouldOpenUrlInNewTab'])->toBeTrue()
        ->and(Action::make('a')->button()->link()->toArray()['view'])->toBe('link')
        ->and(Action::make('a')->markAsUnread()->toArray()['shouldMarkAsUnread'])->toBeTrue();
});

it('evaluates a URL closure when turned into an array', function () {
    expect(Action::make('a')->url(fn () => '/late')->toArray()['url'])->toBe('/late');
});

it('round-trips through toArray and fromArray', function () {
    $array = Action::make('go')->label('Go')->icon('arrow-right')->color('success')->button()->size('xs')
        ->url('https://example.com/a?b=1#c', true)->markAsUnread()->close()->dispatch('went', ['to' => 'a'])->toArray();

    expect(Action::fromArray($array)->toArray())->toBe($array);
});

it('accepts web and relative addresses', function (string $url) {
    expect(Action::make('a')->url($url)->toArray()['url'])->toBe($url);
})->with([
    'https://example.com/x',
    'http://example.com',
    'HTTPS://EXAMPLE.COM/',
    '/admin/pages',
    'admin/pages?x=1',
    '?page=2',
    '#top',
    '//localhost/admin',
]);

it('refuses an address that could run script or leave for another host unannounced', function (string $url) {
    Action::make('a')->url($url);
})->with([
    'javascript:alert(1)',
    'JavaScript:alert(1)',
    ' javascript:alert(1)',
    "java\tscript:alert(1)",
    'data:text/html,<script>alert(1)</script>',
    'vbscript:x',
    '//evil.example/x',
    '/\\evil.example',
    '\\\\evil.example',
])->throws(InvalidArgumentException::class);

it('takes a mailto: or tel: address, which opens the visitor\'s own mail or phone app', function (string $url) {
    expect(Action::make('a')->url($url)->getUrl())->toBe($url);
})->with(['mailto:a@b.c', 'tel:+380441234567']);

it('refuses a bad address from a closure and from a stored array', function () {
    expect(fn () => Action::make('a')->url(fn () => 'javascript:alert(1)')->toArray())->toThrow(InvalidArgumentException::class)
        ->and(fn () => Action::fromArray(['name' => 'a', 'url' => 'javascript:alert(1)']))->toThrow(InvalidArgumentException::class);
});

it('refuses an icon, colour, size or view outside the allowed values', function (Closure $build) {
    $build(Action::make('a'))->toArray();
})->with([
    'icon' => [fn (Action $a) => $a->icon('<b>')],
    'colour' => [fn (Action $a) => $a->color('red')],
    'size' => [fn (Action $a) => $a->size('huge')],
    'view' => [fn (Action $a) => Action::fromArray([...$a->toArray(), 'view' => 'iframe'])],
])->throws(InvalidArgumentException::class);

it('refuses an event name that is not a plain name', function () {
    Action::make('a')->dispatch('x" onclick="y');
})->throws(InvalidArgumentException::class);

it('refuses the toast stack\'s own event, set directly or read back', function (Closure $build) {
    $build();
})->with([
    'dispatch' => [fn () => Action::make('a')->dispatch(Notification::EVENT, ['icons' => ['outline:x' => '<svg onload="y">']])],
    'fromArray' => [fn () => Action::fromArray(['name' => 'a', 'event' => 'hata-notify'])],
])->throws(InvalidArgumentException::class, 'filled only by the server');
