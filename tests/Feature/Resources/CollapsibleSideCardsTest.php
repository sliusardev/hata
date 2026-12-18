<?php

use App\Models\User;
use Hata\Hata;
use Hata\Panels\Panels;
use Hata\Resources\Resources;
use Hata\Support\Admin\Forms\FormCard;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;
use Tests\Fixtures\Resources\ProductResource;

beforeEach(function () {
    seedRolesAndPermissions();
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'products.view', 'products.create', 'products.edit'])->create());
});

/**
 * The opening tag of the element whose `data-test` is given.
 */
function sideCardTag(string $html, string $test): string
{
    preg_match('/<div\b(?:(?!>).)*data-test="'.preg_quote($test, '/').'"(?:(?!>).)*>/s', $html, $match);

    return $match[0] ?? '';
}

it('folds the side cards under their headings: Publication open, Language and translations folded, each kept in the browser', function () {
    app(Resources::class)->register(new ProductResource);

    $html = Livewire::test('hata::admin.resources.create', ['resource' => 'products'])->html();

    expect(sideCardTag($html, 'publication-card'))->toContain('data-collapsible')
        ->toContain('data-collapsed="false"')
        ->toContain('data-collapse-key="hata.collapsed.resources.products.publication"')
        ->and(sideCardTag($html, 'translations-card'))->toContain('data-collapsed="true"')
        ->toContain('data-collapse-key="hata.collapsed.resources.products.language"')
        // folded, its heading still names the language
        ->and($html)->toContain('data-test="translations-card-summary"');
});

it('draws a folded card open while it holds an error', function () {
    $html = Blade::render('<x-hata::admin.collapsible-card heading="Language" collapsible collapsed :error-keys="[\'locale\']" store-key="k">Inside</x-hata::admin.collapsible-card>');

    expect($html)->toContain('data-collapsed="false"')
        ->not->toContain('style="display: none"');
});

it('draws plain side cards when the resource turns folding off', function () {
    app(Resources::class)->register(new class extends ProductResource
    {
        public function key(): string
        {
            return 'plain-products';
        }

        public function collapsibleSideCards(): bool
        {
            return false;
        }
    });
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'plain-products.view', 'plain-products.create'])->create());

    $html = Livewire::test('hata::admin.resources.create', ['resource' => 'plain-products'])->html();

    expect(sideCardTag($html, 'publication-card'))->not->toContain('data-collapsible')
        ->and(sideCardTag($html, 'translations-card'))->not->toContain('data-collapsible');
});

it('folds a form card with a heading, unless collapsible: false, and leaves one without a heading as it was', function () {
    app(Resources::class)->register(new ProductResource);
    view()->addNamespace('form-fixtures', dirname(__DIR__, 3).'/workbench/resources/views/forms');
    Hata::formCards('resources.products')
        ->add(FormCard::info('stock', 'form-fixtures::info', area: 'side', heading: 'Stock', icon: 'cube'))
        ->add(FormCard::info('fixed', 'form-fixtures::info', area: 'side', heading: 'Fixed', collapsible: false))
        ->add(FormCard::info('bare', 'form-fixtures::info', area: 'side'));

    $html = Livewire::test('hata::admin.resources.create', ['resource' => 'products'])->html();

    expect(sideCardTag($html, 'form-card-stock'))->toContain('data-collapsible')
        ->toContain('data-collapse-key="hata.collapsed.resources.products.card.stock"')
        ->and(sideCardTag($html, 'form-card-fixed'))->not->toContain('data-collapsible')
        ->and($html)->toContain('Fixed')
        ->and(sideCardTag($html, 'form-card-bare'))->not->toContain('data-collapsible');
});

it('applies the kept states before the page is painted, with a script in each admin layout', function () {
    $script = "document.querySelectorAll('[data-collapse-key]:not([data-errored])')";

    $this->get('/admin')->assertOk()->assertSee($script, false)->assertDontSee('data-test="panel-top-navigation"', false);

    app(Panels::class)->get('admin')->topNavigation();
    $this->get('/admin')->assertOk()->assertSee($script, false)->assertSee('data-test="panel-top-navigation"', false);

    expect(Blade::render('<x-hata::layouts.focus>Inside</x-hata::layouts.focus>'))->toContain($script);
});
