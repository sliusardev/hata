<?php

use Hata\Panels\AdminPanelProvider;
use Hata\Panels\Panel;
use Hata\Panels\PanelPath;

it('accepts the default and a hyphenated path', function (string $path) {
    config(['hata.panel.path' => $path]);

    expect(PanelPath::resolve((string) config('hata.panel.path'), 'admin'))->toBe($path);
})->with(['admin', 'cp-7f3k', 'x1']);

it('refuses an invalid admin path', function (mixed $path) {
    config(['hata.panel.path' => $path]);

    expect(fn () => PanelPath::resolve((string) config('hata.panel.path'), 'admin'))->toThrow(InvalidArgumentException::class, 'HATA_PANEL_PATH');
})->with(['', 'a/b', 'Admin', 'en', 'login', 'settings', 'livewire', '-x', null]);

it('refuses a language prefix variant, shipped or the site\'s own', function (string $path) {
    config(['hata.content.prefixes' => ['de' => ['ger']], 'hata.panel.path' => $path]);

    expect(fn () => PanelPath::resolve((string) config('hata.panel.path'), 'admin'))->toThrow(InvalidArgumentException::class, 'it is a language prefix variant');
})->with(['ua', 'jp', 'ger']);

it('refuses an admin path that is not a string, naming its type', function (mixed $path, string $type) {
    config(['hata.panel.path' => $path]);

    expect(fn () => PanelPath::configured())->toThrow(InvalidArgumentException::class, "HATA_PANEL_PATH (hata.panel.path) is invalid: \"{$type}\"")
        ->and(fn () => (new AdminPanelProvider)->panel(new Panel))->toThrow(InvalidArgumentException::class, 'HATA_PANEL_PATH');
})->with([
    'an array' => [['admin'], 'array'],
    'null' => [null, 'null'],
    'an integer' => [7, 'int'],
]);
