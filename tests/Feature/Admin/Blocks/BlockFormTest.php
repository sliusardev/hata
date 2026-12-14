<?php

use App\Models\User;
use Hata\Content\Types\Blocks\ContactsBlock;
use Hata\Content\Types\Blocks\MenuBlock;
use Hata\Content\Types\Blocks\SliderBlock;
use Hata\Content\Types\Blocks\TextBlock;
use Hata\Content\Types\PostsType;
use Hata\Enums\SystemRole;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Models\EntryGroup;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    app(ContentTypes::class)
        ->register(new PostsType)
        ->register(new TextBlock)
        ->register(new ContactsBlock)
        ->register(new SliderBlock)
        ->register(new MenuBlock);
    seedRolesAndPermissions();

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
        'theme' => 'blocks',
    ]);

    $this->admin = User::factory()->withRole(SystemRole::SuperAdmin->value)->create();
    $this->actingAs($this->admin);
});

/**
 * The create form of a type, in English or as a Ukrainian translation of a record (a copy).
 */
function placementCreateForm(string $type, ?Entry $from = null): Testable
{
    $query = $from === null ? ['locale' => 'en'] : ['locale' => 'uk', 'from' => (string) $from->id, 'copy' => '1'];

    return Livewire::withQueryParams($query)->test('hata::admin.resources.create', ['resource' => $type]);
}

function placementDocument(string $html): DOMDocument
{
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8"?>'.$html);

    return $document;
}

/**
 * The form control (a select or an input) with that `data-test`.
 */
function placementControl(string $html, string $test): DOMElement
{
    return (new DOMXPath(placementDocument($html)))->query('//*[(self::select or self::input) and @data-test="'.$test.'"]')->item(0);
}

function placementEditForm(Entry $entry): Testable
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => $entry->type, 'record' => $entry->id]);
}

/**
 * A text block with its placement.
 *
 * @param  array<string, mixed>  $placement
 */
function placedBlock(array $placement = [], array $attributes = []): Entry
{
    $block = Entry::factory()->published()->create(['type' => 'text', 'title' => 'Notice', 'slug' => 'notice', 'path' => 'notice', ...$attributes]);

    BlockPlacement::query()->create([
        'entry_group_id' => $block->entry_group_id,
        'position' => 'footer',
        'order' => 3,
        'visibility' => 'all',
        'targets' => null,
        'fallback' => false,
        ...$placement,
    ]);

    return $block;
}

it('shows the Placement card on a block type\'s form only', function () {
    placementCreateForm('text')
        ->assertSeeHtml('data-test="placement-card"')
        ->assertSee(__('hata::blocks.placement.card'))
        ->assertSee(__('hata::blocks.placement.shared_hint'));

    placementCreateForm('pages')->assertDontSeeHtml('data-test="placement-card"');
    placementEditForm(Entry::factory()->create(['type' => 'posts']))->assertDontSeeHtml('data-test="placement-card"');
});

it('names a block\'s type in a badge by its title, and leads back to Blocks', function () {
    placementCreateForm('text')
        ->assertSeeHtml('data-test="block-type-badge"')
        ->assertSeeInOrder([__('hata::navigation.blocks'), __('hata::content.types.text.label')]);

    placementCreateForm('pages')->assertDontSeeHtml('data-test="block-type-badge"');
});

it('offers the theme\'s positions by their labels, after "Not placed"', function () {
    $html = placementCreateForm('text')->html();

    preg_match('/<select[^>]*data-test="placement-position".*?<\/select>/s', $html, $select);
    preg_match_all('/<option[^>]*value="([^"]*)"[^>]*>\s*(.*?)\s*<\/option>/s', $select[0], $options);

    expect($options[1])->toBe(['', 'header', 'sidebar', 'footer'])
        ->and($options[2])->toBe([__('hata::blocks.placement.not_placed'), 'Header', 'Sidebar', 'Footer']);
});

