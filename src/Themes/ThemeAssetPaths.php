<?php

namespace Hata\Themes;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use UnexpectedValueException;

/**
 * The one rule for what of a theme's `assets/` may be public: used by the `theme.asset` route for each request and by
 * `themes:link` for the whole folder before it hands the folder to the web server (which would serve dot files and
 * might run PHP there).
 */
final class ThemeAssetPaths
{
    /**
     * Extensions a web server may run as PHP: php, php5, php7, phtml, phar, phps, pht, in any case.
     */
    public const string PHP_LIKE = '/^ph(p\d*|tml|ar|ps|t)$/i';

    /**
     * Other extensions a web server may run: server-side includes, CGI, Perl, ASP and JSP, in any case.
     */
    public const string SERVER_EXECUTED = '/^(shtml|cgi|pl|aspx?|jsp)$/i';

    /**
     * Whether a file name is one a web server could run: any of its dot-separated parts after the first is PHP-like or
     * server-executed (`x.php.png` runs as PHP under Apache's `AddHandler`), or the name ends in a dot or a space
     * (Windows servers drop those, so `x.php.` is `x.php`).
     */
    public static function isExecutable(string $name): bool
    {
        if (str_ends_with($name, '.') || str_ends_with($name, ' ')) {
            return true;
        }

        foreach (array_slice(explode('.', $name), 1) as $part) {
            $part = rtrim($part);

            if (preg_match(self::PHP_LIKE, $part) === 1 || preg_match(self::SERVER_EXECUTED, $part) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * A relative path inside `assets/` that may be public: no empty or dot-led segment (`.hidden`, `..`), no null
     * byte, and no segment a web server could run (isExecutable()).
     */
    public static function allowed(string $path): bool
    {
        if ($path === '' || str_contains($path, "\0")) {
            return false;
        }

        foreach (preg_split('#[/\\\\]#', $path) ?: [] as $segment) {
            if ($segment === '' || str_starts_with($segment, '.') || self::isExecutable($segment)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The first entry that keeps the folder from being linked into `public/`: a path the rule refuses, or a symlink
     * that does not resolve to an allowed path inside the folder. Null when the whole folder may be public. `$root` is
     * the resolved `assets/` folder (it may itself be a link, the developer's choice), so containment is checked
     * against where it points.
     */
    public static function unsafeEntry(string $root): ?string
    {
        try {
            $entries = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST,
            );

            /** @var SplFileInfo $entry */
            foreach ($entries as $entry) {
                $relative = substr($entry->getPathname(), strlen($root) + 1);

                if (! self::allowed($relative)) {
                    return $relative;
                }

                if ($entry->isLink()) {
                    $target = realpath($entry->getPathname());

                    if ($target === false
                        || ! str_starts_with($target, $root.DIRECTORY_SEPARATOR)
                        || ! self::allowed(substr($target, strlen($root) + 1))) {
                        return $relative;
                    }
                }
            }
        } catch (UnexpectedValueException) {
            return '(a folder that cannot be read)';
        }

        return null;
    }
}
