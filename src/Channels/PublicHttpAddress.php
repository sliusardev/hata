<?php

namespace Hata\Channels;

use GuzzleHttp\Psr7\Uri;
use InvalidArgumentException;

/**
 * An address of the internet a webhook may call. Every address its host resolves to must be public, so the admin
 * cannot reach the server's own network; and the request goes only to the one checked here (`pin()`), whatever the name
 * resolves to a moment later. `hata.channels.allow_private_webhooks` lets private ones through, for development.
 */
final class PublicHttpAddress
{
    private const string HOST_NAME = '/^(?=.{1,253}$)[a-z0-9]([a-z0-9_-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9_-]{0,61}[a-z0-9])?)*$/D';

    /**
     * A last label that makes the whole host a number to some reader: `2130706433`, `127.1`, `0x7f.1`.
     */
    private const string NUMERIC_HOST = '/(^|\.)(\d+|0x[0-9a-f]*)$/D';

    /**
     * @param  string  $url  what to call: the address that was checked, its host in ASCII
     */
    private function __construct(
        public readonly string $url,
        public readonly string $host,
        public readonly int $port,
        public readonly string $ip,
    ) {}

    /**
     * @throws InvalidArgumentException without the address in its message: it may hold a token
     */
    public static function resolve(string $url): self
    {
        if (preg_match('#^https?://#i', $url) !== 1 || preg_match('/[\x00-\x20\x7F\\\\]/', $url) === 1) {
            throw self::refused('it must start with http:// or https:// and hold no spaces');
        }

        try {
            $uri = new Uri(self::withAsciiHost($url));
        } catch (InvalidArgumentException) {
            throw self::refused('it cannot be read');
        }

        $port = $uri->getPort() ?? ($uri->getScheme() === 'https' ? 443 : 80);

        if ($uri->getUserInfo() !== '' || $port === 0) {
            throw self::refused('a user name, a password or port 0 is not taken');
        }

        $host = $uri->getHost();
        $literal = trim($host, '[]');
        $isLiteral = filter_var($literal, FILTER_VALIDATE_IP) !== false;

        if (! $isLiteral && (preg_match(self::HOST_NAME, $host) !== 1 || preg_match(self::NUMERIC_HOST, $host) === 1)) {
            throw self::refused('its host is not a name');
        }

        $addresses = $isLiteral ? [$literal] : app(HostResolver::class)->addresses($host);

        if ($addresses === []) {
            throw self::refused('its host has no address');
        }

        $check = config('hata.channels.allow_private_webhooks') === true
            ? fn (string $ip): bool => filter_var($ip, FILTER_VALIDATE_IP) !== false
            : self::isPublic(...);

        if (! array_all($addresses, $check)) {
            throw self::refused('its host is not public');
        }

        // IPv4 first: a server without IPv6 is common
        $ip = array_find($addresses, fn (string $ip): bool => ! str_contains($ip, ':')) ?? $addresses[0];

        return new self((string) $uri->withFragment(''), $host, $port, $ip);
    }

    /**
     * The lines of `CURLOPT_RESOLVE` that make curl connect to the checked address; none for an address written as
     * numbers, which is not looked up.
     *
     * @return list<string>
     */
    public function pin(): array
    {
        $ip = str_contains($this->ip, ':') ? "[{$this->ip}]" : $this->ip;

        return trim($this->host, '[]') === $this->ip ? [] : ["{$this->host}:{$this->port}:{$ip}"];
    }

    /**
     * PHP's own list of special networks leaves out multicast and the IPv6 ranges that carry an IPv4 address (NAT64), so
     * of IPv6 only the global unicast range is taken.
     */
    private static function isPublic(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
            return false;
        }

        $bytes = (string) inet_pton($ip);

        if (strlen($bytes) === 4) {
            // multicast, and the old 6to4 relays
            return ord($bytes[0]) < 224 && ! str_starts_with($bytes, "\xc0\x58\x63");
        }

        // 2000::/3 without 2002::/16 (6to4) and 3fff::/20 (documentation)
        return (ord($bytes[0]) & 0xE0) === 0x20
            && ! str_starts_with($bytes, "\x20\x02")
            && ! (str_starts_with($bytes, "\x3f\xff") && ord($bytes[2]) < 16);
    }

    /**
     * The address with its host in ASCII. Before every check: digits written in other characters become plain ones here.
     */
    private static function withAsciiHost(string $url): string
    {
        return (string) preg_replace_callback(
            '~^(https?://)([^/?#@:]*[^\x00-\x7F][^/?#@:]*)~i',
            fn (array $matches): string => $matches[1].(idn_to_ascii($matches[2]) ?: ''),
            $url,
        );
    }

    private static function refused(string $why): InvalidArgumentException
    {
        return new InvalidArgumentException("The address is refused: {$why}.");
    }
}
