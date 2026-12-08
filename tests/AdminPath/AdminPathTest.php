<?php

use App\Models\User;
use Hata\Models\Entry;
use Hata\Support\Localization\ReservedSlugs;
use Hata\Support\Settings\SiteSettings;

beforeEach(function () {
    seedRolesAndPermissions();
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
});

it('serves the admin under a configured path', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'users.view'])->create());

    $this->get('/cp-7f3k')->assertOk();
    $this->get('/admin')->assertNotFound();
    $this->get('/cp-7f3k/users')->assertSuccessful();

    expect(route('admin.dashboard'))->toEndWith('/cp-7f3k')
        ->and(route('admin.media.index'))->toEndWith('/cp-7f3k/media');
});

it('frees the default admin slug for content', function () {
    Entry::factory()->page()->published()->create(['title' => 'Admin of the house', 'slug' => 'admin', 'path' => 'admin']);

    $this->get('/admin')->assertOk()->assertSee('Admin of the house');
});

it('reserves the configured path for content', function () {
    $reserved = app(ReservedSlugs::class);

    expect($reserved->contains('cp-7f3k'))->toBeTrue()
        ->and($reserved->contains('admin'))->toBeFalse();
});

it('never names the custom admin path in robots.txt, which still points to the sitemap', function () {
    $body = $this->get('/robots.txt')->assertOk()->getContent();

    expect($body)->not->toContain('cp-7f3k')
        ->and($body)->not->toContain('admin')
        ->and($body)->toContain('Sitemap: '.url('sitemap.xml'));
});

it('leaves a miss under the configured admin path to Laravel, and draws one under the freed slug with the theme', function () {
    app(SiteSettings::class)->put(['theme' => 'full']);

    $this->get('/cp-7f3k/nope')->assertNotFound()->assertDontSee('THEME full');
    $this->get('/admin/nope')->assertNotFound()->assertSee('THEME full: 404');
});

it('serves the resources\' pages, replaced ones too, under the configured path', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'makers.view', 'machines.view'])->create());

    $this->get('/cp-7f3k/resources/makers')->assertOk()->assertSeeHtml('data-test="custom-makers-index"');
    $this->get('/cp-7f3k/resources/machines')->assertOk()->assertDontSeeHtml('data-test="custom-makers-index"');
    $this->get('/admin/resources/makers')->assertNotFound();

    expect(route('admin.resources.index', 'makers'))->toEndWith('/cp-7f3k/resources/makers');
});

it('serves a page under the configured path', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'reports.view'])->create());

    $this->get('/cp-7f3k/reports')->assertOk()->assertSeeHtml('data-test="page-reports"');
    $this->get('/admin/reports')->assertNotFound();

    expect(route('admin.pages.reports'))->toEndWith('/cp-7f3k/reports');
});
