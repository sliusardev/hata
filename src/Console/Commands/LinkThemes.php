<?php

namespace Hata\Console\Commands;

use Hata\Themes\ThemeAssetPaths;
use Hata\Themes\ThemeRepository;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Makes `public/themes/<key>` a link to `<theme>/assets` for every usable theme that has an `assets/` folder, so the
 * web server serves its files and the `theme.asset` route is not called; the addresses are the same either way. A
 * link whose theme folder is gone is removed (theme independence: a deleted theme leaves nothing that answers), and
 * `--remove` removes every theme link. A folder the web server could run or expose through the link (a dot-led
 * path, a PHP-like file, a symlink resolving outside it, `ThemeAssetPaths::unsafeEntry()`) is not linked, and its old
 * link is removed: the route, which checks every request, keeps serving it. Only links named by a theme key are touched: a real folder or file in
 * `public/themes` is never deleted. A hosting that refuses links gets one line per theme and the route keeps serving.
 */
#[Signature('hata:themes-link {--remove : Remove the theme links in public/themes}')]
#[Description('Link each theme\'s assets folder into public/themes, so the web server serves it')]
class LinkThemes extends Command
{
    public function handle(ThemeRepository $themes): int
    {
        $failed = $this->option('remove') ? $this->removeLinks($themes) : $this->linkThemes($themes);

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return bool whether a link could not be made or removed
     */
    private function linkThemes(ThemeRepository $themes): bool
    {
        $failed = $this->removeDanglingLinks($themes);
        $linked = 0;

        foreach ($themes->all() as $theme) {
            $target = $theme->path.DIRECTORY_SEPARATOR.'assets';

            if ($theme->isBroken() || ! is_dir($target)) {
                continue;
            }

            $linked++;
            $link = $this->publicPath($theme->key);
            $root = realpath($target);
            $unsafe = $root === false ? 'assets' : ThemeAssetPaths::unsafeEntry($root);

            if ($unsafe !== null) {
                $this->components->warn("{$theme->key}: not linked, assets/ holds {$unsafe}, which the web server could run or expose; the theme.asset route keeps serving the theme.");

                if (is_link($link) && ! $this->unlink($link)) {
                    $this->components->error("{$theme->key}: could not remove the link public/themes/{$theme->key}.");
                    $failed = true;
                }

                continue;
            }

            if (is_link($link) && realpath($link) === realpath($target)) {
                $this->components->twoColumnDetail($theme->key.': the link already exists', "public/themes/{$theme->key}");

                continue;
            }

            if (file_exists($link) && ! is_link($link)) {
                $this->components->warn("{$theme->key}: public/themes/{$theme->key} exists and is not a link; left as it is.");

                continue;
            }

            $relinked = is_link($link);

            if (($relinked && ! $this->unlink($link)) || ! $this->link($target, $link)) {
                $this->components->error("{$theme->key}: could not link public/themes/{$theme->key} (links may be off on this server; the theme.asset route serves the files).");
                $failed = true;

                continue;
            }

            $this->components->twoColumnDetail($theme->key.': '.($relinked ? 'linked again' : 'linked'), "public/themes/{$theme->key}");
        }

        if ($linked === 0) {
            $this->components->info('No theme has an assets folder to link.');
        }

        return $failed;
    }

    /**
     * Remove each theme link whose theme is gone: its target is missing or its name is no theme any more.
     *
     * @return bool whether a link could not be removed
     */
    private function removeDanglingLinks(ThemeRepository $themes): bool
    {
        $failed = false;

        foreach ($this->links($themes) as $key => $link) {
            if (file_exists($link) && $themes->find($key) !== null) {
                continue;
            }

            if ($this->unlink($link)) {
                $this->components->twoColumnDetail("{$key}: removed the link, the theme is gone", "public/themes/{$key}");
            } else {
                $this->components->error("{$key}: could not remove the link public/themes/{$key}.");
                $failed = true;
            }
        }

        return $failed;
    }

    /**
     * @return bool whether a link could not be removed
     */
    private function removeLinks(ThemeRepository $themes): bool
    {
        $failed = false;
        $links = $this->links($themes);

        foreach ($links as $key => $link) {
            if ($this->unlink($link)) {
                $this->components->twoColumnDetail("{$key}: removed the link", "public/themes/{$key}");
            } else {
                $this->components->error("{$key}: could not remove the link public/themes/{$key}.");
                $failed = true;
            }
        }

        if ($links === []) {
            $this->components->info('There are no theme links in public/themes.');
        }

        return $failed;
    }

    /**
     * The links in `public/themes` named by a theme key (dangling ones included); real folders and files are left out.
     *
     * @return array<string, string> key => link path
     */
    private function links(ThemeRepository $themes): array
    {
        $folder = public_path('themes');
        $entries = is_dir($folder) ? scandir($folder) : false;
        $links = [];

        foreach ($entries === false ? [] : $entries as $entry) {
            if ($themes->isKey($entry) && is_link($link = $this->publicPath($entry))) {
                $links[$entry] = $link;
            }
        }

        return $links;
    }

    private function publicPath(string $key): string
    {
        return public_path('themes'.DIRECTORY_SEPARATOR.$key);
    }

    private function link(string $target, string $link): bool
    {
        try {
            File::ensureDirectoryExists(dirname($link));
            File::link($target, $link);
        } catch (Throwable) {
            // a hosting without links (or a read-only public folder): reported by the caller
        }

        return is_link($link);
    }

    /**
     * Remove a link, never what it points to: a symlink on Unix, a junction (a folder link) on Windows.
     */
    private function unlink(string $link): bool
    {
        if (! is_link($link)) {
            return true;
        }

        try {
            // a junction on Windows is removed as a folder
            if (! @unlink($link) && PHP_OS_FAMILY === 'Windows' && is_link($link)) {
                @rmdir($link);
            }
        } catch (Throwable) {
            // reported by the caller
        }

        clearstatcache(true, $link);

        return ! is_link($link);
    }
}
