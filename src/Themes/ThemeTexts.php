<?php

namespace Hata\Themes;

use Illuminate\Support\Arr;
use Throwable;

/**
 * A theme's texts for the admin, read without putting the theme in use: a `theme::group.key` is looked up in the
 * theme's own `lang/<locale>/<group>.php` (the interface language, then the fallback), read as data in a guard of its
 * own, without registering the theme's translations or loading any of its code. Used by the themes page (names and
 * descriptions) and a theme's settings page (field labels and options). One instance remembers the files it read.
 */
final class ThemeTexts
{
    /**
     * Strings of a theme's `lang/` read so far: "key|locale|group" => the group's lines.
     *
     * @var array<string, array<mixed>>
     */
    private array $read = [];

    /**
     * The text in the interface language when it is a `theme::group.key` the theme's lang files hold; else as written
     * (also when the line is missing or the file holds code or throws).
     */
    public function text(ThemeManifest $theme, ?string $text): ?string
    {
        if ($text === null || preg_match('/^theme::([a-z0-9_-]+)\.(.+)$/D', $text, $parts) !== 1) {
            return $text;
        }

        foreach (array_unique([app()->getLocale(), (string) config('app.fallback_locale')]) as $locale) {
            $line = Arr::get($this->strings($theme, $locale, $parts[1]), $parts[2]);

            if (is_string($line) && $line !== '') {
                return $line;
            }
        }

        return $text;
    }

    /**
     * @return array<mixed>
     */
    private function strings(ThemeManifest $theme, string $locale, string $group): array
    {
        $memo = "{$theme->key}|{$locale}|{$group}";

        if (isset($this->read[$memo])) {
            return $this->read[$memo];
        }

        $file = $theme->path.DIRECTORY_SEPARATOR.'lang'.DIRECTORY_SEPARATOR.$locale.DIRECTORY_SEPARATOR.$group.'.php';
        $lines = [];

        if (preg_match('/^[A-Za-z_-]+$/D', $locale) === 1 && is_file($file) && self::isPlainData($file)) {
            $level = ob_get_level();
            ob_start();

            try {
                $read = (static fn (string $file): mixed => require $file)($file);
                $lines = is_array($read) ? $read : [];
            } catch (Throwable) {
                $lines = [];
            } finally {
                while (ob_get_level() > $level) {
                    ob_end_clean();
                }
            }
        }

        return $this->read[$memo] = $lines;
    }

    /**
     * Whether a lang file passes a token filter: no function, class, interface, trait or enum declared, no file
     * included, no `eval`, no object built, no `exit`/`die` and no backtick shell command. It filters declarations,
     * includes and the obvious escapes, not every side effect (a call to an existing function still runs); a file that
     * fails it is not required and its texts show as written.
     */
    private static function isPlainData(string $file): bool
    {
        $source = @file_get_contents($file);

        if ($source === false) {
            return false;
        }

        $forbidden = [T_FUNCTION, T_FN, T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM, T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE, T_EVAL, T_NEW, T_HALT_COMPILER, T_EXIT];

        try {
            foreach (token_get_all($source, TOKEN_PARSE) as $token) {
                if ($token === '`' || (is_array($token) && in_array($token[0], $forbidden, true))) {
                    return false;
                }
            }
        } catch (Throwable) {
            return false;
        }

        return true;
    }
}
