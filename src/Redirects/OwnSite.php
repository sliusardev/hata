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

        $root = self::root();

        if (self::host($parts[1]) !== self::host((string) preg_replace('#^https?://([^/]*).*$#i', '$1', $root))) {
            return null;
        }

        $base = (string) parse_url($root, PHP_URL_PATH);
        $rest = $parts[2];

        if ($base !== '') {
            // the site is in a folder: the rest of the host is another site's
            if (preg_match('#^'.preg_quote($base, '#').'(?=[/?\#]|$)#', $rest) !== 1) {
                return null;
            }

            $rest = substr($rest, strlen($base));
        }

        return str_starts_with($rest, '/') ? $rest : '/'.$rest;
    }

    /**
     * The site's root address, without a slash at its end. For a visit to `/index.php` Laravel's own has the script in it.
     */
    public static function root(): string
    {
        return (string) preg_replace('#(?<=[^/:])/[^/]+\.php$#', '', rtrim(url('/'), '/'));
    }

    private static function host(string $host): string
    {
        $host = (string) preg_replace(['#^www\.#', '#:(80|443)$#'], '', mb_strtolower($host));

        // the same name in its own alphabet and as DNS writes it
        return function_exists('idn_to_ascii') && preg_match('/[^\x00-\x7F]/', $host) === 1 ? (idn_to_ascii($host) ?: $host) : $host;
    }
}
