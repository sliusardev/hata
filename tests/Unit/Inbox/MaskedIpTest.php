<?php

use Hata\Inbox\MaskedIp;

it('keeps the network of an address and drops the visitor', function (?string $ip, ?string $masked) {
    expect(MaskedIp::of($ip))->toBe($masked);
})->with([
    'IPv4, /24' => ['203.0.113.77', '203.0.113.0'],
    'IPv6, /48' => ['2001:db8:1:2::1', '2001:db8:1::'],
    'IPv4 written as IPv6' => ['::ffff:203.0.113.77', '203.0.113.0'],
    'none' => [null, null],
    'not an address' => ['unknown', null],
]);

it('tells visitors apart by the address, of IPv6 by the network', function (?string $ip, string $visitor) {
    expect(MaskedIp::visitor($ip))->toBe($visitor);
})->with([
    'IPv4, whole' => ['203.0.113.77', '203.0.113.77'],
    'IPv6, /64' => ['2001:db8:1:2:3::1', '2001:db8:1:2::'],
    'IPv4 written as IPv6' => ['::ffff:203.0.113.77', '203.0.113.77'],
    'none' => [null, ''],
    'not an address' => ['unknown', ''],
]);