it('binds every input of the Placement card to the card\'s own state, after the list of positions', function () {
    $html = placementCreateForm('text')->html();

    foreach (['position', 'order', 'visibility'] as $input) {
        expect($html)->toContain('wire:model="extensions.placement.'.$input.'"');
    }

    expect($html)->toContain('$wire.extensions.placement.visibility')
        ->not->toMatch('/extensions\.(?!placement\.)\w+\.(order|visibility|targets|types)/');
});

it('saves the placement of a new block with the record', function () {
    $page = Entry::factory()->published()->create(['title' => 'About', 'slug' => 'about', 'path' => 'about']);

    placementCreateForm('text')
        ->set('data.title', 'Notice')
        ->set('extensions.placement.position', 'header')
        ->set('extensions.placement.order', '7')
        ->set('extensions.placement.visibility', 'only')
        ->set('extensions.placement.targets', [['group' => $page->entry_group_id, 'children' => true], 'home', 'home'])
        ->set('extensions.placement.fallback', true)
        ->call('save')
        ->assertHasNoErrors();

    $block = Entry::query()->where('type', 'text')->sole();
    $placement = $block->group->placement;

    expect($placement->only('position', 'order', 'visibility', 'targets', 'fallback'))->toBe([
        'position' => 'header',
        'order' => 7,
        'visibility' => 'only',
        'targets' => [['group' => $page->entry_group_id, 'children' => true], 'home'],
        'fallback' => true,
    ]);
});

it('stores a new block with no placement when the card is left alone', function () {
    placementCreateForm('text')
        ->set('data.title', 'Notice')
        ->call('save')
        ->assertHasNoErrors();

    expect(Entry::query()->where('type', 'text')->sole()->group->placement)->toBeNull();
});

it('rolls the record back and shows the error under the card when the placement is invalid', function () {
    placementCreateForm('text')
        ->set('data.title', 'Notice')
        ->set('extensions.placement.visibility', 'only')
        ->call('save')
        ->assertHasErrors('extensions.placement.targets');

    placementCreateForm('text')
        ->set('data.title', 'Notice')
        ->set('extensions.placement.order', '-4')
        ->call('save')
        ->assertHasErrors('extensions.placement.order');

    expect(Entry::query()->where('type', 'text')->exists())->toBeFalse()
        ->and(BlockPlacement::query()->count())->toBe(0);
});

it('rolls an edited record back with its placement when the placement is refused', function () {
    $block = placedBlock(['visibility' => 'only', 'targets' => ['home']]);

    placementEditForm($block)
        ->set('data.title', 'Changed')
        ->set('extensions.placement.order', '-4')
        ->call('save')
        ->assertHasErrors('extensions.placement.order');

    expect($block->fresh()->title)->toBe('Notice')
        ->and($block->group->placement()->sole())
        ->order->toBe(3)
        ->targets->toBe(['home']);
});

it('leaves the stored placement alone when the card was not touched', function () {
    $block = placedBlock();
    $form = placementEditForm($block);

    // reordered on the Positions page while the form is open
    $block->group->placement()->sole()->update(['order' => 30]);

    $form->set('data.title', 'Changed')->call('save')->assertHasNoErrors();

    expect($block->fresh()->title)->toBe('Changed')
        ->and($block->group->placement()->sole()->order)->toBe(30);

    $form->set('extensions.placement.order', '7')->call('save')->assertHasNoErrors();

    expect($block->group->placement()->sole()->order)->toBe(7);
});

it('keeps the pages and types of a content type that is switched off', function () {
    $post = Entry::factory()->published()->create(['type' => 'posts', 'title' => 'News', 'slug' => 'news', 'path' => 'news']);
    $block = placedBlock(['visibility' => 'only', 'targets' => ['home', ['group' => $post->entry_group_id, 'children' => false]]]);

    app(SiteSettings::class)->put(['content_disabled_types' => ['posts']]);

    placementEditForm($block)->set('extensions.placement.order', '9')->call('save')->assertHasNoErrors();

    expect($block->group->placement()->sole()->targets)->toBe(['home', ['group' => $post->entry_group_id, 'children' => false]]);
});

