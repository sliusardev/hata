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
 * A missing manifest is seen with one `is_file()`, before Vite is asked; an entry missing from a manifest costs Vite's
 * exceptions. Either way the warning's hourly check (one `Cache::add`) runs once per entry and build state in the
 * singleton's life (a request; a worker under Octane), so the cost while unbuilt is that one cache call per entry and
 * request, and nothing once built.
 */
final class AdminAssets
{
    /**
     * @var list<array{buildDirectory: string, entries: list<string>, hotFile: ?string, manifestFilename: ?string}>
     */
    private array $registered = [];

    /**
     * The missing entries already warned about (or found warned this hour), by build directory, entry and the
     * manifest's modification time: a rebuild makes it a new entry.
     *
     * @var array<string, true>
     */
    private array $warned = [];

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
            $manifestFilename = $module['manifestFilename'] ?? $this->manifestFilename($module['buildDirectory']);
            $vite = (new Vite)->useBuildDirectory($module['buildDirectory'])->useManifestFilename($manifestFilename);

            if ($module['hotFile'] !== null) {
                $vite->useHotFile($module['hotFile']);
            }

            $html .= $this->entryTags($vite, $module['buildDirectory'], $manifestFilename, $module['entries'])."\n";
        }

        return new HtmlString($html);
    }

    /**
     * The entries' tags in one call; only when one is missing, each entry on its own, the missing ones left out. With
     * no manifest (and no dev server) every entry is missing, and Vite is not asked.
     *
     * @param  list<string>  $entries
     */
    private function entryTags(Vite $vite, string $buildDirectory, string $manifestFilename, array $entries): string
    {
        $manifest = public_path($buildDirectory.'/'.$manifestFilename);
        $built = $vite->isRunningHot() || is_file($manifest);

        if ($built) {
            try {
                return $vite($entries)->toHtml();
            } catch (ViteException) {
                // one of them is missing: each on its own below
            }
        }

        $html = '';
        $state = $built ? (string) @filemtime($manifest) : 'none';

        foreach ($entries as $entry) {
            if ($built) {
                try {
                    $html .= $vite($entry)->toHtml();

                    continue;
                } catch (ViteException $exception) {
                    $reason = $exception->getMessage();
                }
            } else {
                $reason = "Vite manifest not found at: {$manifest}.";
            }

            // once an hour per entry, not on every admin request while it stays unbuilt
            if ($this->firstMissing($buildDirectory, $entry, $state)) {
                Log::warning("The admin asset [{$entry}] of [{$buildDirectory}] is left out: {$reason} Run `npm run build`.");
            }
            $html .= config('app.debug') ? '<!-- '.e("{$entry} is not built in public/{$buildDirectory}: run npm run build").' -->' : '';
        }

        return $html;
    }

    private function manifestFilename(string $buildDirectory): string
    {
        return is_file(public_path($buildDirectory.'/.vite/manifest.json')) ? '.vite/manifest.json' : 'manifest.json';
    }

    /**
     * Whether this is the first time this hour the entry was found missing; true when the cache cannot answer (a store
     * that is down never breaks the admin, it only repeats the warning). Asked of the cache once per entry and build
     * state in this object's life.
     */
    private function firstMissing(string $buildDirectory, string $entry, string $state): bool
    {
        $key = $buildDirectory.'|'.$entry.'|'.$state;

        if (isset($this->warned[$key])) {
            return false;
        }

        $this->warned[$key] = true;

        try {
            return Cache::add('hata.admin-assets.missing.'.sha1($buildDirectory.'|'.$entry), true, 3600);
        } catch (\Throwable) {
            return true;
        }
    }
}
