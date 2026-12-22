<?php

namespace Hata\Inbox;

use Hata\Panels\PanelPath;
use Hata\Support\Localization\LanguageCatalog;
use InvalidArgumentException;

/**
 * The first segment of the public forms' addresses (`hata.forms.path`).
 */
final class FormsPath
{
    /**
     * The path, when forms may use it: one segment of lowercase letters, digits and hyphens that is not a content
     * language's code or prefix, nor a segment of Hata's, Laravel's or the admin's own. Asked while the routes register, so a bad value fails at once.
     *
     * @throws InvalidArgumentException
     */
    public static function resolve(): string
    {
        $path = config('hata.forms.path');

        if (! is_string($path) || preg_match(PanelPath::PATTERN, $path) !== 1) {
            throw new InvalidArgumentException('The config key [hata.forms.path] must be one segment of lowercase letters, digits and hyphens (such as "f").');
        }

        $catalog = app(LanguageCatalog::class);

        if ($catalog->has($path) || in_array($path, array_merge(...array_values($catalog->variants())), true)) {
            throw new InvalidArgumentException("The config key [hata.forms.path] cannot be [{$path}]: it is the prefix of a content language.");
        }

        // the forms' routes come before the admin's and would take its addresses
        if (in_array($path, [...PanelPath::TAKEN, 'account', PanelPath::configured()], true)) {
            throw new InvalidArgumentException("The config key [hata.forms.path] cannot be [{$path}]: other addresses already start with it.");
        }

        return $path;
    }
}
