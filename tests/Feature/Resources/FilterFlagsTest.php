<?php

use App\Models\User;
use Hata\Enums\SystemRole;
use Hata\Hata;
use Hata\Resources\Resources;
use Hata\Support\Admin\Lists\TableFilter;
use Hata\Support\Settings\SiteSettings;
use Hata\Tables\Filters\SelectFilter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Pages\ReportsPage;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\Product;
use Tests\Fixtures\Resources\ProductResource;

beforeEach(function () {
    seedRolesAndPermissions();
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true]],
        'content_default_locale' => 'en',
    ]);

    app(Resources::class)->register(new class extends ProductResource
    {
        public function key(): string
        {
            return 'shelf-products';
        }

        public function filters(): array
        {
            return [
                // what the list is about: kept by Clear filters, and no reason to offer it
                SelectFilter::make('code')->options(['tools' => 'Tools', 'parts' => 'Parts'])->persistsOnClear(),
                // where a product sits: narrows the rows, not what "Empty the trash" empties
                SelectFilter::make('name')->options(['Drill' => 'Drill', 'Saw' => 'Saw'])->rowsOnly(),
            ];
        }
    });
    Cache::put('resources.prune_trash.shelf-products', true, now()->addHour());

    $this->actingAs(User::factory()->withRole(SystemRole::SuperAdmin->value)->create());
});

function shelfProduct(string $name, string $code): Product
{
    return Product::query()->create(['name' => $name, 'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)), 'search_index' => mb_strtolower($name), 'locale' => 'en', 'code' => $code]);
}

/**
 * @param  array<string, mixed>  $query
 */
function shelfList(array $query = []): Testable
{
    return Livewire::withQueryParams($query)->test('hata::admin.resources.index', ['resource' => 'shelf-products']);
}

it('keeps a persistsOnClear() filter through Clear filters, and does not count it as filtering', function () {
    shelfProduct('Drill', 'tools');

    shelfList(['filter' => ['code' => 'parts']])
        ->assertSeeHtml('data-test="list-empty"')
        ->assertDontSeeHtml('wire:click="clearFilters"');

    shelfList(['filter' => ['code' => 'tools', 'name' => 'Saw']])
        ->assertSeeHtml('wire:click="clearFilters"')
        ->call('clearFilters')
        ->assertSet('filters', ['code' => 'tools'])
        ->assertSee('Drill');
});

it('narrows the rows only with a rowsOnly() filter: "Empty the trash" empties the rest too', function () {
    $drill = shelfProduct('Drill', 'tools');
    $saw = shelfProduct('Saw', 'tools');
    $part = shelfProduct('Saw', 'parts');
    $drill->delete();
    $saw->delete();
    $part->delete();

    $list = shelfList(['tab' => 'trash', 'filter' => ['code' => 'tools', 'name' => 'Drill']]);

    expect($list->html())->toContain('data-test="list-row-'.$drill->id.'"')->not->toContain('data-test="list-row-'.$saw->id.'"');

    // the dialog counts and empties the trashed tools, whatever their name; the parts are not listed
    $list->mountAction('emptyTrash', placement: 'toolbar')
        ->assertSeeHtml(trans_choice('hata::resources.trash.empty_confirm', 2))
        ->callMountedAction();

    expect(Product::withTrashed()->whereKey([$drill->id, $saw->id])->count())->toBe(0)
        ->and(Product::withTrashed()->find($part->id))->not->toBeNull();
});

it('keeps a page\'s persisting filter through its Clear filters as well', function () {
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'reports.view'])->create());
    $machine = new Machine;
    $machine->forceFill(['name' => 'Drill', 'power' => 10, 'featured' => true])->save();

    Hata::filters('pages.reports')->add(new TableFilter(
        key: 'strong',
        label: 'Strong',
        options: fn (): array => ['1' => 'Strong'],
        apply: fn ($query, string $value) => $query->where('power', '>', 5),
        persistsOnClear: true,
    ));

    Livewire::withQueryParams(['filter' => ['strong' => '1', 'featured' => '1']])->test(ReportsPage::class)
        ->call('clearFilters')
        ->assertSet('filters', ['strong' => '1']);
});
