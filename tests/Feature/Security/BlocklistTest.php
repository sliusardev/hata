<?php

use App\Models\User;
use Hata\Models\BlockedAddress;
use Hata\Models\SecurityEvent;
use Hata\Models\Setting;
use Hata\Security\AddressRefused;
use Hata\Security\Blocklist;
use Hata\Security\Network;
use Hata\Security\SecurityEventType;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

function block(string $network, ?DateTimeInterface $until = null): BlockedAddress
{
    return app(Blocklist::class)->add($network, 'A flood', $until, null);
}

it('writes a network down in one way', function (string $typed, ?string $network) {
    expect(Network::parse($typed)?->__toString())->toBe($network);
})->with([
    ['203.0.113.7', '203.0.113.7/32'],
    [' 203.0.113.7/24 ', '203.0.113.0/24'],
    ['203.0.113.255/25', '203.0.113.128/25'],
    ['2001:DB8:1:1::5', '2001:db8:1:1::5/128'],
    ['2001:db8:1:1::/64', '2001:db8:1:1::/64'],
    ['2001:db8:1:1:abcd::/64', '2001:db8:1:1::/64'],
    ['::ffff:203.0.113.7', '203.0.113.7/32'],
    ['::ffff:203.0.113.7/120', '203.0.113.0/24'],
    ['::ffff:203.0.113.7/64', null],
    ['203.0.113.7/33', null],
    ['203.0.113.7/', null],
    ['203.0.113.7/-1', null],
    ['203.0.113', null],
    ['example.com', null],
    ['', null],
]);

it('knows whom a block covers', function (string $network, string $ip, bool $blocked) {
    block($network);

    expect(app(Blocklist::class)->has($ip))->toBe($blocked);
})->with([
    ['203.0.113.7', '203.0.113.7', true],
    ['203.0.113.7', '203.0.113.8', false],
    ['203.0.113.0/24', '203.0.113.200', true],
    ['203.0.113.0/24', '::ffff:203.0.113.200', true],
    ['203.0.113.0/24', '203.0.114.1', false],
    ['203.0.0.0/16', '203.0.255.255', true],
    ['::ffff:203.0.113.0/120', '203.0.113.9', true],
    ['2001:db8:1:1::/64', '2001:db8:1:1:9:9:9:9', true],
    ['2001:db8:1:1::/64', '2001:db8:1:2::1', false],
    ['2001:db8::/32', '2001:db8:ffff::1', true],
    ['2001:db8::/32', '203.0.113.7', false],
]);

it('blocks nobody without an address', function (?string $ip) {
    block('203.0.113.0/24');

    expect(app(Blocklist::class)->has($ip))->toBeFalse();
})->with([null, '', 'nonsense']);

it('refuses what would lock out too many, or oneself, or the server', function (string $network, string $reason) {
    expect(fn () => app(Blocklist::class)->add($network, null, null, null, '203.0.113.50', '198.51.100.10'))
        ->toThrow(AddressRefused::class, 'hata::security.blocked.errors.'.$reason)
        ->and(BlockedAddress::query()->count())->toBe(0);
})->with([
    ['nonsense', 'invalid'],
    ['203.0.0.0/15', 'wide'],
    ['2001:db8::/31', 'wide'],
    ['::/0', 'wide'],
    ['203.0.113.50', 'own'],
    ['203.0.113.0/24', 'own'],
    ['::ffff:203.0.113.0/120', 'own'],
    ['198.51.100.0/24', 'server'],
    ['127.0.0.1', 'server'],
    ['::1', 'server'],
]);

it('takes an own IPv4 address written as an IPv6 one for what it is', function () {
    expect(fn () => app(Blocklist::class)->add('203.0.113.0/24', null, null, null, '::ffff:203.0.113.50'))->toThrow(AddressRefused::class);
});

