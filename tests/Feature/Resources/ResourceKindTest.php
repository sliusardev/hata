<?php

use App\Models\User;
use Hata\Models\Entry;
use Hata\Resources\Resource;
use Hata\Resources\ResourceKind;
use Hata\Resources\Resources;
use Hata\Resources\RoleResource;
use Hata\Resources\UserResource;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Permissions\PermissionRegistry;
use Tests\Fixtures\Content\BannersBlockType;
use Tests\Fixtures\Resources\CatalogSectionResource;
use Tests\Fixtures\Resources\MachineResource;
use Tests\Fixtures\Resources\MakerResource;
use Tests\Fixtures\Resources\ProductResource;

/**
 * A resource of the content kind (what a content type becomes): routed and registered by content, left out of the
 * site resources' generic routes.
 */
class BrochureContentResource extends Resource
{
    public static string $model = Entry::class;

    public function key(): string
    {
        return 'brochures';
    }

    public function kind(): ResourceKind
    {
        return ResourceKind::Content;
    }

    public function form(): array
    {
        return [];
    }

    public function table(): array
    {
        return [];
    }
}

it('gives Hata\'s users and roles the core kind, with their own routes', function () {
    $users = app(Resources::class)->get('users');

    expect($users)->toBeInstanceOf(UserResource::class)
        ->and($users->kind())->toBe(ResourceKind::Core)
        ->and(app(Resources::class)->get('roles'))->toBeInstanceOf(RoleResource::class)
        ->and(app(Resources::class)->get('roles')->kind())->toBe(ResourceKind::Core)
        ->and($users->routeName('edit'))->toBe('admin.users.edit')
        ->and($users->getUrl('edit', ['record' => 5]))->toEndWith('/admin/users/5/edit');
});

it('gives a site\'s resource the site kind, on the panel\'s generic routes', function () {
    $makers = app(Resources::class)->get('makers');

    expect($makers->kind())->toBe(ResourceKind::Site)
        ->and($makers->routeName('index'))->toBe('admin.resources.index')
        ->and($makers->getUrl())->toEndWith('/admin/resources/makers');
});

it('names a content resource\'s pages by content\'s routes', function () {
    $brochures = new BrochureContentResource;

    expect($brochures->routeName('edit'))->toBe('admin.content.edit');
});

it('accepts a content resource and leaves it out of the generic routes\' pattern', function () {
    $resources = new Resources(new PermissionRegistry);
    $resources->register(new MakerResource);
    $resources->register(new BrochureContentResource);

    expect($resources->find('brochures'))->toBeInstanceOf(BrochureContentResource::class)
        ->and($resources->pattern())->toBe('makers');
});

it('names a resource\'s extension targets, its own and the generic one', function () {
    $products = new ProductResource;

    expect($products->target())->toBe('resources.products')
        ->and($products->targets())->toBe(['resources.products', 'resources.*'])
        ->and($products->isAvailable())->toBeTrue()
        ->and($products->treeRelation())->toBeNull()
        ->and($products->hasPublicPages())->toBeFalse();
});

it('reads the tree of a resource with public pages from its address', function () {
    $sections = new CatalogSectionResource;
    app(Resources::class)->register($sections);

    expect($sections->treeRelation())->toBe('parent')
        ->and($sections->hasPublicPages())->toBeTrue();
});

it('makes a routable content type a public resource of the shared entries table, and a block type none', function () {
    app(ContentTypes::class)->register(new BannersBlockType);
    $resources = app(Resources::class);
    $pages = $resources->get('pages');
    $page = new Entry(['type' => 'pages']);

    expect($pages->hasPublicPages())->toBeTrue()
        ->and($resources->address($pages)?->isRootIn('en'))->toBeTrue()
        ->and($resources->address($pages)?->treeRelation())->toBe('parent')
        ->and($pages->pathIndex())->toBe(['type', 'locale', 'path'])
        ->and($pages->ownsRecord($page))->toBeTrue()
        ->and($pages->ownsRecord(new Entry(['type' => 'banners'])))->toBeFalse()
        ->and($resources->publicResourceOf($page))->toBe($pages)
        ->and($resources->publicResourceOf(new Entry(['type' => 'banners'])))->toBeNull()
        ->and($resources->get('banners')->hasPublicPages())->toBeFalse();
});

it('answers 404 on the pages of a resource that is not available, whatever its kind', function () {
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withRole('super-admin')->create());

    app(Resources::class)->register(new class extends MachineResource
    {
        public function key(): string
        {
            return 'retired-machines';
        }

        public function isAvailable(): bool
        {
            return false;
        }
    });

    $this->get(route('admin.resources.index', ['resource' => 'retired-machines']))->assertNotFound();
    $this->get(route('admin.resources.create', ['resource' => 'retired-machines']))->assertNotFound();
    $this->get(route('admin.resources.index', ['resource' => 'machines']))->assertOk()->assertDontSee('retired-machines');
});
