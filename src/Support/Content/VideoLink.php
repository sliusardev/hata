<?php

namespace Hata\Support\Content;

/**
 * A YouTube or Vimeo link read as the embed the editor stores (`figure[data-embed][data-id][data-hash]`), and the
 * player address an embed is played from. The editor's own parser (`resources/js/video-link.js`) follows the same
 * table:
 *
 * - YouTube: `youtube.com/watch?v=ID`, `youtu.be/ID`, `youtube.com/shorts/ID`, `/live/ID`, `/embed/ID`, with or
 *   without `www.` or `m.`;
 * - Vimeo: `vimeo.com/ID`, `vimeo.com/ID/HASH` (an unlisted video), `player.vimeo.com/video/ID?h=HASH`.
 *
 * Ids and hashes are held to EmbedAttributeSanitizer's patterns. A link without a scheme is read as https; any other
 * scheme or host is refused.
 */
final class VideoLink
{
    /**
     * @return array{embed: 'youtube'|'vimeo', id: string, hash: ?string}|null
     */
    public static function parse(string $url): ?array
    {
        $url = trim($url);

        if ($url === '') {
            return null;
        }

        if (preg_match('/\A[a-z][a-z0-9+.-]*:/i', $url) !== 1) {
            $url = 'https://'.ltrim($url, '/');
        }

        $parts = parse_url($url);

        if ($parts === false || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || ! isset($parts['host'])) {
            return null;
        }

        $fullHost = strtolower($parts['host']);
        $host = (string) preg_replace('/\A(?:www|m)\./', '', $fullHost);
        $path = array_values(array_filter(explode('/', $parts['path'] ?? ''), fn (string $part): bool => $part !== ''));
        parse_str($parts['query'] ?? '', $query);

        $param = fn (string $name): ?string => isset($query[$name]) && is_string($query[$name]) && $query[$name] !== '' ? $query[$name] : null;

        return match (true) {
            $host === 'youtube.com' && $path === ['watch'] => self::found('youtube', $param('v')),
            $host === 'youtube.com' && count($path) === 2 && in_array($path[0], ['shorts', 'live', 'embed'], true) => self::found('youtube', $path[1]),
            $host === 'youtu.be' && count($path) === 1 => self::found('youtube', $path[0]),
            $host === 'vimeo.com' && (count($path) === 1 || count($path) === 2) => self::found('vimeo', $path[0], $path[1] ?? null),
            $fullHost === 'player.vimeo.com' && count($path) === 2 && $path[0] === 'video' => self::found('vimeo', $path[1], $param('h')),
            default => null,
        };
    }

    /**
     * The player of a stored embed: YouTube from youtube-nocookie.com, Vimeo with `dnt=1` (and the hash of an
     * unlisted video). Null when the id or hash does not fit the provider.
     */
    public static function playerUrl(string $embed, string $id, ?string $hash = null): ?string
    {
        if (! EmbedAttributeSanitizer::fits($embed, $id, $hash)) {
            return null;
        }

        return $embed === 'youtube'
            ? 'https://www.youtube-nocookie.com/embed/'.$id
            : 'https://player.vimeo.com/video/'.$id.'?dnt=1'.($hash !== null ? '&h='.$hash : '');
    }

    /**
     * @param  'youtube'|'vimeo'  $embed
     * @return array{embed: 'youtube'|'vimeo', id: string, hash: ?string}|null
     */
    private static function found(string $embed, ?string $id, ?string $hash = null): ?array
    {
        return $id !== null && EmbedAttributeSanitizer::fits($embed, $id, $hash) ? ['embed' => $embed, 'id' => $id, 'hash' => $hash] : null;
    }
}
