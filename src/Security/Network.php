<?php

namespace Hata\Security;

use Stringable;

/**
 * An address or a network of addresses, written in one way: `203.0.113.0/24`, `203.0.113.7/32`, `2001:db8:1:1::/64`. An
 * IPv4 address inside an IPv6 one (`::ffff:203.0.113.7`) is the IPv4 address it is.
 */
final readonly class Network implements Stringable
{
    private const string MAPPED = "\0\0\0\0\0\0\0\0\0\0\xff\xff";

    private function __construct(private string $bytes, public int $prefix) {}

    /**
     * Null for what is neither.
     */
    public static function parse(string $text): ?self
    {
        [$address, $prefix] = [...explode('/', trim($text), 2), null];
        $bytes = filter_var($address, FILTER_VALIDATE_IP) === false ? false : inet_pton($address);

        if ($bytes === false || ($prefix !== null && preg_match('/\A\d{1,3}\z/', $prefix) !== 1)) {
            return null;
        }

        $bits = strlen($bytes) * 8;
        $prefix = $prefix === null ? $bits : (int) $prefix;

        if ($prefix > $bits) {
            return null;
        }

        if (str_starts_with($bytes, self::MAPPED) && $bits === 128) {
            if ($prefix < 96) {
                return null;
            }

            [$bytes, $prefix] = [substr($bytes, 12), $prefix - 96];
        }

        return new self(self::mask($bytes, $prefix), $prefix);
    }

    public function isIpv4(): bool
    {
        return strlen($this->bytes) === 4;
    }

    public function contains(self $other): bool
    {
        return strlen($other->bytes) === strlen($this->bytes) && $other->prefix >= $this->prefix && self::mask($other->bytes, $this->prefix) === $this->bytes;
    }

    /**
     * The network of this length the address is in.
     */
    public function within(int $prefix): self
    {
        return new self(self::mask($this->bytes, $prefix), $prefix);
    }

    /**
     * A single address without its length.
     */
    public function label(): string
    {
        return $this->prefix === strlen($this->bytes) * 8 ? (string) inet_ntop($this->bytes) : (string) $this;
    }

    public function __toString(): string
    {
        return inet_ntop($this->bytes).'/'.$this->prefix;
    }

    private static function mask(string $bytes, int $prefix): string
    {
        $whole = intdiv($prefix, 8);
        $masked = substr($bytes, 0, $whole);

        if ($prefix % 8 !== 0) {
            $masked .= chr(ord($bytes[$whole]) & (0xFF << (8 - $prefix % 8)) & 0xFF);
        }

        return str_pad($masked, strlen($bytes), "\0");
    }
}
