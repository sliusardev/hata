<?php

use Hata\Inbox\FormsPath;
use Hata\Models\Entry;
use Hata\Models\InboxForm;
use Hata\Support\Localization\ReservedSlugs;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

it('gives the address of a form by its key, with one query for a page', function () {
    $contact = InboxForm::factory()->create(['key' => 'contact']);
    $order = InboxForm::factory()->create(['key' => 'order']);
    DB::enableQueryLog();

    expect(hata_form_url('contact'))->toBe(url("/f/{$contact->code}"))
        ->and(hata_form_url('contact'))->toBe(url("/f/{$contact->code}"))
        ->and(hata_form_url('order'))->toBe(url("/f/{$order->code}"))
        ->and(DB::getQueryLog())->toHaveCount(1);
});

it('gives an empty string for an unknown key and warns once', function () {
    Log::spy();

    expect(hata_form_url('nope'))->toBe('')->and(hata_form_url('nope'))->toBe('');

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message): bool => str_contains($message, '[nope]'));
});

it('gives every form a random code of its own', function () {
    $codes = InboxForm::factory()->count(5)->create()->pluck('code');

    expect($codes->unique())->toHaveCount(5);
    $codes->each(fn (string $code) => expect($code)->toMatch('/^[A-Za-z0-9]{8}$/D'));

    expect(fn () => InboxForm::factory()->create(['code' => $codes[0]]))->toThrow(UniqueConstraintViolationException::class);
});

it('reserves the first segment, so no page can take it', function () {
    Entry::factory()->page()->published()->create(['title' => 'Taken', 'slug' => 'f', 'path' => 'f']);

    expect(app(ReservedSlugs::class)->contains('f'))->toBeTrue();
    $this->get('/f/abcdefgh')->assertStatus(405);
});

it('reads the host of an address in one way', function (string $address, ?string $host) {
    expect(InboxForm::hostOf($address))->toBe($host);
})->with([
    ['example.com:80', 'example.com'],
    [' https://user:secret@WWW.Example.com:8443/a?b@c ', 'example.com'],
    ['http://[::1]:80/', '[::1]'],
    ['https://приклад.укр/a', 'xn--80aikifvh.xn--j1amh'],
    ['https://', null],
    ['', null],
]);

it('refuses a path of the forms that would take other addresses', function (mixed $path) {
    config(['hata.forms.path' => $path]);

    expect(fn () => FormsPath::resolve())->toThrow(InvalidArgumentException::class);
})->with(['', null, 'a/b', 'uk', 'ua', 'account', 'login', 'media', 'admin']);
