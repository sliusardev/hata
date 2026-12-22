<?php

namespace Acme\Reviews;

use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\ServiceProvider;

/**
 * The package's own provider: what the whole site has whether or not a panel lists the plugin (tables, translations,
 * config, setting keys). It names no panel, resource, page or permission.
 */
class ReviewsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        config(['acme-reviews' => ['per_page' => 10, ...config('acme-reviews', [])]]);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'acme-reviews');

        app(SiteSettings::class)->define('acme_reviews_per_page', 'acme-reviews.per_page', 'int');
    }
}
