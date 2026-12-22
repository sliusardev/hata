<?php

use Hata\Models\Entry;
use Hata\Models\UrlRedirect;
use Hata\Redirects\Redirects;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    redirectsSite(prefixed: false);
});

function redirectsSite(bool $prefixed): void
{
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'uk', 'active' => true, 'prefix' => 'ua'], ['code' => 'en', 'active' => true, 'prefix' => 'en']],
        'content_default_locale' => 'uk',
        'content_prefix_default' => $prefixed,
    ]);
}

function redirectFrom(string $source, string $target = '/new', array $also = []): UrlRedirect
{
    return UrlRedirect::create(['source' => $source, 'target' => $target, ...$also]);
}

test('every kind of miss is redirected', function (string $address, string $source) {
    redirectFrom($source);

    $this->get($address)->assertStatus(301)->assertRedirect('/new')->assertHeader('Cache-Control', 'no-cache, private');
    $this->call('HEAD', $address)->assertStatus(301);
})->with([
    'the content wildcard' => ['/old-page', '/old-page'],
    'a trailing slash' => ['/old-page/', '/old-page'],
    'a file name' => ['/page.html', '/page.html'],
    'a static file' => ['/files/price.pdf', '/files/price.pdf'],
    'capital letters' => ['/Old/Page', '/Old/Page'],
    'another alphabet' => ['/%D0%BF%D1%80%D0%BE', '/про'],
    'another language' => ['/en/old', '/en/old'],
    'a language that is off' => ['/de/old', '/de/old'],
    'a query' => ['/shop.php?b=2&a=1', '/shop.php?a=1&b=2'],
]);

test('a miss in a route of the site is redirected', function () {
    Route::get('/product/{id}', fn () => abort(404));
    redirectFrom('/product/5');

    $this->get('/product/5')->assertRedirect('/new');
    $this->get('/product/6')->assertNotFound();
});

test('the redirect with the query wins, and the visitor\'s query goes along with the path alone', function () {
    redirectFrom('/old', '/by-path');
    redirectFrom('/old?id=5', '/by-query');
    redirectFrom('/own', '/target?x=1');

    $this->get('/old?id=5')->assertRedirect('/by-query');
    $this->get('/old?utm=a')->assertRedirect('/by-path?utm=a');
    $this->get('/own?utm=a')->assertRedirect('/target?x=1');
});

test('a page that opens wins and costs nothing', function () {
    redirectFrom('/about');
    $this->get('/about')->assertRedirect('/new');

    $page = Entry::factory()->page()->published()->inLocale('uk')->create(['slug' => 'about', 'path' => 'about']);

    DB::enableQueryLog();
    $this->get('/about')->assertOk();
    expect(collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'url_redirects')))->toBeEmpty();

    // a draft answers as if nothing were there
    $page->update(['status' => 'draft']);
    $this->get('/about')->assertRedirect('/new');
});

test('a miss costs one query', function () {
    DB::enableQueryLog();
    $this->get('/page.html')->assertNotFound();

    expect(DB::getQueryLog())->toHaveCount(1);
});

test('what is not a public read is left alone', function () {
    redirectFrom('/admin/nope');
    redirectFrom('/f/nope/more');
    redirectFrom('/old');
    redirectFrom('/off', also: ['is_active' => false]);

    $this->get('/f/nope/more')->assertNotFound();
    $this->getJson('/old')->assertNotFound();
    $this->get('/off')->assertNotFound();
    expect($this->post('/old')->isRedirect())->toBeFalse()
        ->and((string) $this->get('/admin/nope')->headers->get('Location'))->not->toBe('http://localhost/new');
});

test('an old address without the language\'s prefix takes one hop', function () {
    redirectsSite(prefixed: true);
    redirectFrom('/old', '/ua/new');
    redirectFrom('/about', '/ua/new');
    Entry::factory()->page()->published()->inLocale('uk')->create(['slug' => 'about', 'path' => 'about']);

    $this->get('/old')->assertRedirect('/ua/new');
    $this->get('/about')->assertRedirect('/ua/about');
    $this->get('/unknown')->assertRedirect('/ua/unknown');
});

test('an old address with a prefix the site does not use takes one hop', function () {
    redirectFrom('/ua/old');

    $this->get('/ua/old')->assertRedirect('/new');
});

test('the old site\'s index.php is redirected, not taken for the home page', function () {
    redirectFrom('/index.php?id=5');
    // as PHP-FPM hands it over; the test client's own requests know no script
    $visit = fn (int $id) => app(Kernel::class)->handle(new Request(['id' => $id], server: [
        'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => "/index.php?id={$id}", 'QUERY_STRING' => "id={$id}", 'HTTP_HOST' => 'localhost',
        'SCRIPT_NAME' => '/index.php', 'SCRIPT_FILENAME' => '/srv/public/index.php', 'PHP_SELF' => '/index.php',
    ]));

    expect($visit(6)->getStatusCode())->toBe(200)
        ->and($visit(5)->headers->get('Location'))->toEndWith('/new');
});

test('an address a browser would take for another site never comes out', function (string $address) {
    redirectFrom('/old');

    $location = (string) $this->get($address)->headers->get('Location');
    expect($location === '' || str_starts_with($location, 'http://localhost/'))->toBeTrue();
})->with(['//evil.com', '/%5Cevil.com', '/old%0d%0aX:1', '/old?//evil.com', '/old?a=%0d%0aX:1']);

test('a target in another alphabet is sent encoded', function () {
    redirectFrom('/old', '/про нас');

    expect($this->get('/old')->headers->get('Location'))->toBe('http://localhost/%D0%BF%D1%80%D0%BE%20%D0%BD%D0%B0%D1%81');
});

test('a hit is counted and the status is the redirect\'s', function () {
    $redirect = redirectFrom('/old', also: ['status' => 302]);

    $this->get('/old')->assertStatus(302);
    $this->get('/old');

    expect($redirect->refresh()->hits)->toBe(2)->and($redirect->last_hit_at)->not->toBeNull();
});

test('without the table a miss is still a 404', function () {
    Schema::drop('url_redirects');

    $this->get('/old')->assertNotFound();
});

test('a moved site\'s list answers with one redirect to a page that opens', function () {
    Entry::factory()->page()->published()->inLocale('uk')->create(['slug' => 'menu', 'path' => 'menu']);
    app(Redirects::class)->put(collect(range(1, 305))->mapWithKeys(fn (int $n): array => ["/dish/{$n}.html" => '/menu'])->all());

    foreach (range(1, 305) as $n) {
        $this->get("/dish/{$n}.html")->assertStatus(301)->assertRedirect('/menu');
    }

    $this->get('/menu')->assertOk();
});

test('a visitor\'s query never breaks the redirect', function (bool $prefixed, string $query) {
    redirectsSite($prefixed);
    redirectFrom('/old');
    Exceptions::fake();

    $location = (string) $this->get('/old?'.$query)->assertStatus(301)->headers->get('Location');

    expect($location)->toStartWith('http://localhost/new')->not->toContain('\\');
    Exceptions::assertNothingReported();
})->with([false, true])->with(['a=x%5Cy', 'a='.str_repeat('b', 2100), 'q=%FF', 'q=%0A']);

test('a pair that a change of the prefix turned into a circle leaves the 404', function () {
    redirectFrom('/old', '/en/x');
    UrlRedirect::query()->toBase()->update(['target' => '/ua/old']);

    $this->get('/old')->assertNotFound();
});

test('an address that only begins like Livewire\'s is redirected', function () {
    redirectFrom('/livewire-guide');

    $this->get('/livewire-guide')->assertRedirect('/new');
});