it('saves content types as targets', function () {
    $block = placedBlock();

    placementEditForm($block)
        ->assertSeeHtml('data-test="placement-type-posts"')
        ->assertDontSeeHtml('data-test="placement-type-text"')
        ->set('extensions.placement.visibility', 'types')
        ->set('extensions.placement.types', ['posts', 'pages'])
        ->call('save')
        ->assertHasNoErrors();

    expect($block->group->placement()->sole()->targets)->toBe(['posts', 'pages']);
});

it('offers "with pages under it" only for records of a tree type, and lists titles in the form\'s language', function () {
    $page = Entry::factory()->published()->create(['title' => 'About', 'slug' => 'about', 'path' => 'about']);
    Entry::factory()->published()->create(['title' => 'Про нас', 'slug' => 'pro-nas', 'path' => 'pro-nas', 'locale' => 'uk', 'entry_group_id' => $page->entry_group_id]);
    $post = Entry::factory()->published()->create(['type' => 'posts', 'title' => 'News', 'slug' => 'news', 'path' => 'news']);

    $block = placedBlock(['visibility' => 'except', 'targets' => [['group' => $page->entry_group_id, 'children' => false], ['group' => $post->entry_group_id, 'children' => false], 'home']]);

    placementEditForm($block)
        ->assertSeeInOrder(['About', 'News', __('hata::blocks.placement.home')])
        ->assertDontSee('Про нас')
        ->assertSeeHtml('data-test="placement-children-0"')
        ->assertDontSeeHtml('data-test="placement-children-1"')
        ->assertDontSeeHtml('data-test="placement-add-home"');
});

it('loads the titles of every target in one query', function () {
    $pages = Entry::factory()->published()->count(5)->sequence(fn ($sequence) => ['slug' => "p{$sequence->index}", 'path' => "p{$sequence->index}"])->create();
    $block = placedBlock(['visibility' => 'only', 'targets' => $pages->map(fn (Entry $page) => ['group' => $page->entry_group_id, 'children' => false])->all()]);
    $component = placementEditForm($block);

    DB::enableQueryLog();
    $component->call('$refresh');
    $titleQueries = collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'entry_group_id') && str_contains($query['query'], ' in (') && ! str_contains($query['query'], 'in (?)'));
    DB::disableQueryLog();

    expect($titleQueries)->toHaveCount(1);
});

it('shows a target whose record is gone as missing and drops it on save', function () {
    $page = Entry::factory()->published()->create(['title' => 'About', 'slug' => 'about', 'path' => 'about']);
    $gone = EntryGroup::query()->create(['type' => 'pages']);
    $block = placedBlock(['visibility' => 'only', 'targets' => [['group' => $gone->id, 'children' => false], ['group' => $page->entry_group_id, 'children' => false]]]);
    $gone->delete();

    placementEditForm($block)
        ->assertSeeHtml('data-test="placement-target-missing-0"')
        ->set('extensions.placement.order', '2')
        ->call('save')
        ->assertHasNoErrors();

    expect($block->group->placement()->sole()->targets)->toBe([['group' => $page->entry_group_id, 'children' => false]]);
});

it('withholds the title of a target whose type the editor may not list, and keeps the target on save', function () {
    $draft = Entry::factory()->create(['title' => 'Secret plan', 'slug' => 'secret', 'path' => 'secret', 'status' => 'draft']);
    $block = placedBlock(['visibility' => 'only', 'targets' => [['group' => $draft->entry_group_id, 'children' => true], 'home']]);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.view', 'text.edit'])->create());

    placementEditForm($block)
        ->assertDontSee('Secret plan')
        ->assertSee(__('hata::content.form.link.withheld'))
        ->assertDontSeeHtml('data-test="placement-target-missing-0"')
        ->set('extensions.placement.order', 7)
        ->call('save')
        ->assertHasNoErrors();

    expect($block->group->placement()->sole())
        ->order->toBe(7)
        ->targets->toBe([['group' => $draft->entry_group_id, 'children' => true], 'home']);
});

