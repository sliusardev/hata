<?php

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
