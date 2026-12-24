<?php

use Hata\Hata;
use Hata\Outbox\Layouts;

require_once __DIR__.'/../../fixtures/Outbox/helpers.php';

beforeEach(fn () => bootOutbox());

it('writes a site\'s layout from a ready one and never over a file', function () {
    $folder = app(Layouts::class)->folder('reviews.new-team');

    test()->artisan('hata:mail-layout', ['message' => 'reviews.new-team', 'name' => 'compact', '--from' => 'full'])->assertSuccessful();

    expect(file_get_contents("{$folder}/compact.blade.php"))->toContain('<x-hata::mail.frame')
        ->and(is_file("{$folder}/compact-text.blade.php"))->toBeTrue()
        ->and(app(Layouts::class)->options(Hata::outbox()->message('reviews.new-team')))->toHaveKey('compact');

    file_put_contents("{$folder}/compact.blade.php", 'mine');
    test()->artisan('hata:mail-layout', ['message' => 'reviews.new-team', 'name' => 'compact'])->assertFailed();

    expect(file_get_contents("{$folder}/compact.blade.php"))->toBe('mine');
});

it('refuses an unknown message, a bad name and an unknown layout to copy', function (array $arguments) {
    test()->artisan('hata:mail-layout', $arguments)->assertFailed();

    expect(glob(config('hata.outbox.layouts_path').'/*/*'))->toBe([]);
})->with([
    [['message' => 'reviews.gone', 'name' => 'compact']],
    [['message' => 'reviews.new-team', 'name' => '../x']],
    [['message' => 'reviews.new-team', 'name' => 'mine-text']],
    [['message' => 'reviews.new-team', 'name' => 'compact', '--from' => 'none']],
]);
