<?php

namespace Hata\Support\Resources;

use Closure;
use Hata\Content\ContentType;
use Hata\Contracts\HataUser;
use Hata\Hata;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Database\Eloquent\Model;
use ReflectionMethod;

/**
 * "View on site" of a resource's record in the admin, by content's rule: the edit page's header button
 * (the header action `viewOnSite`) and the list's "⋮" item (the row action `viewOnSite`, `Hata\Actions\ViewOnSiteAction`,
 * whose label, icon, new tab and url a site may modify). The address is `Resource::getPublicUrl()`; without
 * one nothing shows.
 *
 * With Hata's own address (the default hook) a record public in a switched-on language is "View on site"; any other
 * record is a "Preview" for a user who may edit it (the header only), with the language-off note when its language is
 * switched off. A site's own `getPublicUrl()` is "View on site" whenever it returns an address: Hata cannot tell
 * whether that page is public, so an override takes the publicness rule over, even one that only decorates
 * `parent::getPublicUrl()`.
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
     * Whether the resource's records may be viewed on the site at all: it has its own `getPublicUrl()`, or public
     * pages answered by the `resources` public source (`Hata::publicSources()`; none when a site removed it, as the
     * edit page decides too), or it is a routable content type. Once per list, in memory: a list without either pays nothing for its rows.
     */
    public static function offeredBy(Resource $resource): bool
    {
        // a content type's records are public at content's own addresses (a routable type's)
        if ($resource->contentType() !== null) {
            return $resource->contentType()->routable();
        }

        return self::overrides($resource)
            || (app(Resources::class)->address($resource) !== null && Hata::publicSources()->find(ResourceSource::KEY) instanceof ResourceSource);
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
     * Whether a list row offers its "⋮" item (the row action `view`), from the row's own columns, without its address
     * (the item reads that once, through the action's url): with the site's own `getPublicUrl()` always (the item
     * shows when it returns an address); else for a public record (`ResourceSource::isPublicByColumns()`), and, when
     * the resource narrows `getPublicEloquentQuery()` (not asked per row), only to a user who may edit it, who opens
     * a record the narrowed query hides as a preview, as the Address card does. No query.
     */
    public static function rowAllows(Resource $resource, Model $record, HataUser $user): bool
    {
        if (self::overrides($resource)) {
            return true;
        }

        return ResourceSource::isPublicByColumns($resource, $record)
            && (! ResourceSource::narrows($resource) || $resource->allows('edit', $user, $record));
    }

    /**
     * Whether a row's item is drawn rather than the language-off note: always with the site's own `getPublicUrl()`,
     * else when the record's language is switched on.
     */
    public static function rowLanguageOn(Resource $resource, Model $record): bool
    {
        return self::overrides($resource) || self::languageOn($resource, $record);
    }

    private static function overrides(Resource $resource): bool
    {
        // a content type's own address (`ContentType::getPublicUrl()`) follows content's rule, as Hata's does
        return self::$overrides[$resource::class] ??= ! in_array((new ReflectionMethod($resource, 'getPublicUrl'))->class, [Resource::class, ContentType::class], true);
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