it('keeps a stored position the theme lacks, labelled and chosen', function () {
    $block = placedBlock(['position' => 'hero']);

    $component = placementEditForm($block)
        ->assertSet('extensions.placement.position', 'hero')
        ->assertSee(__('hata::blocks.placement.position_missing', ['key' => 'hero']));

    $option = (new DOMXPath(placementDocument($component->html())))->query('//select[@data-test="placement-position"]/option[@value="hero"]');

    expect($option)->toHaveCount(1)
        ->and(trim($option->item(0)->textContent))->toBe(__('hata::blocks.placement.position_missing', ['key' => 'hero']));

    $component->set('extensions.placement.order', '9')->call('save')->assertHasNoErrors();

    expect($block->group->placement()->sole()->only('position', 'order'))->toBe(['position' => 'hero', 'order' => 9]);
});

it('explains that the built-in look has no positions, and keeps the stored one', function (?string $theme) {
    app(SiteSettings::class)->put(['theme' => $theme]);
    $block = placedBlock(['position' => 'footer']);

    placementEditForm($block)
        ->assertSeeHtml('data-test="placement-no-positions"')
        ->assertDontSeeHtml('data-test="placement-position"')
        ->assertSee('footer')
        ->set('extensions.placement.order', '1')
        ->call('save')
        ->assertHasNoErrors();

    expect($block->group->placement()->sole()->position)->toBe('footer');
})->with(['no theme' => null, 'a theme without positions' => 'partial']);

it('edits the same placement from a translation\'s form', function () {
    $block = placedBlock(['position' => 'footer', 'order' => 3]);

    placementCreateForm('text', $block)
        ->assertSet('extensions.placement.position', 'footer')
        ->assertSet('extensions.placement.order', 3)
        ->set('extensions.placement.position', 'header')
        ->call('save')
        ->assertHasNoErrors();

    $translation = Entry::query()->where('type', 'text')->where('locale', 'uk')->sole();

    expect($translation->entry_group_id)->toBe($block->entry_group_id)
        ->and(BlockPlacement::query()->count())->toBe(1)
        ->and(BlockPlacement::query()->sole()->position)->toBe('header');

    placementEditForm($translation)
        ->set('extensions.placement.order', '5')
        ->call('save')
        ->assertHasNoErrors();

    expect(BlockPlacement::query()->sole()->only('position', 'order'))->toBe(['position' => 'header', 'order' => 5]);
});

it('shows the card disabled to a user who may only view the block, and changes nothing', function () {
    $block = placedBlock(['visibility' => 'only', 'targets' => ['home']]);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.view'])->create());

    $component = placementEditForm($block)->assertSeeHtml('data-test="placement-card"');

    expect(placementControl($component->html(), 'placement-position')->hasAttribute('disabled'))->toBeTrue()
        ->and(placementControl($component->html(), 'placement-order')->hasAttribute('disabled'))->toBeTrue()
        ->and($component->html())->not->toContain('data-test="placement-add-page"')
        ->and($component->html())->not->toContain('data-test="placement-remove-0"');

    $component->set('extensions.placement.order', '9')->call('save')->assertForbidden();

    expect($block->group->placement()->sole()->order)->toBe(3);
});

it('leaves a creator without edit an unplaced block', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.view', 'text.create'])->create());

    placementCreateForm('text')
        ->assertSeeHtml('data-test="placement-card"')
        ->set('data.title', 'Notice')
        ->set('extensions.placement.position', 'header')
        ->call('save')
        ->assertHasNoErrors();

    expect(Entry::query()->where('type', 'text')->sole()->group->placement)->toBeNull();
});

it('offers no View link, no address and no Template select on a block\'s form', function () {
    $block = placedBlock([], ['template' => 'wide']);

    placementEditForm($block)
        ->assertDontSeeHtml('data-test="view-entry"')
        ->assertDontSeeHtml('data-test="field-template"')
        ->assertDontSeeHtml('data-test="resource-slug"');
});

it('draws the Placement card between Publication and the language card', function () {
    app(SiteSettings::class)->put(['content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]], 'content_default_locale' => 'en']);

    placementEditForm(placedBlock())->assertSeeHtmlInOrder([
        'data-test="publication-card"',
        'data-test="placement-card"',
        'data-test="translations-card"',
    ]);
});
