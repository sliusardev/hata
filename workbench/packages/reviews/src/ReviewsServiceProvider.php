<?php

namespace Acme\Reviews;

use Acme\Reviews\Outgoing\NewTeamReview;
use Acme\Reviews\Outgoing\ThanksCustomer;
use Hata\Features\Feature;
use Hata\Hata;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\ServiceProvider;

/**
 * The package's own provider: what the whole site has whether or not a panel lists the plugin (tables, translations,
 * config, setting keys, features). It names no panel, resource, page or permission.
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
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'acme-reviews');

        Hata::outbox()->add(NewTeamReview::class)->add(ThanksCustomer::class);

        Hata::features()
            ->category('reviews', 'acme-reviews::features.category', order: 50)
            ->add(Feature::make('ask-for-review')->label('acme-reviews::features.ask.label')->description('acme-reviews::features.ask.description')->category('reviews'));

        app(SiteSettings::class)->define('acme_reviews_per_page', 'acme-reviews.per_page', 'int');
    }
}
