<?php

use Hata\Models\Entry;
use Hata\Models\UrlRedirect;
use Hata\Redirects\InvalidAddress;
use Hata\Redirects\NewAddress;
use Hata\Redirects\OldAddress;
use Hata\Redirects\Redirects;
use Hata\Redirects\RowState;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * @return array<string, string> old => new, as stored
 */
function storedRedirects(): array
{
    return UrlRedirect::query()->orderBy('id')->pluck('target', 'source')->all();
}

function refusedFor(Closure $save): ?string
{
    try {
        $save();
    } catch (InvalidAddress $refused) {
        return $refused->reason;
    }

    return null;
}

test('an old address is read in one form', function (string $typed, string $read) {
    expect(OldAddress::parse($typed)->text())->toBe($read)
        ->and(OldAddress::parse($read)->text())->toBe($read);
})->with([
    ['/old', '/old'],
    [' old/ ', '/old'],
    ['//old///page//', '/old/page'],
    ['/Old/Page.html', '/Old/Page.html'],
    ['/%D0%BF%D1%80%D0%BE', '/про'],
    ['/a%20b', '/a%20b'],
    ['/a b', '/a%20b'],
    ['/100%', '/100%25'],
    ['/a%3Fb', '/a%3Fb'],
    ['/page#part', '/page'],
    ['/index.php?id=5&cat=2', '/index.php?cat=2&id=5'],
    ['/s?q=%D0%B0+b&e=', '/s?e&q=а%20b'],
    ['/s?', '/s'],
    ['http://localhost/old?x=1', '/old?x=1'],
    ['https://www.localhost/old', '/old'],
    ['http://localhost', '/'],
]);

test('an old address that is not one of this site is refused', function (string $typed, string $reason) {
    expect(refusedFor(fn () => OldAddress::parse($typed)))->toBe($reason);
})->with([
    ['', 'source_empty'],
    ['https://other.example/old', 'other_site'],
    ['/old%0Apage', 'source_invalid'],
    ['/%FF', 'source_invalid'],
    ['/'.str_repeat('a', 2048), 'too_long'],
]);

test('a new address is a path or a full address', function (string $typed, string $read) {
    expect(NewAddress::parse($typed)->text)->toBe($read);
})->with([
    ['/new/?a=1#top', '/new/?a=1#top'],
    ['http://localhost/new', '/new'],
    ['https://shop.example/a?b=1', 'https://shop.example/a?b=1'],
]);

test('a new address a browser may read as another one is refused', function (string $typed) {
    expect(refusedFor(fn () => NewAddress::parse($typed)))->toBe('target_invalid');
})->with(['about', '//evil.com', '/\\evil.com', '\\\\evil.com', "/new\nX: 1", "/new\n", 'javascript:alert(1)', 'ftp://a.example', 'https://', 'https:///evil.com', 'https://localhost@evil.com', 'http://localhost//evil.com', '/x/../dot', '/x/%2e%2E/dot', '/x%0Ay', '/%FF']);

test('a saved redirect is one hop long, whichever is saved first', function () {
    UrlRedirect::create(['source' => '/b', 'target' => '/c']);
    UrlRedirect::create(['source' => '/a', 'target' => '/b']);
    UrlRedirect::create(['source' => '/c', 'target' => 'https://shop.example/c']);

    expect(storedRedirects())->toBe([
        '/b' => 'https://shop.example/c',
        '/a' => 'https://shop.example/c',
        '/c' => 'https://shop.example/c',
    ]);
});

test('a chain keeps the queries as a visitor would carry them', function () {
    UrlRedirect::create(['source' => '/a', 'target' => '/b?x=1#top']);
    UrlRedirect::create(['source' => '/b', 'target' => '/c']);
    UrlRedirect::create(['source' => '/d', 'target' => '/e?x=1']);
    UrlRedirect::create(['source' => '/e?x=1', 'target' => '/f']);

    expect(storedRedirects())->toMatchArray(['/a' => '/c?x=1', '/d' => '/f']);
});

test('a pair that goes round in a circle or repeats is refused and changes nothing', function () {
    UrlRedirect::create(['source' => '/a', 'target' => '/b']);
    UrlRedirect::create(['source' => '/x', 'target' => '/y?z=1']);
    $before = storedRedirects();

    expect(refusedFor(fn () => UrlRedirect::create(['source' => '/b', 'target' => '/a'])))->toBe('loop')
        ->and(refusedFor(fn () => UrlRedirect::create(['source' => '/s', 'target' => '/s/'])))->toBe('same')
        ->and(refusedFor(fn () => UrlRedirect::create(['source' => '/s', 'target' => '/s?a=1'])))->toBe('loop')
        ->and(refusedFor(fn () => UrlRedirect::create(['source' => '/y', 'target' => '/x'])))->toBe('loop')
        ->and(refusedFor(fn () => UrlRedirect::create(['source' => '/a/', 'target' => '/other'])))->toBe('repeated')
        ->and(storedRedirects())->toBe($before);
});

test('a redirect is edited without meeting itself', function () {
    $redirect = UrlRedirect::create(['source' => '/a', 'target' => '/b']);
    $redirect->update(['source' => '/b', 'target' => '/a']);

    expect(storedRedirects())->toBe(['/b' => '/a']);
});

