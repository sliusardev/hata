<?php

use Hata\Channels\HostResolver;
use Hata\Channels\PublicHttpAddress;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Tests\Fixtures\Inbox\FakeHostResolver;

// no application here: only the two things the class asks the container for
beforeEach(function () {
    $this->container = Container::getInstance();
    $container = new Container;
    $container->instance('config', new Repository(['hata' => ['forms' => ['allow_private_webhooks' => false]]]));
    $container->instance(HostResolver::class, new FakeHostResolver([
        'example.com' => ['2606:4700::1111', '93.184.216.34'],
        'six.test' => ['2606:4700::1111'],
        'xn--80aikifvh.xn--j1amh' => ['93.184.216.34'],
        'half.test' => ['93.184.216.34', '10.0.0.1'],
        'half6.test' => ['93.184.216.34', '::1'],
        'localhost' => ['127.0.0.1'],
        'meta.test' => ['169.254.169.254'],
        'nat64.test' => ['64:ff9b::7f00:1'],
        'broken.test' => ['nonsense'],
    ]));
    Container::setInstance($container);
});

afterEach(fn () => Container::setInstance($this->container));

it('takes a public address and pins what it checked', function (string $url, array $expected) {
    $address = PublicHttpAddress::resolve($url);

    expect([$address->url, $address->host, $address->port, $address->ip, $address->pin()])->toBe($expected);
})->with([
    'a name, IPv4 first' => ['https://Example.com/a?b=c#d', ['https://example.com/a?b=c', 'example.com', 443, '93.184.216.34', ['example.com:443:93.184.216.34']]],
    'a port' => ['http://example.com:8080', ['http://example.com:8080', 'example.com', 8080, '93.184.216.34', ['example.com:8080:93.184.216.34']]],
    'IPv6 only' => ['http://six.test/', ['http://six.test/', 'six.test', 80, '2606:4700::1111', ['six.test:80:[2606:4700::1111]']]],
    'an international name' => ['https://приклад.укр/', ['https://xn--80aikifvh.xn--j1amh/', 'xn--80aikifvh.xn--j1amh', 443, '93.184.216.34', ['xn--80aikifvh.xn--j1amh:443:93.184.216.34']]],
    'an IPv4 address' => ['http://8.8.8.8/', ['http://8.8.8.8/', '8.8.8.8', 80, '8.8.8.8', []]],
    'an IPv6 address' => ['http://[2606:4700::1111]:81/', ['http://[2606:4700::1111]:81/', '[2606:4700::1111]', 81, '2606:4700::1111', []]],
]);

it('refuses any other', function (string $url) {
    PublicHttpAddress::resolve($url);
})->throws(InvalidArgumentException::class)->with([
    'http://127.0.0.1', 'http://10.0.0.5', 'http://172.16.0.1', 'http://192.168.1.1', 'http://169.254.169.254', 'http://100.64.0.1',
    'http://0.0.0.0', 'http://224.0.0.1', 'http://255.255.255.255', 'http://192.88.99.1', 'http://198.18.0.1',
    'http://[::1]', 'http://[::]', 'http://[::ffff:127.0.0.1]', 'http://[::ffff:8.8.8.8]', 'http://[::127.0.0.1]', 'http://[::ffff:0:127.0.0.1]',
    'http://[64:ff9b::7f00:1]', 'http://[64:ff9b:1::7f00:1]', 'http://[2002:7f00:1::]', 'http://[2001:0:1::1]', 'http://[fe80::1]', 'http://[fe80::1%25en0]',
    'http://[fec0::1]', 'http://[fc00::1]', 'http://[ff02::1]', 'http://[3fff::1]', 'http://[5f00::1]', 'http://[2001:db8::1]',
    'http://2130706433', 'http://0177.0.0.1', 'http://0x7f000001', 'http://0x7f.0.0.1', 'http://127.1', 'http://127.0.0.1.', 'http://①②⑦.0.0.1', 'http://127。0。0。1',
    'http://localhost', 'http://meta.test', 'http://half.test', 'http://half6.test', 'http://nat64.test', 'http://broken.test', 'http://nowhere.test',
    'ftp://example.com', 'file:///etc/passwd', 'gopher://example.com', '//example.com', 'example.com', 'example.com:80', '', 'http://', 'http:///x',
    'http://user:pass@example.com', 'http://user@example.com', 'http://example.com:0', 'http://example.com:99999', "http://example.com/\r\nX: y", 'http://example.com\\@10.0.0.1/', 'http://a%2eb/', 'http://-a.test',
]);

it('never repeats the address in its message', function () {
    try {
        PublicHttpAddress::resolve('http://user:PASS@10.0.0.1/?key=KEY');
    } catch (InvalidArgumentException $exception) {
        expect($exception->getMessage())->not->toContain('PASS')->not->toContain('KEY')->and($exception->getPrevious())->toBeNull();

        return;
    }

    $this->fail('It was accepted.');
});

it('takes private ones in development, still pinned and still well formed', function () {
    Container::getInstance()->make('config')->set('hata.channels.allow_private_webhooks', true);

    expect(PublicHttpAddress::resolve('http://localhost:3000/')->pin())->toBe(['localhost:3000:127.0.0.1'])
        ->and(PublicHttpAddress::resolve('http://[::1]/')->ip)->toBe('::1')
        ->and(fn () => PublicHttpAddress::resolve('http://nowhere.test'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => PublicHttpAddress::resolve('ftp://localhost'))->toThrow(InvalidArgumentException::class);
});
