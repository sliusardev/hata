<?php

use App\Models\User;
use Hata\Enums\SystemRole;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Content\Types\Blocks\TextBlock;
use Hata\Support\Settings\SiteSettings;
use Hata\Testing\AssertsListQueries;
use Livewire\Livewire;

uses(AssertsListQueries::class);

beforeEach(function () {
    app(ContentTypes::class)->register(new TextBlock);
    seedRolesAndPermissions();

    app(SiteSettings::class)->put(['theme' => 'blocks']);

    $this->actingAs(User::factory()->withRole(SystemRole::SuperAdmin->value)->create());
});

function listedBlock(string $title, ?string $position): Entry
{
    $slug = Str::slug($title);
    $block = Entry::factory()->published()->create(['type' => 'text', 'title' => $title, 'slug' => $slug, 'path' => $slug]);

    BlockPlacement::query()->create(['entry_group_id' => $block->entry_group_id, 'position' => $position]);

    return $block;
}

it('shows each block\'s position by the theme\'s label', function () {
    $footer = listedBlock('Footer note', 'footer');
    $hero = listedBlock('Hero', 'hero');
    $loose = listedBlock('Loose', null);
    $new = Entry::factory()->published()->create(['type' => 'text', 'title' => 'Fresh', 'slug' => 'fresh', 'path' => 'fresh']);

    Livewire::test('hata::admin.content.index', ['type' => 'text'])
        ->assertSee(__('hata::blocks.placement.position'))
        ->assertSeeHtml('data-test="block-position-'.$footer->id.'">Footer<')
        ->assertSeeHtml('data-test="block-position-'.$hero->id.'">'.e(__('hata::blocks.placement.position_missing', ['key' => 'hero'])).'<')
        ->assertSeeHtml('data-test="block-position-'.$loose->id.'">'.e(__('hata::blocks.placement.not_placed')).'<')
        ->assertSeeHtml('data-test="block-position-'.$new->id.'">'.e(__('hata::blocks.placement.not_placed')).'<');
});

it('has no Position column on a routable type\'s list', function () {
    Entry::factory()->published()->create();

    Livewire::test('hata::admin.content.index', ['type' => 'pages'])
        ->assertDontSeeHtml('data-test="block-position-');
});

it('offers no View action and no address on a block\'s row', function () {
    $block = listedBlock('Footer note', 'footer');

    Livewire::test('hata::admin.content.index', ['type' => 'text'])
        ->assertSeeHtml('data-test="edit-entry-link-'.$block->id.'"')
        ->assertDontSeeHtml('data-test="view-entry-'.$block->id.'"')
        ->assertDontSee($block->url(false));
});

it('costs the same queries whatever the number of blocks', function () {
    $this->assertListQueriesStable(
        function (int $count) {
            foreach (range(1, $count) as $ignored) {
                listedBlock('Block '.Str::random(8), 'footer');
            }
        },
        fn () => Livewire::test('hata::admin.content.index', ['type' => 'text'])->html(),
    );
});
