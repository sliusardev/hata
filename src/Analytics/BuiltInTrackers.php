<?php

namespace Hata\Analytics;

/**
 * Hata's own trackers: Google Analytics, Google Tag Manager and the Facebook (Meta) Pixel, each on while its number is
 * set (`hata.analytics.*`, Site settings → Analytics). A number goes into a script, so one of another shape, from
 * `config/hata.php` too, is taken for none.
 */
final class BuiltInTrackers
{
    /**
     * The shape of each number, by its setting.
     */
    public const array PATTERNS = [
        'google' => '/\AG-[A-Z0-9]{4,20}\z/',
        'gtm' => '/\AGTM-[A-Z0-9]{4,12}\z/',
        'meta' => '/\A[0-9]{5,20}\z/',
    ];

    private const array GOOGLE_COOKIES = ['_ga', '_ga_*', '_gid', '_gat*', '_gcl_*'];

    /**
     * Google's queue, and what the visitor agreed to: sent before anything else, once for both of Google's trackers.
     * Nothing about consent is said when the site does not ask for it.
     */
    private const string GOOGLE_QUEUE = 'window.dataLayer=window.dataLayer||[];window.gtag=window.gtag||function(){dataLayer.push(arguments)};';

    private const string GOOGLE_CONSENT = <<<'JS'
        if(!window.hataGoogleConsent){window.hataGoogleConsent=true;(function(){function all(v){return{ad_storage:v,ad_user_data:v,ad_personalization:v,analytics_storage:v}}gtag('consent','default',all('denied'));gtag('consent','update',all('granted'))})()}
        JS;

    private const string META_QUEUE = <<<'JS'
        !function(f,n){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[]}(window);
        JS;

    /**
     * The four events of a shop under Meta's names; another name is not sent.
     */
    private const string META_EVENT = <<<'JS'
        function(n,d){var m={view_item:'ViewContent',add_to_cart:'AddToCart',begin_checkout:'InitiateCheckout',purchase:'Purchase'}[n];if(!m||!window.fbq)return;var i=d.items||[];fbq('track',m,{value:d.value,currency:d.currency,content_type:'product',content_ids:i.map(function(x){return x.item_id}),num_items:i.reduce(function(s,x){return s+(x.quantity||1)},0)},d.transaction_id?{eventID:String(d.transaction_id)}:{})}
        JS;

    /**
     * @return list<Tracker>
     */
    public static function all(): array
    {
        return [
            Tracker::make('google-analytics')
                ->label('hata::site_settings.analytics.google')
                ->script(fn (): ?string => self::address('google', 'https://www.googletagmanager.com/gtag/js?id='))
                ->start(fn (): ?string => self::code('google', fn (string $id): string => self::google()."gtag('js',new Date());gtag('config','{$id}');"))
                ->event("function(n,d){window.gtag&&gtag('event',n,d)}")
                ->cookies(self::GOOGLE_COOKIES)
                ->order(10),
            Tracker::make('google-tag-manager')
                ->label('hata::site_settings.analytics.gtm')
                ->script(fn (): ?string => self::address('gtm', 'https://www.googletagmanager.com/gtm.js?id='))
                ->start(fn (): ?string => self::code('gtm', fn (): string => self::google()."dataLayer.push({'gtm.start':new Date().getTime(),event:'gtm.js'});"))
                ->event('function(n,d){dataLayer.push({ecommerce:null});dataLayer.push({event:n,ecommerce:d})}')
                ->cookies(self::GOOGLE_COOKIES)
                ->order(20),
            Tracker::make('meta-pixel')
                ->label('hata::site_settings.analytics.meta')
                ->script(fn (): ?string => self::number('meta') === null ? null : 'https://connect.facebook.net/en_US/fbevents.js')
                ->start(fn (): ?string => self::code('meta', fn (string $id): string => self::META_QUEUE."fbq('init','{$id}');fbq('track','PageView');"))
                ->event(self::META_EVENT)
                ->cookies(['_fbp', '_fbc'])
                ->order(30),
        ];
    }

    private static function number(string $setting): ?string
    {
        $number = config('hata.analytics.'.$setting);
        $number = is_int($number) ? (string) $number : $number;

        return is_string($number) && preg_match(self::PATTERNS[$setting], $number) === 1 ? $number : null;
    }

    private static function address(string $setting, string $base): ?string
    {
        $number = self::number($setting);

        return $number === null ? null : $base.$number;
    }

    /**
     * @param  callable(string): string  $code
     */
    private static function code(string $setting, callable $code): ?string
    {
        $number = self::number($setting);

        return $number === null ? null : $code($number);
    }

    private static function google(): string
    {
        return self::GOOGLE_QUEUE.(config('hata.analytics.consent') ? self::GOOGLE_CONSENT : '');
    }
}
