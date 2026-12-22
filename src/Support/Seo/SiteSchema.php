<?php

namespace Hata\Support\Seo;

use Hata\Content\ContentType;
use Hata\Models\Entry;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Settings\SiteLogo;

/**
 * The structured data Hata prints itself, each a block of `PageMeta::schema()`: the company and the site on the home
 * page (`organization`, `website`), the way to a record (`breadcrumbs`) and an article (`article`). A page's own
 * `publicMeta()` and the modules' run later, so each may be replaced or removed by its key.
 *
 * Cost: no query, but on the home page the site logo's (`SiteLogo`, shared with the layout that prints it).
 */
final class SiteSchema
{
    /**
     * The blocks of a language's home page. `WebSite` names the whole domain, and a search engine reads it at the
     * domain's root alone, so only the default language's home has it.
     */
    public static function home(PageMeta $meta): void
    {
        $locales = app(ContentLocales::class);
        $company = Company::for();
        $url = self::siteUrl();
        $id = $url.'#organization';
        $logo = SiteLogo::url('light');

        $meta->schema('organization', [
            // a place without an address is no LocalBusiness to a search engine
            '@type' => $company->hasAddress() ? $company->type : 'Organization',
            '@id' => $id,
            'name' => $company->name,
            'legalName' => $company->legalName,
            'url' => $url,
            'logo' => $logo === null ? null : url($logo),
            'telephone' => count($company->phones) === 1 ? $company->phone() : $company->phones,
            'email' => $company->email,
            'address' => $company->hasAddress() ? [
                '@type' => 'PostalAddress',
                'streetAddress' => $company->street,
                'addressLocality' => $company->city,
                'addressRegion' => $company->region,
                'postalCode' => $company->postalCode,
                'addressCountry' => $company->country,
            ] : null,
            'sameAs' => $company->links,
        ]);

        if ($locales->current()->code === $locales->defaultCode()) {
            $meta->schema('website', [
                '@type' => 'WebSite',
                '@id' => $url.'#website',
                'name' => $company->name,
                'url' => $url,
                'inLanguage' => $locales->current()->hreflang(),
                'publisher' => ['@id' => $id],
            ]);
        }
    }

    /**
     * The trail as a page shows it; null for a trail of one step, which says nothing. Only the last step, the page
     * itself, may go without an address.
     *
     * @param  list<array{label: string, url: string|null}>  $trail
     * @return array<string, mixed>|null
     */
    public static function breadcrumbs(array $trail): ?array
    {
        $last = array_key_last($trail);
        $steps = [];

        foreach ($trail as $index => $step) {
            if ($step['label'] !== '' && ($step['url'] !== null || $index === $last)) {
                $steps[] = ['@type' => 'ListItem', 'position' => count($steps) + 1, 'name' => $step['label'], 'item' => $step['url']];
            }
        }

        return count($steps) < 2 ? null : ['@type' => 'BreadcrumbList', 'itemListElement' => $steps];
    }

    /**
     * A content record as its type's `schemaType()`; null for a type that is none. The author is left out: Hata's
     * pages do not show one (a site that does adds it in `publicMeta()`).
     *
     * @return array<string, mixed>|null
     */
    public static function article(Entry $entry, ContentType $type, string $url, ?string $description): ?array
    {
        $schemaType = $type->schemaType();

        if ($schemaType === null) {
            return null;
        }

        $image = $type->supports('image') && $entry->image !== null && PageMeta::isShareable($entry->image) ? $entry->image : null;
        $timezone = (string) config('hata.panel.timezone');
        $published = $type->supports('publication') ? $entry->published_at : null;
        // a record prepared before its date was not changed since: it was published
        $modified = $published !== null && $entry->updated_at?->lt($published) ? $published : $entry->updated_at;

        return [
            '@type' => $schemaType,
            'headline' => $entry->title,
            'description' => PageMeta::normalizeDescription($description),
            'image' => $image === null ? null : url($image->url()),
            'datePublished' => $published?->tz($timezone)->toIso8601String(),
            'dateModified' => $modified?->tz($timezone)->toIso8601String(),
            'inLanguage' => app(ContentLocales::class)->current()->hreflang(),
            'mainEntityOfPage' => $url,
            'publisher' => ['@type' => 'Organization', 'name' => SiteName::current(), 'url' => self::siteUrl()],
        ];
    }

    /**
     * The site's one address: the default language's home.
     */
    private static function siteUrl(): string
    {
        $locales = app(ContentLocales::class);

        return $locales->route('home', [], $locales->defaultCode());
    }
}
