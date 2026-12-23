<?php

namespace Hata\Support\Seo;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;

/**
 * The finished `/sitemap.xml`, kept on this server's disk and sent again while nothing it is made of has changed
 * (`Sitemap::version()`, read from the shared database on each request, so several servers each keep their own copy and
 * none needs to be told). One file per scheme of the site's own address (`APP_URL`): a request to another host is
 * answered as if nothing were kept, so an invented `Host` fills no disk.
 *
 * The first line of the file says what it was built from; the XML follows it.
 */
class SitemapFile
{
    /**
     * Where the files are, under `storage_path()`: at most two, with a lock and a file being built beside each.
     */
    public const string FOLDER = 'framework/hata-sitemap';

    /**
     * How long after the last change a copy may be kept, in seconds: a save still being committed, one in the same
     * second or one by a server whose clock is a little behind does not move `lastModified()`.
     */
    public const int SETTLED_AFTER = 60;

    /**
     * How long a copy is used at most, in seconds: the `max-age` a crawler is given.
     */
    public const int LIFETIME = 3600;

    private const int BUFFER = 65536;

    public function __construct(private readonly Sitemap $sitemap) {}

    /**
     * The current sitemap as an open file, read from where its XML starts, built first when the kept one is not
     * current: one request builds, those that came meanwhile wait and get its file. Null when it cannot be kept (no
     * version, another host, a disk that cannot be written): the caller then streams the lines.
     *
     * @return resource|null
     */
    public function open(CarbonImmutable $modified)
    {
        $arrived = microtime(true);
        $path = $this->path();
        $version = $path === null ? null : $this->sitemap->version($modified);

        if ($path === null || $version === null) {
            return null;
        }

        $current = $this->current($path, $version, $arrived);

        if ($current !== null) {
            return $current;
        }

        if (! is_dir(dirname($path)) && ! @mkdir(dirname($path), 0755, true) && ! is_dir(dirname($path))) {
            return null;
        }

        // the folder is the site's storage, but none of the ones Laravel's own .gitignore names
        if (! is_file(dirname($path).'/.gitignore')) {
            @file_put_contents(dirname($path).'/.gitignore', "*\n");
        }

        $lock = @fopen($path.'.lock', 'c');

        if ($lock === false) {
            return null;
        }

        try {
            // held by the system, so a process that dies gives it back
            return flock($lock, LOCK_EX) ? ($this->current($path, $version, $arrived) ?? $this->build($path, $version, $modified)) : null;
        } finally {
            fclose($lock);
        }
    }

    /**
     * The kept file when it was built from this version, a while after the last change; one built sooner only answers
     * the requests that were waiting before it was begun.
     *
     * @return resource|null
     */
    private function current(string $path, string $version, float $arrived)
    {
        $file = @fopen($path, 'r');

        if ($file === false) {
            return null;
        }

        $built = json_decode((string) fgets($file), true);
        $age = is_array($built) ? now()->getTimestamp() - $built['at'] : -1;

        if ($age >= 0 && $age < self::LIFETIME && $built['version'] === $version
            && ($built['settled'] || ($built['server'] === gethostname() && $built['started'] >= $arrived))) {
            return $file;
        }

        fclose($file);

        return null;
    }

    /**
     * Writes the lines beside the kept file and puts them in its place in one step, so a reader has the old file or the
     * new one, whole. Null when the disk does not take it.
     *
     * @return resource|null
     */
    private function build(string $path, string $version, CarbonImmutable $modified)
    {
        $file = @fopen($path.'.new', 'w+');

        if ($file === false) {
            return null;
        }

        $head = json_encode([
            'version' => $version,
            'at' => now()->getTimestamp(),
            'started' => microtime(true),
            'server' => gethostname(),
            'settled' => now()->getTimestamp() - $modified->getTimestamp() >= self::SETTLED_AFTER,
        ], JSON_THROW_ON_ERROR)."\n";
        $kept = false;

        try {
            $kept = $this->write($file, $head) && fflush($file) && @rename($path.'.new', $path);
        } finally {
            if (! $kept) {
                fclose($file);
                File::delete($path.'.new');
            }
        }

        if (! $kept) {
            return null;
        }

        fseek($file, strlen($head));

        return $file;
    }

    /**
     * @param  resource  $file
     */
    private function write($file, string $buffer): bool
    {
        foreach ($this->sitemap->lines() as $line) {
            $buffer .= $line;

            if (strlen($buffer) >= self::BUFFER) {
                if (@fwrite($file, $buffer) !== strlen($buffer)) {
                    return false;
                }

                $buffer = '';
            }
        }

        return @fwrite($file, $buffer) === strlen($buffer);
    }

    /**
     * The file of the address this request came to, or null when it is not the site's own.
     */
    private function path(): ?string
    {
        [$scheme, $address] = [...explode('://', rtrim(url('/'), '/'), 2), ''];
        [, $own] = [...explode('://', rtrim((string) config('app.url'), '/'), 2), ''];

        return $address !== '' && $address === $own && in_array($scheme, ['http', 'https'], true)
            ? storage_path(self::FOLDER."/{$scheme}.xml")
            : null;
    }
}
