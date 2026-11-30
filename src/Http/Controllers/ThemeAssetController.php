<?php

namespace Hata\Http\Controllers;

use Hata\Themes\ThemeRepository;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ThemeAssetController extends Controller
{
    /**
     * What a theme's file is served as, by its extension; anything else is `application/octet-stream`.
     */
    private const array TYPES = [
        'css' => 'text/css',
        'js' => 'text/javascript',
        'mjs' => 'text/javascript',
        'json' => 'application/json',
        'map' => 'application/json',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'ico' => 'image/x-icon',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'otf' => 'font/otf',
        'eot' => 'application/vnd.ms-fontobject',
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
        'txt' => 'text/plain',
    ];

    /**
     * Extensions never served, so a PHP file left in `assets/` is never handed out as source.
     */
    private const array FORBIDDEN = ['php', 'phtml', 'phar'];

    /**
     * `/themes/{key}/{path}`: a file of a theme's `assets/`, for when the `public/themes/<key>` link is missing and the
     * web server did not answer the address itself. Any theme with a valid manifest is served (an inactive one too:
     * its screenshot shows on the themes page); a key that is not a key, a missing or broken theme is 404. Only a
     * regular file whose real path is inside the real `assets/` folder qualifies, with no path segment (asked or real)
     * starting with a dot and no PHP extension; nothing is read before those checks pass. No query and no session (the
     * route runs without the `web` group), and no theme is decided or booted: the repository reads one manifest.
     */
    public function __invoke(Request $request, ThemeRepository $themes, string $key, string $path): BinaryFileResponse
    {
        $theme = $themes->isKey($key) ? $themes->find($key) : null;

        abort_if($theme === null || $theme->isBroken() || ! $this->allowed($path), 404);

        $root = realpath($theme->path.DIRECTORY_SEPARATOR.'assets');
        $file = $root === false ? false : realpath($root.DIRECTORY_SEPARATOR.$path);

        abort_if(
            $root === false
                || $file === false
                || ! str_starts_with($file, $root.DIRECTORY_SEPARATOR)
                || ! $this->allowed(substr($file, strlen($root) + 1))
                || ! is_file($file),
            404,
        );

        $mtime = (int) filemtime($file);
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));

        $response = new BinaryFileResponse($file, 200, [
            'Content-Type' => self::TYPES[$extension] ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => $request->query('v') === (string) $mtime ? 'public, max-age=604800' : 'no-cache',
        ], autoEtag: false, autoLastModified: true);

        $response->isNotModified($request);

        return $response;
    }

    /**
     * A relative path with no empty, dot-led (`.hidden`, `..`) segment and no forbidden extension.
     */
    private function allowed(string $path): bool
    {
        if ($path === '' || str_contains($path, "\0")) {
            return false;
        }

        foreach (preg_split('#[/\\\\]#', $path) ?: [] as $segment) {
            if ($segment === '' || str_starts_with($segment, '.')) {
                return false;
            }
        }

        return ! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::FORBIDDEN, true);
    }
}
