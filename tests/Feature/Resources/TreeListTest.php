<?php

use App\Models\User;
use Hata\Resources\Resources;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Resources\CatalogSection;
use Tests\Fixtures\Resources\CatalogSectionResource;

/**
 * The list of a site resource whose public pages nest in a parent (`publicAddress()->nestedIn('parent')`): a tree,
 * as the content lists are.
 */
beforeEach(function () {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
    app(Resources::class)->register(new CatalogSectionResource);
    seedRolesAndPermissions();

    test()->actingAs(User::factory()->withPermissions(['admin.access', 'catalog-sections.view', 'catalog-sections.edit', 'catalog-sections.delete'])->create());
});

function treeSection(string $slug, ?CatalogSection $parent = null, string $locale = 'en'): CatalogSection
{
    return CatalogSection::create(['name' => ucfirst($slug), 'slug' => $slug, 'parent_id' => $parent?->id, 'locale' => $locale]);
}

/**
 * @param  array<string, mixed>  $query
 */
function sectionList(array $query = []): Testable
{
    return Livewire::withQueryParams($query)->test('hata::admin.resources.index', ['resource' => 'catalog-sections']);
}

function sectionDepth(CatalogSection $section, int $depth): string
{
    return 'data-depth="'.$depth.'" data-depth-of="'.$section->id.'"';
}

it('lists the records in tree order, each language\'s tree in turn, indented by depth', function () {
    $pumps = treeSection('pumps');
    treeSection('pumps-extra');
    $deep = treeSection('deep', $pumps);
    $deeper = treeSection('deeper', $deep);
    treeSection('aqua', locale: 'uk');

    sectionList()
        ->assertSet('sort', '')
        ->assertSeeInOrder(['Pumps', 'Deep', 'Deeper', 'Pumps-extra', 'Aqua'])
        ->assertSeeHtml([sectionDepth($pumps, 0), sectionDepth($deep, 1), sectionDepth($deeper, 2)]);
});

it('goes flat when sorted by a column, and back to the tree with Tree order', function () {
    $pumps = treeSection('pumps');
    $deep = treeSection('deep', $pumps);

    sectionList()
        ->call('sortBy', 'name')
        ->assertSeeInOrder(['Deep', 'Pumps'])
        ->assertDontSeeHtml('data-depth-of="'.$deep->id.'"')
        ->assertSeeHtml('data-test="tree-order"')
        ->call('resetSort')
        ->assertSeeInOrder(['Pumps', 'Deep'])
        ->assertSeeHtml(sectionDepth($deep, 1));
});

it('costs the same queries for 1 and 20 records', function () {
    $count = function (): int {
        sectionList();
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        sectionList();

        return $queries;
    };

    $parent = treeSection('root');
    $few = $count();

    foreach (range(1, 19) as $index) {
        $parent = treeSection('s'.$index, $index % 4 === 0 ? null : $parent);
    }

    expect($count())->toBe($few);
});
