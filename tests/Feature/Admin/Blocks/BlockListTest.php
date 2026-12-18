<?php

use App\Models\User;
use Hata\Content\Types\Blocks\TextBlock;
use Hata\Enums\SystemRole;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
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

    Livewire::test('hata::admin.resources.index', ['resource' => 'blocks'])
        ->assertSee(__('hata::blocks.placement.position'))
        ->assertSeeHtml('data-test="block-position-'.$footer->id.'">Footer<')
        ->assertSeeHtml('data-test="block-position-'.$hero->id.'">'.e(__('hata::blocks.placement.position_missing', ['key' => 'hero'])).'<')
        ->assertSeeHtml('data-test="block-position-'.$loose->id.'">'.e(__('hata::blocks.placement.not_placed')).'<')
        ->assertSeeHtml('data-test="block-position-'.$new->id.'">'.e(__('hata::blocks.placement.not_placed')).'<');
});

it('has no Position or Type column on a routable type\'s list', function () {
    Entry::factory()->published()->create();

    Livewire::test('hata::admin.resources.index', ['resource' => 'pages'])
        ->assertDontSeeHtml('data-test="block-position-')
        ->assertDontSeeHtml('data-test="block-type-');
});

it('offers no View action and no address on a block\'s row', function () {
    $block = listedBlock('Footer note', 'footer');

    Livewire::test('hata::admin.resources.index', ['resource' => 'blocks'])
        ->assertSeeHtml('href="'.route('admin.content.edit', ['resource' => 'text', 'record' => $block->id]).'"')
        ->assertDontSeeHtml('data-test="row-action-viewOnSite-'.$block->id.'"')
        ->assertDontSeeHtml('href="/'.$block->path.'"');

    // a block has no public address at all
    expect(fn () => $block->url(false))->toThrow(LogicException::class);
});

it('costs the same queries whatever the number of blocks', function () {
    $this->assertListQueriesStable(
        function (int $count) {
            foreach (range(1, $count) as $ignored) {
                listedBlock('Block '.Str::random(8), 'footer');
            }
        },
        fn () => Livewire::test('hata::admin.resources.index', ['resource' => 'blocks'])->html(),
    );
});
