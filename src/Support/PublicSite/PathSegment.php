<?php

namespace Hata\Support\PublicSite;

use Hata\Panels\PanelPath;
use Hata\Support\Localization\LanguageCatalog;
use InvalidArgumentException;

/**
 * The first segment of public addresses Hata serves itself, read from a config key (`hata.forms.path`,
 * `hata.payments.path`).
 */
final class PathSegment
{
    /**
     * The segment, when it may be used: lowercase letters, digits and hyphens, not a content language's code or prefix,
     * nor a segment of Hata's, Laravel's or the admin's own, nor one of `$taken`. Asked while the routes register, so a
     * bad value fails at once.
     *
     * @param  list<mixed>  $taken
     *
     * @throws InvalidArgumentException
     */
    public static function resolve(string $key, string $example, array $taken = []): string
    {
        $path = config($key);

        if (! is_string($path) || preg_match(PanelPath::PATTERN, $path) !== 1) {
            throw new InvalidArgumentException("The config key [{$key}] must be one segment of lowercase letters, digits and hyphens (such as \"{$example}\").");
        }

        $catalog = app(LanguageCatalog::class);

        if ($catalog->has($path) || in_array($path, array_merge(...array_values($catalog->variants())), true)) {
            throw new InvalidArgumentException("The config key [{$key}] cannot be [{$path}]: it is the prefix of a content language.");
        }

        // these routes come before the admin's and would take its addresses
        if (in_array($path, [...PanelPath::TAKEN, 'account', PanelPath::configured(), ...$taken], true)) {
            throw new InvalidArgumentException("The config key [{$key}] cannot be [{$path}]: other addresses already start with it.");
        }

        return $path;
    }
}
