<?php

use Hata\Support\Admin\AdminPath;

it('accepts the default and a hyphenated path', function (string $path) {
    config(['hata.admin.path' => $path]);

    expect(AdminPath::resolve())->toBe($path);
})->with(['admin', 'cp-7f3k', 'x1']);

it('refuses an invalid admin path', function (mixed $path) {
    config(['hata.admin.path' => $path]);

    expect(fn () => AdminPath::resolve())->toThrow(InvalidArgumentException::class, 'HATA_ADMIN_PATH');
})->with(['', 'a/b', 'Admin', 'en', 'login', 'settings', 'livewire', '-x', null]);

it('refuses a language prefix variant, shipped or the site\'s own', function (string $path) {
    config(['hata.content.prefixes' => ['de' => ['ger']], 'hata.admin.path' => $path]);

    expect(fn () => AdminPath::resolve())->toThrow(InvalidArgumentException::class, 'it is a language prefix variant');
})->with(['ua', 'jp', 'ger']);
