<?php

namespace Hata\Support\Resources;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Database\Eloquent\Model;
use ReflectionMethod;

/**
 * "View on site" of a resource's record in the admin, by content's rule: the edit page's header button
 * (`<x-hata::admin.view-on-site>`) and the list's "⋮" item (`<x-hata::admin.view-on-site-item>`, the row action
 * `view`). The address is `Resource::getPublicUrl()`; without one nothing shows.
 *
 * With Hata's own address (the default hook) a record public in a switched-on language is "View on site"; any other
 * record is a "Preview" for a user who may edit it (the header only), with the language-off note when its language is
 * switched off. A site's own `getPublicUrl()` is "View on site" whenever it returns an address: Hata cannot tell
 * whether that page is public.
 */
final class ViewOnSite
{
    /**
     * Whether a resource overrides `getPublicUrl()`, by class.
     *
     * @var array<class-string, bool>
     */
    private static array $overrides = [];

    /**
     * @param  string|null  $url  what the button opens; null draws the language-off note alone
     * @param  bool  $public  "View on site" when true, else "Preview"
     * @param  bool  $languageOn  false adds the language-off note
     */
    public function __construct(
        public readonly ?string $url,
        public readonly bool $public,
        public readonly bool $languageOn,
    ) {}

    /**
     * Whether the resource's records may be viewed on the site at all: it has public pages or its own
     * `getPublicUrl()`. In memory; a list without either pays nothing for its rows.
     */
    public static function offeredBy(Resource $resource): bool
    {
        return app(Resources::class)->address($resource) !== null || self::overrides($resource);
    }

    /**
     * The edit page's header: null when nothing shows. `$public` decides publicness the lookup's way
     * (`ResourceSource::isPublic()`), called only for a record with Hata's address in a switched-on language.
     *
     * @param  Closure(): bool  $public
     */
    public static function forForm(Resource $resource, Model $record, HataUser $user, Closure $public): ?self
    {
        $url = $resource->getPublicUrl($record);

        if ($url === null) {
            return null;
        }

        if (self::overrides($resource)) {
            return new self($url, true, true);
        }

        $languageOn = self::languageOn($resource, $record);
        $isPublic = $languageOn && $public();

        if (! $isPublic && ! $resource->allows('edit', $user, $record)) {
            return $languageOn ? null : new self(null, false, false);
        }

        return new self($url, $isPublic, $languageOn);
    }

    /**
     * A list row's "⋮" item, from the row's own columns (no query): a public record (by its columns,
     * `ResourceSource::isPublicByColumns()`; a narrowed `getPublicEloquentQuery()` is checked on the edit page only),
     * with the language-off note instead of the item when its language is switched off. Null when nothing shows.
     */
    public static function forRow(Resource $resource, Model $record): ?self
    {
        $url = $resource->getPublicUrl($record);

        if ($url === null) {
            return null;
        }

        if (self::overrides($resource)) {
            return new self($url, true, true);
        }

        if (! ResourceSource::isPublicByColumns($resource, $record)) {
            return null;
        }

        return new self($url, true, self::languageOn($resource, $record));
    }

    private static function overrides(Resource $resource): bool
    {
        return self::$overrides[$resource::class] ??= (new ReflectionMethod($resource, 'getPublicUrl'))->class !== Resource::class;
    }

    /**
     * Whether the record's language is switched on: its own on a translatable resource, else the default one's.
     */
    private static function languageOn(Resource $resource, Model $record): bool
    {
        $locales = app(ContentLocales::class);
        $locale = $resource->isTranslatable() ? (string) $record->getAttribute('locale') : $locales->defaultCode();

        return $locales->isActive($locale);
    }
}
