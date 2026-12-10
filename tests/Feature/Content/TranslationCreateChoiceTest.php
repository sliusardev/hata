<?php

use App\Models\User;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\ProductsType;

beforeEach(function () {
    seedRolesAndPermissions();

    app(SiteSettings::class)->put([
        'content_locales' => [
            ['code' => 'en', 'active' => true],
            ['code' => 'uk', 'active' => true],
        ],
        'content_default_locale' => 'en',
    ]);

    $this->actingAs(User::factory()->withRole('editor')->create());
});

/**
 * @param  array<string, string>  $query
 */
function newTranslationForm(array $query, string $type = 'pages'): Testable
{
    return Livewire::withQueryParams($query)->test('hata::admin.content.create', ['type' => $type]);
}

it('opens an empty form for a new translation', function () {
    $parent = Entry::factory()->create(['slug' => 'company', 'path' => 'company']);
    $parentUk = Entry::factory()->translationOf($parent, 'uk')->create(['slug' => 'kompaniia', 'path' => 'kompaniia']);
    $source = Entry::factory()->childOf($parent)->published()->create([
        'title' => 'Our history', 'slug' => 'history', 'path' => 'company/history', 'excerpt' => 'Since 1990', 'body' => '<p>Long ago</p>',
        'seo_title' => 'History', 'template' => 'wide',
    ]);

    newTranslationForm(['from' => (string) $source->id, 'locale' => 'uk'])
        ->assertSet('copy', false)
        ->assertSet('locale', 'uk')
        ->assertSet('form.title', '')
        ->assertSet('form.slug', '')
        ->assertSet('form.body', '')
        ->assertSet('form.excerpt', '')
        ->assertSet('form.seo_title', '')
        ->assertSet('form.template', 'wide')
        ->assertSet('form.parent_id', (string) $parentUk->id)
        ->assertSet('form.author_id', (string) auth()->id())
        ->assertSee(__('hata::content.form.translation.title_empty', ['title' => 'Our history', 'language' => 'EN']))
        ->set('form.title', 'Наша історія')
        ->set('form.slug', 'nasha-istoriia')
        ->call('save')
        ->assertHasNoErrors();

    $translation = Entry::query()->where('locale', 'uk')->where('title', 'Наша історія')->firstOrFail();

    expect($translation->entry_group_id)->toBe($source->entry_group_id)
        ->and($translation->parent_id)->toBe($parentUk->id);
});

it('fills the shared fields of an empty form with the group values', function () {
    app(ContentTypes::class)->register(new ProductsType);
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'products.view', 'products.create', 'products.edit'])->create());
    $source = Entry::factory()->create(['type' => 'products', 'slug' => 'table', 'path' => 'table', 'title' => 'Table', 'fields' => ['subtitle' => 'Oak']]);
    $source->group->update(['type' => 'products', 'shared' => ['price' => 10]]);

    newTranslationForm(['from' => (string) $source->id, 'locale' => 'uk'], 'products')
        ->assertSet('form.title', '')
        ->assertSet('form.fields.price', '10')
        ->assertSet('form.fields.subtitle', '');
});

it('opens a copy with copy=1', function () {
    $source = Entry::factory()->published()->create(['title' => 'Our history', 'slug' => 'history', 'path' => 'history', 'body' => '<p>Long ago</p>']);

    newTranslationForm(['from' => (string) $source->id, 'locale' => 'uk', 'copy' => '1'])
        ->assertSet('copy', true)
        ->assertSet('form.title', 'Our history')
        ->assertSet('form.body', '<p>Long ago</p>')
        ->assertSet('form.slug', 'our-history')
        ->assertSee(__('hata::content.form.translation.title', ['title' => 'Our history', 'language' => 'EN']));
});

it('offers both choices in the language card', function () {
    $page = Entry::factory()->published()->create(['title' => 'Home']);

    Livewire::test('hata::admin.content.edit', ['type' => 'pages', 'entry' => $page])
        ->assertSeeHtml('data-test="translation-create-uk"')
        ->assertSeeHtml('data-test="translation-create-empty-uk"')
        ->assertSeeHtml('data-test="translation-create-copy-uk"')
        ->assertSee(e(route('admin.content.create', ['type' => 'pages', 'from' => $page->id, 'locale' => 'uk'])), false)
        ->assertSee(e(route('admin.content.create', ['type' => 'pages', 'from' => $page->id, 'locale' => 'uk', 'copy' => 1])), false)
        ->assertSee(__('hata::content.translations.create_copy', ['language' => 'English']));
});

it('links a grey chip to the empty form', function () {
    $page = Entry::factory()->published()->create(['title' => 'Home']);

    $chips = Str::of(Livewire::test('hata::admin.content.index', ['type' => 'pages'])->html())
        ->after('data-test="translations-'.$page->id.'"')->before('</div>')->toString();

    expect($chips)->toContain('data-test="chip-uk" data-state="missing"')
        ->toContain('href="'.e(route('admin.content.create', ['type' => 'pages', 'from' => $page->id, 'locale' => 'uk'])).'"')
        ->not->toContain('copy=1');
});
