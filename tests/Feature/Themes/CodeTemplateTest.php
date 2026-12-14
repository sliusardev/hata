<?php

use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Eloquent\Model;
use Tests\Fixtures\ProductsType;

/**
 * The products type with a template chosen in code (`ContentType::template()`), what the test sets.
 */
class CodeTemplateProductsType extends ProductsType
{
    public static ?string $template = null;

    public function template(Model $record): ?string
    {
        return static::$template;
    }
}

beforeEach(function () {
    CodeTemplateProductsType::$template = null;
    app(ContentTypes::class)->register(new CodeTemplateProductsType);
    app(SiteSettings::class)->put(['theme' => 'full']);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function codeTemplatedProduct(array $attributes = []): Entry
{
    return Entry::factory()->published()->create(['type' => 'products', 'title' => 'Mug', 'slug' => 'mug', 'path' => 'mug', 'fields' => ['price' => 5], ...$attributes]);
}

it('draws a record with the template its type chooses in code, before the editor\'s choice', function () {
    CodeTemplateProductsType::$template = 'contacts';
    codeTemplatedProduct(['template' => 'wide']);

    $this->get('/products/mug')->assertOk()
        ->assertSee('THEME full: templates/contacts')
        ->assertDontSee('THEME full: templates/wide')
        ->assertSee('<h1>Mug</h1>', escape: false);
});

it('needs no manifest entry for the template chosen in code', function () {
    // `contacts` is offered for no type in the manifest
    CodeTemplateProductsType::$template = 'contacts';
    codeTemplatedProduct();

    $this->get('/products/mug')->assertOk()->assertSee('THEME full: templates/contacts');
});

it('falls back to the editor\'s choice when the theme has no file for the code\'s template', function () {
    CodeTemplateProductsType::$template = 'missing';
    codeTemplatedProduct(['template' => 'wide']);

    $this->get('/products/mug')->assertOk()->assertSee('THEME full: templates/wide');
});

it('falls back to the type chain without a file or an editor\'s choice', function (?string $template) {
    CodeTemplateProductsType::$template = $template;
    codeTemplatedProduct();

    $this->get('/products/mug')->assertOk()->assertSee('THEME full: entry')->assertDontSee('templates/');
})->with(['a missing file' => 'missing', 'not a key' => '../entry', 'none' => null]);
