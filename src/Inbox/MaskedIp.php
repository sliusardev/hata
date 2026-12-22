<?php

namespace Hata\Inbox;

/**
 * A visitor's address without the visitor: IPv4 cut to its /24 network, IPv6 to its /48.
 */
final class MaskedIp
{
    private const string MAPPED_IPV4 = "\0\0\0\0\0\0\0\0\0\0\xff\xff";

    /**
     * The masked address; null for none, or for a value that is not an address.
     */
    public static function of(?string $ip): ?string
    {
        return self::network($ip, 3, 6);
    }

    /**
     * What tells one visitor from another, for a limit and never to be stored: IPv4 whole, IPv6 by its /64, since one
     * device may take any address of its network. Empty for none, or for a value that is not an address.
     */
    public static function visitor(?string $ip): string
    {
        return self::network($ip, 4, 8) ?? '';
    }

    /**
     * The address with only its first bytes kept.
     */
    private static function network(?string $ip, int $v4Bytes, int $v6Bytes): ?string
    {
        if ($ip === null || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        $bytes = (string) inet_pton($ip);

        // an IPv4 address written as IPv6 (`::ffff:203.0.113.77`)
        if (strlen($bytes) === 16 && str_starts_with($bytes, self::MAPPED_IPV4)) {
            $bytes = substr($bytes, 12);
        }

        $length = strlen($bytes);

        return (string) inet_ntop(str_pad(substr($bytes, 0, $length === 4 ? $v4Bytes : $v6Bytes), $length, "\0"));
    }
}
