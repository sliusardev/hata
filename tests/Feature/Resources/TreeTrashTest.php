<?php

use App\Models\User;
use Hata\Actions\Resources\DeleteRecord;
use Hata\Actions\Resources\ForceDeleteRecord;
use Hata\Actions\Resources\PruneRecordTrash;
use Hata\Models\Entry;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Eloquent\Model;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Content\BannersBlockType;
use Tests\Fixtures\Resources\CatalogSection;
use Tests\Fixtures\Resources\CatalogSectionResource;

/**
 * The trash of a tree (Review Focus 5): a record goes to the trash with the records under it, a restored record
 * brings its trashed parents back first and the records that went with it, the dialogs count what goes along, and a
 * record deleted for good takes the trashed records under it. For a site resource and for a content type alike.
 */
beforeEach(function () {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
    app(Resources::class)->register(new CatalogSectionResource);
    seedRolesAndPermissions();

    test()->actingAs(User::factory()->withRole('admin')->create());
});

function trashSection(string $slug, ?CatalogSection $parent = null, string $locale = 'en'): CatalogSection
{
    return CatalogSection::create(['name' => ucfirst($slug), 'slug' => $slug, 'parent_id' => $parent?->id, 'locale' => $locale]);
}

/**
 * @param  array<string, mixed>  $query
 */
function treeTrashList(string $resource, array $query = []): Testable
{
    return Livewire::withQueryParams($query)->test('hata::admin.resources.index', ['resource' => $resource]);
}

/**
 * A parent with two children, and a third record beside it: models of the resource, made by `$make(slug, parent)`.
 *
 * @return array{0: Model, 1: Model, 2: Model, 3: Model}
 */
function treeOf(Closure $make): array
{
    $parent = $make('parent', null);

    return [$parent, $make('first', $parent), $make('second', $parent), $make('beside', null)];
}

dataset('trees', [
    'site resource' => ['catalog-sections', fn (string $slug, $parent) => trashSection($slug, $parent)],
    'content type' => ['pages', fn (string $slug, $parent) => Entry::factory()->create([
        'title' => ucfirst($slug), 'slug' => $slug, 'path' => $parent === null ? $slug : $parent->path.'/'.$slug, 'parent_id' => $parent?->id,
    ])],
]);

it('moves the children to the trash with their parent, counting them in the dialog', function (string $resource, Closure $make) {
    [$parent, $first, $second, $beside] = treeOf($make);

    treeTrashList($resource)
        ->call('confirmRowAction', 'delete', $parent->getKey())
        ->assertSeeHtml('data-test="delete-descendants"')
        ->assertSee(trans_choice('hata::resources.trash.with_descendants', 2))
        ->call('deleteRecord', $parent->getKey());

    expect($parent->fresh()->trashed())->toBeTrue()
        ->and($first->fresh()->trashed())->toBeTrue()
        ->and($second->fresh()->trashed())->toBeTrue()
        ->and($beside->fresh()->trashed())->toBeFalse();

    treeTrashList($resource)
        ->call('confirmRowAction', 'delete', $beside->getKey())
        ->assertDontSeeHtml('data-test="delete-descendants"');
})->with('trees');

it('restores a child\'s trashed parent first, and only the records that went with the restored one', function (string $resource, Closure $make) {
    [$parent, $first, $second] = treeOf($make);
    $definition = app(Resources::class)->get($resource);
    $this->travel(-5)->minutes();
    app(DeleteRecord::class)->handle(auth()->user(), $definition, $second);
    $this->travelBack();
    app(DeleteRecord::class)->handle(auth()->user(), $definition, $parent);

    treeTrashList($resource, ['tab' => 'trash'])->call('confirmRowAction', 'restore', $first->getKey());

    expect($parent->fresh()->trashed())->toBeFalse()
        ->and($first->fresh()->trashed())->toBeFalse()
        ->and($second->fresh()->trashed())->toBeTrue();

    treeTrashList($resource, ['tab' => 'trash'])->call('confirmRowAction', 'restore', $second->getKey());

    expect($second->fresh()->trashed())->toBeFalse();
})->with('trees');

it('restores a parent with the children that went with it', function (string $resource, Closure $make) {
    [$parent, $first, $second] = treeOf($make);
    app(DeleteRecord::class)->handle(auth()->user(), app(Resources::class)->get($resource), $parent);

    treeTrashList($resource, ['tab' => 'trash'])->call('confirmRowAction', 'restore', $parent->getKey());

    expect($parent->fresh()->trashed())->toBeFalse()
        ->and($first->fresh()->trashed())->toBeFalse()
        ->and($second->fresh()->trashed())->toBeFalse();
})->with('trees');

