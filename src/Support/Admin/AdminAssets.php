<?php

namespace Hata\Support\Admin;

use Illuminate\Foundation\Vite;
use Illuminate\Foundation\ViteException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;

/**
 * The registry of a module's own admin CSS and JS.
 *
 * A module's admin pages may use Tailwind classes that Hata's built CSS lacks, so a module ships its prebuilt assets
 * (published under its own directory in `public`) and registers them here; the admin `<head>` renders them after
 * Hata's own tags. A site registers its own build the same way (`add('build', ['resources/css/admin.css'])`, written by
 * `hata:install`). Bound as a singleton.
 *
 * An entry that is not built yet (no manifest, or the manifest without it: a fresh install before `npm run build`)
 * never breaks the admin: it is left out with a warning in the log (once an hour), and an HTML comment naming it when debugging.
 */
final class AdminAssets
{
    /**
     * @var list<array{buildDirectory: string, entries: list<string>, hotFile: ?string, manifestFilename: ?string}>
     */
    private array $registered = [];

    /**
     * @param  string  $buildDirectory  The module's published build directory, relative to `public`.
     * @param  list<string>  $entries  Entry paths as in the module's Vite manifest.
     * @param  ?string  $hotFile  The module's dev-server file, if it has one.
     * @param  ?string  $manifestFilename  The manifest's name in the build directory; by default `.vite/manifest.json`
     *                                     (Vite 5+) and then `manifest.json` are tried.
     */
    public function add(string $buildDirectory, array $entries, ?string $hotFile = null, ?string $manifestFilename = null): void
    {
        $this->registered[] = compact('buildDirectory', 'entries', 'hotFile', 'manifestFilename');
    }

    public function tags(): HtmlString
    {
        $html = '';

        foreach ($this->registered as $module) {
            $vite = (new Vite)
                ->useBuildDirectory($module['buildDirectory'])
                ->useManifestFilename($module['manifestFilename'] ?? $this->manifestFilename($module['buildDirectory']));

            if ($module['hotFile'] !== null) {
                $vite->useHotFile($module['hotFile']);
            }

            $html .= $this->entryTags($vite, $module['buildDirectory'], $module['entries'])."\n";
        }

        return new HtmlString($html);
    }

    /**
     * The entries' tags in one call; only when one is missing, each entry on its own, the missing ones left out.
     *
     * @param  list<string>  $entries
     */
    private function entryTags(Vite $vite, string $buildDirectory, array $entries): string
    {
        try {
            return $vite($entries)->toHtml();
        } catch (ViteException) {
            $html = '';

            foreach ($entries as $entry) {
                try {
                    $html .= $vite($entry)->toHtml();
                } catch (ViteException $exception) {
                    // once an hour per entry, not on every admin request while it stays unbuilt
                    if ($this->firstMissing($buildDirectory, $entry)) {
                        Log::warning("The admin asset [{$entry}] of [{$buildDirectory}] is left out: {$exception->getMessage()} Run `npm run build`.");
                    }
                    $html .= config('app.debug') ? '<!-- '.e("{$entry} is not built in public/{$buildDirectory}: run npm run build").' -->' : '';
                }
            }

            return $html;
        }
    }

    private function manifestFilename(string $buildDirectory): string
    {
        return is_file(public_path($buildDirectory.'/.vite/manifest.json')) ? '.vite/manifest.json' : 'manifest.json';
    }

    /**
     * Whether this is the first time this hour the entry was found missing; true when the cache cannot answer (a store
     * that is down never breaks the admin, it only repeats the warning).
     */
    private function firstMissing(string $buildDirectory, string $entry): bool
    {
        try {
            return Cache::add('hata.admin-assets.missing.'.sha1($buildDirectory.'|'.$entry), true, 3600);
        } catch (\Throwable) {
            return true;
        }
    }
}