it('holds a network once, with its latest term', function () {
    $user = User::factory()->create();
    block('203.0.113.7', now()->addHour());
    app(Blocklist::class)->add('203.0.113.7/32', 'Again', null, $user);

    $row = BlockedAddress::query()->sole();
    expect($row->until)->toBeNull()->and($row->reason)->toBe('Again')->and($row->user_id)->toBe($user->id)
        ->and(SecurityEvent::query()->where('type', SecurityEventType::AddressBlocked)->count())->toBe(2)
        ->and(SecurityEvent::query()->latest('id')->first()->data)->toBe(['network' => '203.0.113.7/32']);
});

it('ends by itself, and is swept away later', function () {
    block('203.0.113.7', now()->addHour());
    block('198.51.100.7');
    $this->travel(59)->minutes();
    expect(app(Blocklist::class)->has('203.0.113.7'))->toBeTrue();
    $this->travel(2)->minutes();
    expect(app(Blocklist::class)->has('203.0.113.7'))->toBeFalse();

    $this->artisan('hata:security-prune')->assertSuccessful();
    expect(BlockedAddress::query()->pluck('network')->all())->toBe(['198.51.100.7/32'])->and(app(Blocklist::class)->has('198.51.100.7'))->toBeTrue();
});

it('is told of by the site\'s settings, so a page costs no query', function () {
    block('203.0.113.0/24');
    app(Blocklist::class)->has('203.0.113.7');
    DB::enableQueryLog();

    expect(app(Blocklist::class)->has('203.0.113.7'))->toBeTrue()->and(DB::getQueryLog())->toBe([]);
});

it('comes back after the cache is cleared', function () {
    block('203.0.113.7');
    Cache::flush();
    app(SiteSettings::class)->apply();

    expect(app(Blocklist::class)->has('203.0.113.7'))->toBeTrue();
});

it('lets everybody in when what is stored cannot be read', function (mixed $value) {
    Setting::query()->create(['key' => Blocklist::SETTING, 'value' => $value]);
    app(SiteSettings::class)->apply();

    expect(app(Blocklist::class)->has('203.0.113.7'))->toBeFalse();
})->with(['not json', '"text"', '[1,2]']);

describe('a blocked visitor', function () {
    beforeEach(function () {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7']);
    });

    it('gets a bare 403 everywhere', function (string $method, string $address) {
        block('203.0.113.0/24');

        $response = $this->call($method, $address);

        $response->assertForbidden();
        expect($response->getContent())->toBe('Forbidden')->and($response->headers->getCookies())->toBe([])
            ->and((string) $response->headers->get('Cache-Control'))->toContain('no-store');
    })->with([['GET', '/'], ['GET', '/login'], ['POST', '/login'], ['POST', '/f/any'], ['POST', '/livewire/update'], ['GET', '/no-such-page'], ['GET', '/robots.txt']]);

    it('costs no query', function () {
        block('203.0.113.0/24');
        app(SiteSettings::class)->stored();
        DB::enableQueryLog();
        $this->get('/')->assertForbidden();

        expect(DB::getQueryLog())->toBe([]);
    });

    it('is known by the address a trusted proxy names', function () {
        config(['trustedproxy.proxies' => '*']);
        block('198.51.100.7');

        $this->withHeaders(['X-Forwarded-For' => '198.51.100.7'])->get('/login')->assertForbidden();
        $this->withHeaders(['X-Forwarded-For' => '198.51.100.8'])->get('/login')->assertOk();
    });

    it('is let in again by the command', function () {
        block('203.0.113.0/24');
        block('203.0.113.7');
        block('198.51.100.7');

        $this->artisan('hata:unblock', ['address' => '203.0.113.7'])->expectsOutputToContain('203.0.113.0/24')->assertSuccessful();

        $this->get('/login')->assertOk();
        expect(BlockedAddress::query()->pluck('network')->all())->toBe(['198.51.100.7/32'])
            ->and(SecurityEvent::query()->where('type', SecurityEventType::AddressUnblocked)->count())->toBe(2);

        $this->artisan('hata:unblock', ['address' => '203.0.113.7'])->expectsOutputToContain('not blocked')->assertSuccessful();
        $this->artisan('hata:unblock', ['address' => 'nonsense'])->assertFailed();
    });
});