test('one that is off leads nothing on until it is switched on', function () {
    $off = UrlRedirect::create(['source' => '/b', 'target' => '/c', 'is_active' => false]);
    UrlRedirect::create(['source' => '/a', 'target' => '/b']);
    expect(storedRedirects()['/a'])->toBe('/b');

    $off->update(['is_active' => true]);
    expect(storedRedirects()['/a'])->toBe('/c');
});

test('a list is added with what is repeated and wrong told apart', function () {
    UrlRedirect::create(['source' => '/have', 'target' => '/new']);

    $pairs = [['/one', '/two'], ['/two', '/three'], ['/one/', '/four'], ['/have', '/new'], ['/three', '/one'], ['/bad', 'nowhere'], ['', '/x']];
    $checked = app(Redirects::class)->check($pairs);
    expect(UrlRedirect::count())->toBe(1);

    $list = app(Redirects::class)->put($pairs);

    expect($list)->toEqual($checked)
        ->and(array_map(fn ($row) => $row->state, $list->rows))->toBe([RowState::Added, RowState::Added, RowState::Repeated, RowState::Repeated, RowState::Wrong, RowState::Wrong, RowState::Wrong])
        ->and($list->rows[4]->problem)->toBe(__('hata::redirects.problems.loop'))
        ->and(storedRedirects())->toBe(['/have' => '/new', '/one' => '/three', '/two' => '/three']);
});

test('a list moves what was stored, may run again, and costs a few queries', function () {
    UrlRedirect::create(['source' => '/very-old', 'target' => '/p1']);
    $pairs = collect(range(1, 1200))->mapWithKeys(fn (int $n): array => ["/p{$n}" => "/new/{$n}"])->all();

    DB::enableQueryLog();
    expect(app(Redirects::class)->put($pairs)->count(RowState::Added))->toBe(1200)
        ->and(count(DB::getQueryLog()))->toBeLessThan(20)
        ->and(storedRedirects()['/very-old'])->toBe('/new/1')
        ->and(app(Redirects::class)->put($pairs)->count(RowState::Repeated))->toBe(1200)
        ->and(UrlRedirect::count())->toBe(1201);
});

test('a chain stops at a page that opens, and a circle through it is still refused', function () {
    Entry::factory()->page()->published()->create(['slug' => 'b', 'path' => 'b']);
    UrlRedirect::create(['source' => '/a1', 'target' => '/b']);
    UrlRedirect::create(['source' => '/b', 'target' => '/c']);
    UrlRedirect::create(['source' => '/a2', 'target' => '/b']);

    expect(storedRedirects())->toBe(['/a1' => '/b', '/b' => '/c', '/a2' => '/b'])
        ->and(refusedFor(fn () => UrlRedirect::create(['source' => '/c', 'target' => '/b'])))->toBe('loop');
});

test('a circle through a language\'s prefix is refused', function (bool $prefixed, string $source, string $target) {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'uk', 'active' => true, 'prefix' => 'ua']],
        'content_default_locale' => 'uk',
        'content_prefix_default' => $prefixed,
    ]);
    UrlRedirect::create(['source' => '/b', 'target' => '/a']);

    expect(refusedFor(fn () => UrlRedirect::create(['source' => $source, 'target' => $target])))->toBe('loop');
})->with([[false, '/old', '/ua/old'], [true, '/ua/old', '/old'], [false, '/a', '/ua/b']]);

test('a site in a folder takes only what is under it for its own', function () {
    URL::forceRootUrl('https://ex.example/shop');

    expect(NewAddress::parse('https://ex.example/blog')->text)->toBe('https://ex.example/blog')
        ->and(NewAddress::parse('https://ex.example/shop')->text)->toBe('/')
        ->and(NewAddress::parse('https://ex.example/shop/a?b=1')->text)->toBe('/a?b=1')
        ->and(refusedFor(fn () => OldAddress::parse('https://ex.example/blog')))->toBe('other_site');
});

test('this site is known by its host in its own alphabet', function () {
    URL::forceRootUrl('https://'.idn_to_ascii('хата.укр'));

    expect(OldAddress::parse('https://хата.укр/old')->text())->toBe('/old');
})->skip(! function_exists('idn_to_ascii'), 'needs the intl extension');

test('a wrong target is said on the target', function () {
    try {
        NewAddress::parse('/x%0Ay');
    } catch (InvalidAddress $refused) {
        expect($refused->field)->toBe('target');
    }
});

test('a list that leads onto redirected addresses costs a few queries too', function () {
    app(Redirects::class)->put(collect(range(1, 600))->mapWithKeys(fn (int $n): array => ["/m{$n}.html" => "/n{$n}.html"])->all());

    DB::enableQueryLog();
    app(Redirects::class)->put(collect(range(1, 600))->mapWithKeys(fn (int $n): array => ["/k{$n}.html" => "/m{$n}.html"])->all());

    expect(count(DB::getQueryLog()))->toBeLessThan(20)->and(storedRedirects()['/k7.html'])->toBe('/n7.html');
});
