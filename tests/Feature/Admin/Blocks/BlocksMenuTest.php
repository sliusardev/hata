<?php

use App\Models\User;
use Hata\Support\Admin\AdminMenu;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Content\Types\Blocks\ContactsBlock;
use Hata\Support\Content\Types\Blocks\MenuBlock;
use Hata\Support\Content\Types\Blocks\SliderBlock;
use Hata\Support\Content\Types\Blocks\TextBlock;
use Hata\Support\Settings\SiteSettings;

beforeEach(function () {
    app(ContentTypes::class)
        ->register(new TextBlock)
        ->register(new ContactsBlock)
        ->register(new SliderBlock)
        ->register(new MenuBlock);
    seedRolesAndPermissions();
});

/**
 * The Content group's rows for a user: key => children keys.
 *
 * @return array<string, list<string>>
 */
function blockMenuRows(User $user): array
{
    $menu = app(AdminMenu::class);

    return collect($menu->tree($menu->for($user)['content']['items'] ?? []))
        ->mapWithKeys(fn (array $row): array => [$row['item']->key => array_map(fn ($child) => $child->key, $row['children'])])
        ->all();
}

it('shows Blocks after the content types with the block types as its submenu', function () {
    $admin = User::factory()->withRole('super-admin')->create();

    expect(blockMenuRows($admin))->toBe([
        'content.pages' => [],
        'blocks' => ['blocks.positions', 'content.text', 'content.contacts', 'content.slider', 'content.menu'],
        'media' => [],
    ]);

    $html = $this->actingAs($admin)->get(route('admin.content.index', 'contacts'))->assertOk()->getContent();

    expect($html)->toMatch('/data-menu-parent="blocks"\s+data-menu-current/')
        ->toContain('href="'.route('admin.blocks.positions', absolute: false).'"');
});

it('shows each block type to those who may list it, and Blocks only to those who may list one', function () {
    $user = User::factory()->withPermissions(['admin.access', 'contacts.view'])->create();

    expect(blockMenuRows($user))->toBe(['blocks' => ['blocks.positions', 'content.contacts']]);

    $none = User::factory()->withPermissions(['admin.access', 'pages.view'])->create();

    expect(blockMenuRows($none))->toBe(['content.pages' => []]);
});

it('leaves a switched-off block type out, and Blocks out when every block type is off', function () {
    $admin = User::factory()->withRole('super-admin')->create();

    app(SiteSettings::class)->put(['content_disabled_types' => ['text', 'slider']]);

    expect(blockMenuRows($admin)['blocks'])->toBe(['blocks.positions', 'content.contacts', 'content.menu']);

    app(SiteSettings::class)->put(['content_disabled_types' => ['text', 'contacts', 'slider', 'menu']]);

    expect(blockMenuRows($admin))->not->toHaveKey('blocks');
});