it('deletes for good the trashed records under a record, counting them in the dialog', function (string $resource, Closure $make) {
    [$parent, $first, $second, $beside] = treeOf($make);
    app(DeleteRecord::class)->handle(auth()->user(), app(Resources::class)->get($resource), $parent);

    treeTrashList($resource, ['tab' => 'trash'])
        ->call('confirmRowAction', 'force-delete', $parent->getKey())
        ->assertSee(trans_choice('hata::resources.trash.with_descendants', 2))
        ->call('runPendingRowAction');

    $model = $parent::class;

    expect($model::withTrashed()->whereKey([$parent->getKey(), $first->getKey(), $second->getKey()])->count())->toBe(0)
        ->and($beside->fresh())->not->toBeNull();
})->with('trees');

it('moves picked rows to the trash parents first, counting a child that went with its parent', function (string $resource, Closure $make) {
    [$parent, $first, $second, $beside] = treeOf($make);

    treeTrashList($resource)
        ->set('selected', [(string) $first->getKey(), (string) $parent->getKey()])
        ->call('confirmBulkAction', 'delete')
        ->call('runPendingBulkAction')
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => $params['slots']['text'] === trans_choice('hata::resources.messages.trashed_many', 2));

    expect($second->fresh()->trashed())->toBeTrue()->and($beside->fresh()->trashed())->toBeFalse();
})->with('trees');

it('prunes the content types with the resources, each with its trashed subtree, and leaves the block types to content\'s prune', function () {
    app(ContentTypes::class)->register(new BannersBlockType);
    $old = Entry::factory()->create(['slug' => 'old']);
    $below = Entry::factory()->childOf($old)->create(['slug' => 'below']);
    $below->delete();
    $old->delete();
    // the child is in the trash too, since later: it goes with its parent whenever it was trashed
    Entry::withTrashed()->whereKey($old->id)->update(['deleted_at' => now()->subDays(60)]);
    $banner = Entry::factory()->create(['type' => 'banners', 'slug' => 'old']);
    $banner->delete();
    Entry::withTrashed()->whereKey($banner->id)->update(['deleted_at' => now()->subDays(60)]);
    $section = trashSection('old');
    $section->delete();
    CatalogSection::withTrashed()->whereKey($section->id)->update(['deleted_at' => now()->subDays(60)]);

    app(PruneRecordTrash::class)->handle();

    expect(Entry::withTrashed()->find($old->id))->toBeNull()
        ->and(Entry::withTrashed()->find($below->id))->toBeNull()
        ->and(Entry::withTrashed()->find($banner->id))->not->toBeNull()
        ->and(CatalogSection::withTrashed()->find($section->id))->toBeNull();

    $this->artisan('hata:content-prune-trash')->assertSuccessful();

    expect(Entry::withTrashed()->find($banner->id))->toBeNull();
});

it('deletes a trashed child for good and leaves its parent in the trash', function () {
    [$parent, $first, $second] = treeOf(fn (string $slug, $parent) => trashSection($slug, $parent));
    $definition = app(Resources::class)->get('catalog-sections');
    app(DeleteRecord::class)->handle(auth()->user(), $definition, $parent);

    app(ForceDeleteRecord::class)->handle(auth()->user(), $definition, $first->fresh());

    expect(CatalogSection::withTrashed()->find($first->getKey()))->toBeNull()
        ->and(CatalogSection::onlyTrashed()->whereKey([$parent->getKey(), $second->getKey()])->count())->toBe(2);
});

it('restores picked rows parents first, bringing back what went with each, whatever the order of the picks', function (string $resource, Closure $make) {
    [$parent, $first, $second] = treeOf($make);
    app(DeleteRecord::class)->handle(auth()->user(), app(Resources::class)->get($resource), $parent);

    treeTrashList($resource, ['tab' => 'trash'])
        ->set('selected', [(string) $first->getKey(), (string) $parent->getKey()])
        ->call('confirmBulkAction', 'restore')
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => $params['slots']['text'] === trans_choice('hata::resources.trash.restored_many', 2));

    expect($parent->fresh()->trashed())->toBeFalse()
        ->and($first->fresh()->trashed())->toBeFalse()
        ->and($second->fresh()->trashed())->toBeFalse();
})->with('trees');
