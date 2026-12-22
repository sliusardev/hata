<?php

namespace Hata\Redirects;

/**
 * Takes this site's own host off a full address.
 */
final class OwnSite
{
    /**
     * The address from its path on (`/about?x=1#top`), or null when it is on another site. With or without `www.`.
     */
    public static function strip(string $address): ?string
    {
        if (preg_match('#^https?://([^/?\#]*)(.*)$#isu', $address, $parts) !== 1) {
            return null;
        }

        $root = url('/');

        if (self::host($parts[1]) !== self::host((string) preg_replace('#^https?://([^/]*).*$#i', '$1', $root))) {
            return null;
        }

        $rest = str_starts_with($parts[2], '/') ? $parts[2] : '/'.$parts[2];
        $base = rtrim((string) parse_url($root, PHP_URL_PATH), '/');

        return $base !== '' && str_starts_with($rest, $base.'/') ? substr($rest, strlen($base)) : $rest;
    }

    private static function host(string $host): string
    {
        return (string) preg_replace(['#^www\.#', '#:(80|443)$#'], '', mb_strtolower($host));
    }
}
