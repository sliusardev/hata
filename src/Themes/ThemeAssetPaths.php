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

    public static function isPhpLike(string $path): bool
    {
        return preg_match(self::PHP_LIKE, pathinfo($path, PATHINFO_EXTENSION)) === 1;
    }

    /**
     * A relative path inside `assets/` that may be public: no empty or dot-led segment (`.hidden`, `..`), no null
     * byte and no PHP-like extension.
     */
    public static function allowed(string $path): bool
    {
        if ($path === '' || str_contains($path, "\0")) {
            return false;
        }

        foreach (preg_split('#[/\\\\]#', $path) ?: [] as $segment) {
            if ($segment === '' || str_starts_with($segment, '.')) {
                return false;
            }
        }

        return ! self::isPhpLike($path);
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
