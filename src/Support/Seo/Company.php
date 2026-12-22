<?php

namespace Hata\Support\Seo;

use Hata\Support\Localization\ContentLocales;
use Hata\Support\Localization\Countries;

/**
 * The company the site belongs to, as entered in Site settings → Company (config `hata.company`), in one content
 * language: what `hata_company()` gives a theme and `SiteSchema` prints. A text the language lacks is the default
 * language's.
 *
 * Cost: none; the settings are already applied to config for the request.
 */
final readonly class Company
{
    /**
     * @param  'Organization'|'LocalBusiness'  $type
     * @param  list<string>  $phones  the main one first
     * @param  string|null  $country  a two-letter code
     * @param  list<string>  $links  the company's pages on social networks
     */
    private function __construct(
        public string $name,
        public string $type,
        public ?string $legalName,
        public array $phones,
        public ?string $email,
        public ?string $street,
        public ?string $city,
        public ?string $region,
        public ?string $postalCode,
        public ?string $country,
        public array $links,
        private string $locale,
    ) {}

    /**
     * The company in the given content language, or in this request's.
     */
    public static function for(?string $locale = null): self
    {
        $locale ??= app(ContentLocales::class)->current()->code;

        return new self(
            name: SiteName::for($locale),
            type: config('hata.company.type') === 'LocalBusiness' ? 'LocalBusiness' : 'Organization',
            legalName: self::text(config('hata.company.legal_name')),
            phones: self::texts(config('hata.company.phones')),
            email: self::text(config('hata.company.email')),
            street: self::inLanguage('street', $locale),
            city: self::inLanguage('city', $locale),
            region: self::inLanguage('region', $locale),
            postalCode: self::text(config('hata.company.postal_code')),
            country: self::text(config('hata.company.country')),
            links: self::texts(config('hata.company.links')),
            locale: $locale,
        );
    }

    /**
     * The main phone.
     */
    public function phone(): ?string
    {
        return $this->phones[0] ?? null;
    }

    /**
     * What a link to a phone (the main one by default) has in its `href`: `tel:+380441234567`; '' without one.
     */
    public function phoneUrl(?string $phone = null): string
    {
        $phone ??= $this->phone();

        return $phone === null ? '' : 'tel:'.preg_replace('/(?!^\+)\D/', '', trim($phone));
    }

    /**
     * The address on one line, without the country; null without a street and a city.
     */
    public function address(): ?string
    {
        return $this->hasAddress()
            ? implode(', ', array_filter([$this->street, $this->city, $this->region, $this->postalCode], filled(...)))
            : null;
    }

    public function hasAddress(): bool
    {
        return $this->street !== null || $this->city !== null;
    }

    /**
     * The country's name in the company's language.
     */
    public function countryName(): ?string
    {
        return $this->country === null ? null : Countries::name($this->country, $this->locale);
    }

    private static function inLanguage(string $setting, string $locale): ?string
    {
        $texts = config('hata.company.'.$setting);

        return is_array($texts)
            ? self::text($texts[$locale] ?? null) ?? self::text($texts[app(ContentLocales::class)->defaultCode()] ?? null)
            : null;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * @return list<string>
     */
    private static function texts(mixed $values): array
    {
        return is_array($values) ? array_values(array_filter(array_map(self::text(...), $values), is_string(...))) : [];
    }
}
