<?php

use App\Models\User;
use Hata\Content\BlocksResource;
use Hata\Content\Types\Blocks\ContactsBlock;
use Hata\Content\Types\Blocks\MenuBlock;
use Hata\Content\Types\Blocks\SliderBlock;
use Hata\Content\Types\Blocks\TextBlock;
use Hata\Enums\EntryStatus;
use Hata\Enums\SystemRole;
use Hata\Hata;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Resources\Resources;
use Hata\Support\Admin\Lists\BulkAction;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\RowAction;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Hata\Testing\AssertsListQueries;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Lists\ArchiveBulkHandler;

uses(AssertsListQueries::class);

beforeEach(function () {
    app(ContentTypes::class)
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
 * A published English block of a type, placed in a position (null: a placement "not placed"; false: no placement).
 *
 * @param  array<string, mixed>  $attributes
 */
function blockOf(string $type, string $title, string|false|null $position = false, array $attributes = []): Entry
{
    $slug = Str::slug($title);
    $block = Entry::factory()->published()->create(['type' => $type, 'title' => $title, 'slug' => $slug, 'path' => $slug, ...$attributes]);

    if ($position !== false) {
        BlockPlacement::query()->create(['entry_group_id' => $block->entry_group_id, 'position' => $position]);
    }

    return $block;
}

/**
 * The ids of the rows the list draws, in order.
 *
 * @return list<int>
 */
function blockRows(string $html): array
{
    preg_match_all('/data-test="entry-row-(\d+)"/', $html, $matches);

    return array_map(intval(...), $matches[1]);
}

/**
 * All blocks (`BlocksResource`), its address's query given (`filter[type]`, `filter[position]`, `filter[locale]`, `tab`, `q`).
 *
 * @param  array<string, mixed>  $query
 */
function blockList(array $query = []): Testable
{
    return Livewire::withQueryParams($query)->test('hata::admin.resources.index', ['resource' => BlocksResource::KEY]);
}

/**
 * The address of All blocks.
 *
 * @param  array<string, mixed>  $query
 */
function allBlocksUrl(array $query = []): string
{
    return route('admin.blocks.all.index', $query);
}

function blockListToast(string $variant, ?string $text = null): Closure
{
    return fn (string $event, array $params): bool => ($params['dataset']['variant'] ?? null) === $variant
        && ($text === null || $params['slots']['text'] === $text);
}

it('lists the blocks of every type with their Type and Position columns, in the Blocks cluster', function () {
    $note = blockOf('text', 'Footer note', 'footer');
    $phones = blockOf('contacts', 'Phones', null);
    $nav = blockOf('menu', 'Main menu', 'header');
    $page = Entry::factory()->published()->create(['title' => 'About us', 'slug' => 'about', 'path' => 'about']);

    $html = $this->get(allBlocksUrl())->assertOk()->getContent();

    expect(blockRows($html))->toEqualCanonicalizing([$note->id, $phones->id, $nav->id])
        ->and($html)->toContain(__('hata::blocks.list.columns.type'))
        ->toContain('data-test="block-type-'.$phones->id.'">'.e(app(ContentTypes::class)->get('contacts')->modelLabel()).'<')
        ->toContain('data-test="block-position-'.$note->id.'">Footer<')
        ->toContain('data-test="block-position-'.$phones->id.'">'.e(__('hata::blocks.placement.not_placed')).'<')
        ->toContain('href="'.route('admin.content.edit', ['resource' => 'menu', 'record' => $nav->id]).'"')
        ->toContain('data-test="cluster-tab-resources.blocks"')
        ->toContain('data-test="cluster-tab-block-positions"')
        ->not->toContain('About us')
        ->not->toContain('href="/'.$note->path.'"')
        ->not->toContain('data-test="row-action-view-'.$note->id.'"');

    expect($page->exists)->toBeTrue()
        ->and(route('admin.blocks.all.index', absolute: false))->toBe('/admin/blocks/all')
        ->and(route('admin.clusters.blocks', absolute: false))->toBe('/admin/blocks');
});

it('lists only the active block types the user may view, and is forbidden without one', function () {
    $text = blockOf('text', 'Note');
    $contacts = blockOf('contacts', 'Phones');
    $slider = blockOf('slider', 'Hero');

    $viewer = User::factory()->withPermissions(['admin.access', 'text.view', 'slider.view'])->create();
    app(SiteSettings::class)->put(['content_disabled_types' => ['slider']]);

    $html = $this->actingAs($viewer)->get(allBlocksUrl())->assertOk()->getContent();

    expect(blockRows($html))->toBe([$text->id])
        ->and($contacts->exists && $slider->exists)->toBeTrue();

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'pages.view', 'slider.view'])->create())
        ->get(allBlocksUrl())
        ->assertForbidden();
});

it('narrows the list by type, keeps it in the address and ignores a type it cannot list', function () {
    $text = blockOf('text', 'Note');
    $contacts = blockOf('contacts', 'Phones');

    $page = blockList(['filter' => ['type' => 'contacts']]);

    expect(blockRows($page->html()))->toBe([$contacts->id]);

    $page->set('filters.type', 'text');
    expect(blockRows($page->html()))->toBe([$text->id]);

    // pages are not blocks and `nope` is not a type: the list is not narrowed
    expect(blockRows(blockList(['filter' => ['type' => 'pages']])->html()))->toEqualCanonicalizing([$text->id, $contacts->id])
        ->and(blockRows(blockList(['filter' => ['type' => 'nope']])->html()))->toEqualCanonicalizing([$text->id, $contacts->id]);

    // a viewer of text alone cannot narrow to contacts, and has no type filter to choose from
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.view'])->create());

    expect(blockRows(blockList(['filter' => ['type' => 'contacts']])->html()))->toBe([$text->id])
        ->and($this->get(allBlocksUrl())->assertOk()->getContent())->not->toContain('data-test="list-filter-type"')
        ->and($this->actingAs($this->admin)->get(allBlocksUrl(['filter' => ['type' => 'text']]))->assertOk()->getContent())->toContain('data-test="list-filter-type"');
});

it('shows the Type column only while the list holds several types', function () {
    $text = blockOf('text', 'Note');

    expect(blockList()->html())->toContain('data-test="block-type-'.$text->id.'"')
        ->and(blockList(['filter' => ['type' => 'text']])->html())->not->toContain('data-test="block-type-'.$text->id.'"');
});

it('narrows the list by position: one of the theme, not placed, and not in this theme', function () {
    $footer = blockOf('text', 'Footer note', 'footer');
    $header = blockOf('menu', 'Main menu', 'header');
    $loose = blockOf('text', 'Loose', null);
    $bare = blockOf('contacts', 'Bare');
    $hero = blockOf('slider', 'Hero', 'hero');

    expect(blockRows(blockList(['filter' => ['position' => 'footer']])->html()))->toBe([$footer->id])
        ->and(blockRows(blockList(['filter' => ['position' => '_none']])->html()))->toEqualCanonicalizing([$loose->id, $bare->id])
        ->and(blockRows(blockList(['filter' => ['position' => '_other']])->html()))->toBe([$hero->id])
        ->and(blockRows(blockList(['filter' => ['position' => 'nowhere']])->html()))->toHaveCount(5);

    $html = blockList()->html();

    expect($html)->toContain('data-test="list-filter-position"')
        ->toContain(__('hata::blocks.list.position_none'))
        ->toContain(__('hata::blocks.list.position_other'))
        ->and(blockRows($html))->toHaveCount(5)
        ->and($header->exists)->toBeTrue();
});

it('narrows the list by language and by search, and counts the tabs by type but not by position', function () {
    $note = blockOf('text', 'Opening note', 'footer');
    $uk = Entry::factory()->translationOf($note, 'uk')->draft()->create(['title' => 'Примітка', 'slug' => 'prymitka', 'path' => 'prymitka']);
    $phones = blockOf('contacts', 'Phones');
    $draft = blockOf('menu', 'Draft menu', attributes: ['status' => EntryStatus::Draft, 'published_at' => null]);
    $binned = blockOf('slider', 'Old slider');
    $binned->delete();

    $page = blockList(['filter' => ['locale' => '']]);

    expect($page->get('counts'))->toBe(['all' => 4, 'published' => 2, 'drafts' => 2, 'scheduled' => 0, 'trash' => 1]);

    $page->set('filters.locale', 'uk');
    expect(blockRows($page->html()))->toBe([$uk->id]);

    $page->set('filters.locale', '')->set('search', 'phon');
    expect(blockRows($page->html()))->toBe([$phones->id]);

    $page->set('search', '')->set('activeTab', 'drafts');
    expect(blockRows($page->html()))->toEqualCanonicalizing([$uk->id, $draft->id]);

    $page->set('activeTab', 'trash');
    expect(blockRows($page->html()))->toBe([$binned->id]);

    $page->set('activeTab', 'all')->set('filters.type', 'contacts');
    expect($page->get('counts')['all'])->toBe(1);

    // the position narrows the rows, not the counts
    $page->set('filters.type', '')->set('filters.position', 'footer');
    expect(blockRows($page->html()))->toEqualCanonicalizing([$note->id, $uk->id])
        ->and($page->get('counts')['all'])->toBe(4);
});

it('opens on every language and remembers the language as the other lists do', function () {
    $note = blockOf('text', 'Opening note');
    $uk = Entry::factory()->translationOf($note, 'uk')->create(['title' => 'Примітка', 'slug' => 'prymitka', 'path' => 'prymitka']);

    expect(blockRows(blockList()->html()))->toEqualCanonicalizing([$note->id, $uk->id]);

    blockList()->set('filters.locale', 'uk');

    expect(session('content.@blocks.locale'))->toBe('uk')
        ->and(blockRows(blockList()->html()))->toBe([$uk->id]);
});

it('clears the search and the position, keeping the type', function () {
    blockOf('text', 'Note', 'footer');

    blockList(['filter' => ['type' => 'text', 'position' => 'header'], 'q' => 'zzz'])
        ->assertSeeHtml('wire:click="clearFilters"')
        ->call('clearFilters')
        ->assertSet('search', '')
        ->assertSet('filters', ['type' => 'text']);

    // narrowed to a type alone, the list is not "filtered": an empty type is "no blocks yet", with its create control
    $empty = blockList(['filter' => ['type' => 'contacts']])->html();

    expect($empty)->not->toContain('wire:click="clearFilters"')
        ->toContain('data-test="create-record"');
});

it('refuses a row action on a block whose type the user may not change, and finds no record that is not a listed block', function () {
    $text = blockOf('text', 'Note');
    $contacts = blockOf('contacts', 'Phones');
    $page = Entry::factory()->published()->create();

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.view', 'text.edit', 'text.delete', 'contacts.view'])->create());

    $html = blockList()->html();

    expect($html)->toContain('data-test="row-action-unpublish-'.$text->id.'"')
        ->toContain('data-test="row-action-delete-'.$text->id.'"')
        ->not->toContain('data-test="row-action-unpublish-'.$contacts->id.'"')
        ->not->toContain('data-test="row-action-delete-'.$contacts->id.'"');

    blockList()->call('runRowAction', 'unpublish', $contacts->id)->assertForbidden();
    blockList()->call('confirmRowAction', 'delete', $contacts->id)->assertForbidden();
    blockList()->call('confirmRowAction', 'delete', $page->id)->assertDispatched('toast-show', blockListToast('danger', __('hata::common.actions.record_gone')));

    blockList()->call('runRowAction', 'unpublish', $text->id);

    expect($text->fresh()->status)->toBe(EntryStatus::Draft)
        ->and($contacts->fresh()->status)->toBe(EntryStatus::Published)
        ->and($page->fresh()->status)->toBe(EntryStatus::Published);
});

it('refuses restoring or deleting for good a trashed block of a type the user may not change', function () {
    $text = blockOf('text', 'Note');
    $contacts = blockOf('contacts', 'Phones');
    $text->delete();
    $contacts->delete();

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.view', 'text.edit', 'text.delete', 'contacts.view'])->create());

    blockList(['tab' => 'trash'])->call('runRowAction', 'restore', $contacts->id)->assertForbidden();
    blockList(['tab' => 'trash'])->call('confirmRowAction', 'force-delete', $contacts->id)->assertForbidden();

    expect($contacts->fresh()->trashed())->toBeTrue();

    blockList(['tab' => 'trash'])->call('runRowAction', 'restore', $text->id);

    expect($text->fresh()->trashed())->toBeFalse();
});

it('acts on a mixed selection only where the type allows, and reports the rest', function () {
    $text = blockOf('text', 'Note');
    $contacts = blockOf('contacts', 'Phones');
    $page = Entry::factory()->published()->create();

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.view', 'text.edit', 'text.delete', 'contacts.view'])->create());

    blockList()
        ->set('selected', [(string) $text->id, (string) $contacts->id, (string) $page->id])
        ->call('runBulkAction', 'unpublish')
        ->assertDispatched('toast-show', blockListToast('success'))
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => str_contains($params['slots']['text'], trans_choice('hata::blocks.list.refused', 1)));

    expect($text->fresh()->status)->toBe(EntryStatus::Draft)
        ->and($contacts->fresh()->status)->toBe(EntryStatus::Published)
        ->and($page->fresh()->status)->toBe(EntryStatus::Published);

    blockList()
        ->set('selected', [(string) $text->id, (string) $contacts->id])
        ->call('runBulkAction', 'delete');

    expect($text->fresh()->trashed())->toBeTrue()
        ->and($contacts->fresh()->trashed())->toBeFalse();
});

it('empties the trash of the types the user may delete, within the type and the language', function () {
    $text = blockOf('text', 'Note');
    $otherText = blockOf('text', 'Other note');
    $contacts = blockOf('contacts', 'Phones');
    $uk = Entry::factory()->translationOf($otherText, 'uk')->create(['title' => 'Інша', 'slug' => 'insha', 'path' => 'insha']);
    $text->delete();
    $uk->delete();
    $contacts->delete();

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.view', 'text.delete', 'contacts.view'])->create());

    blockList(['tab' => 'trash', 'filter' => ['locale' => 'en']])
        ->assertSeeHtml('data-test="empty-trash"')
        ->call('confirmEmptyTrash')
        ->assertSeeHtml(trans_choice('hata::resources.trash.empty_confirm', 1))
        ->call('emptyTrash');

    expect(Entry::withTrashed()->find($text->id))->toBeNull()
        ->and(Entry::withTrashed()->find($uk->id))->not->toBeNull()
        ->and(Entry::withTrashed()->find($contacts->id))->not->toBeNull();
});

it('offers no "Empty the trash" when the listed types hold nothing the user may delete', function () {
    blockOf('text', 'Note')->delete();
    blockOf('contacts', 'Phones')->delete();

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.view', 'text.delete', 'contacts.view'])->create());

    // narrowed to contacts, which the user may not delete: no button, no dialog, nothing emptied
    $list = blockList(['tab' => 'trash', 'filter' => ['type' => 'contacts']])
        ->assertDontSeeHtml('data-test="empty-trash"');
    $list->call('confirmEmptyTrash')->assertForbidden();
    blockList(['tab' => 'trash', 'filter' => ['type' => 'contacts']])->call('emptyTrash')->assertForbidden();

    expect(Entry::onlyTrashed()->count())->toBe(2)
        ->and(app(Resources::class)->get(BlocksResource::KEY)->emptyTrashScope(new ListContext('content.@blocks', null, types: [app(ContentTypes::class)->get('contacts')])))->toBeNull();

    // every type listed: the text blocks may go
    blockList(['tab' => 'trash'])->assertSeeHtml('data-test="empty-trash"');
});

it('says in the empty-trash dialog what it covers: the trash of the types and the language, not the position', function () {
    $footer = blockOf('text', 'Footer note', 'footer');
    $loose = blockOf('text', 'Loose note');
    $phones = blockOf('contacts', 'Phones');
    $footer->delete();
    $loose->delete();
    $phones->delete();

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.view', 'text.delete', 'contacts.view'])->create());

    $page = blockList(['tab' => 'trash', 'filter' => ['position' => 'footer', 'locale' => 'en']])
        ->call('confirmEmptyTrash')
        // both trashed text blocks, whatever the position; contacts may not be deleted
        ->assertSeeHtml(trans_choice('hata::resources.trash.empty_confirm', 2))
        ->assertSeeHtml('data-test="empty-trash-scope"')
        ->assertSee(__('hata::blocks.list.empty_scope', ['types' => app(ContentTypes::class)->get('text')->pluralModelLabel(), 'language' => 'English']));

    $page->call('emptyTrash');

    expect(Entry::withTrashed()->whereKey([$footer->id, $loose->id])->count())->toBe(0)
        ->and(Entry::withTrashed()->find($phones->id))->not->toBeNull();

    // the content list's dialog has no such line
    Entry::factory()->published()->create()->delete();
    $this->actingAs($this->admin);

    Livewire::withQueryParams(['tab' => 'trash'])->test('hata::admin.resources.index', ['resource' => 'pages'])
        ->call('confirmEmptyTrash')
        ->assertDontSeeHtml('data-test="empty-trash-scope"');
});

it('offers to create the types the user may create', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.view', 'contacts.view'])->create());

    expect($this->get(allBlocksUrl())->getContent())->not->toContain('data-test="create-record');

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.view', 'text.create', 'contacts.view'])->create());

    $html = $this->get(allBlocksUrl())->getContent();

    expect($html)->toContain('data-test="create-record"')
        ->toContain('href="'.route('admin.content.create', 'text').'"')
        ->not->toContain('data-test="create-record-menu"');

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.create', 'menu.create', 'slider.view'])->create());

    $html = $this->get(allBlocksUrl())->getContent();

    expect($html)->toContain('data-test="create-record-menu"')
        ->toContain(e(__('hata::blocks.list.create')))
        ->toContain('href="'.route('admin.content.create', 'text').'"')
        ->toContain('href="'.route('admin.content.create', 'menu').'"')
        ->not->toContain('href="'.route('admin.content.create', 'slider').'"');

    // narrowed to a type it may create, that type's button comes first
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.view', 'text.create', 'menu.view', 'menu.create'])->create());

    $html = $this->get(allBlocksUrl(['filter' => ['type' => 'menu']]))->getContent();

    expect($html)->toMatch('/data-test="create-record".*?href="'.preg_quote(route('admin.content.create', 'menu'), '/').'"/s')
        ->toContain('data-test="create-record-text"');
});

it('offers the other creatable types in a menu when the list is narrowed to a type the user may not create', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.view', 'menu.view', 'menu.create', 'slider.view', 'slider.create'])->create());

    $html = $this->get(allBlocksUrl(['filter' => ['type' => 'text']]))->getContent();

    expect($html)->toContain('data-test="create-record-menu"')
        ->toContain('href="'.route('admin.content.create', 'menu').'"')
        ->toContain('href="'.route('admin.content.create', 'slider').'"')
        ->not->toContain('href="'.route('admin.content.create', 'text').'"');
});

it('offers the create control in the empty state too, a menu for several types', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.view', 'text.create', 'menu.view', 'menu.create'])->create());

    $html = $this->get(allBlocksUrl())->getContent();

    expect(Str::after($html, 'data-test="list-empty"'))->toContain('data-test="create-record-menu"')
        ->toContain('href="'.route('admin.content.create', 'text').'"')
        ->toContain('href="'.route('admin.content.create', 'menu').'"')
        ->and($html)->toContain(e(__('hata::blocks.list.empty_state.heading')))
        ->and($html)->toContain(e(__('hata::blocks.list.empty_state.description')))
        ->and($html)->not->toContain(e(__('hata::resources.list.empty.title')));
});

it('sends the list address of a block type to All blocks, and leads a block form back to it', function () {
    $this->get(route('admin.content.index', 'text'))->assertRedirect(allBlocksUrl(['filter' => ['type' => 'text']]));

    // an old bookmark keeps its view; what All blocks does not know is dropped
    $this->get(route('admin.content.index', ['resource' => 'text', 'tab' => 'trash', 'q' => 'note', 'filter' => ['locale' => 'uk', 'categories' => '5'], 'sort' => 'title', 'dir' => 'desc', 'other' => 'x']))
        ->assertRedirect(allBlocksUrl(['tab' => 'trash', 'q' => 'note', 'sort' => 'title', 'dir' => 'desc', 'filter' => ['type' => 'text', 'locale' => 'uk']]));
    $this->get(route('admin.content.index', 'pages'))->assertOk();

    $block = blockOf('text', 'Note');

    expect(app(ContentTypes::class)->get('text')->adminListUrl())->toBe(allBlocksUrl(['filter' => ['type' => 'text']]))
        ->and(Livewire::test('hata::admin.resources.edit', ['resource' => 'text', 'record' => $block->id])->html())
        ->toContain('href="'.e(allBlocksUrl(['filter' => ['type' => 'text']])).'"');

    Livewire::test('hata::admin.resources.edit', ['resource' => 'text', 'record' => $block->id])
        ->call('delete')
        ->assertRedirect(allBlocksUrl(['filter' => ['type' => 'text']]));
});

it('resolves registered list entries for content.@blocks only, with the listed types in the context', function () {
    $block = blockOf('text', 'Note');
    $seen = [];

    Hata::columns('content.@blocks')->add(new TableColumn(key: 'kinds', label: 'Kinds', value: function (Entry $entry, ListContext $context) use (&$seen): string {
        $seen = [$context->target, $context->type, array_map(fn ($type) => $type->key(), $context->types), $context->resource?->key()];

        return 'kinds-cell';
    }));
    Hata::columns('content.text')->add(new TableColumn(key: 'texty', label: 'Texty only', value: fn (): string => 'texty-cell'));
    Hata::rowActions('content.*')->add(RowAction::link('everywhere', 'Everywhere', 'eye', fn (): string => 'https://example.test/x'));
    Hata::bulkActions('content.text')->add(new BulkAction('texty-bulk', 'Texty bulk', 'star', ArchiveBulkHandler::class));

    $html = blockList(['filter' => ['type' => 'text']])->html();

    expect($html)->toContain('kinds-cell')
        ->toContain('Everywhere')
        ->not->toContain('Texty only')
        ->not->toContain('Texty bulk')
        ->and($seen)->toBe(['content.@blocks', null, ['text'], 'blocks'])
        ->and($block->exists)->toBeTrue();
});

it('costs the same queries for 2 blocks of 1 listed type as for 12 blocks of 4 listed types', function () {
    $count = function (array $types, int $blocks): int {
        Entry::query()->forceDelete();
        BlockPlacement::query()->delete();

        // a user who is not a super admin and may list exactly these types, so every permission check runs
        $this->actingAs(User::factory()->withPermissions(['admin.access', ...collect($types)->crossJoin(['view', 'create', 'edit', 'delete'])->map(fn (array $pair) => implode('.', $pair))->all()])->create());

        foreach (range(1, $blocks) as $index) {
            $block = blockOf($types[$index % count($types)], "Block {$index}", $index % 2 === 0 ? 'footer' : null);
            Entry::factory()->translationOf($block, 'uk')->create(['title' => "Блок {$index}", 'slug' => "blok-{$index}", 'path' => "blok-{$index}"]);
        }

        $html = $this->get(allBlocksUrl())->assertOk()->getContent();
        // every block and its translation is listed (one page of them)
        expect(count(blockRows($html)))->toBe(min($blocks * 2, app(Resources::class)->get(BlocksResource::KEY)->perPage()));
        // and the list holds as many types as the user may list (the type select is drawn only for several)
        expect(str_contains($html, 'data-test="list-filter-type"'))->toBe(count($types) > 1);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(allBlocksUrl())->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    $few = $count(['text'], 2);

    // the row count, the page of rows (its position a subquery), their translations and the tab counts
    expect($count(['text', 'contacts', 'slider', 'menu'], 12))->toBe($few)
        ->and($few)->toBe(4);

    $this->assertListQueriesStable(
        fn (int $blocks) => collect(range(1, $blocks))->each(fn () => blockOf('menu', 'Menu '.Str::random(8), 'header')),
        fn () => blockList()->html(),
    );
});

it('reads only the light columns for its rows: no body, fields, SEO texts or search index', function () {
    blockOf('text', 'Opening hours', 'footer', ['body' => '<p>Long text</p>']);
    blockOf('menu', 'Main menu', 'header');

    DB::flushQueryLog();
    DB::enableQueryLog();
    $html = $this->get(allBlocksUrl())->assertOk()->getContent();
    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    $rows = array_values(array_filter($queries, fn (string $sql): bool => preg_match('/^select .+ from [`"]?entries[`"]? where/i', $sql) === 1 && str_contains($sql, 'limit')));

    expect($rows)->not->toBe([])
        ->and(count(blockRows($html)))->toBe(2);

    foreach ($rows as $sql) {
        expect($sql)->not->toContain('"*"')->not->toContain('.*')
            ->and(preg_match('/[`"]?(body|fields|shared|search_index|seo_title|seo_description|excerpt)[`"]?[,\s]/', strstr($sql, ' from ', true) ?: $sql))->toBe(0);
    }
});

it('ignores a Type filter naming a type the user may not view when it empties the trash', function () {
    $text = blockOf('text', 'Note');
    $phones = blockOf('contacts', 'Phones');
    $text->delete();
    $phones->delete();

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.view', 'text.delete'])->create());

    // a forged type the user may not view lists every type the user may: the texts, never the contacts
    blockList(['tab' => 'trash', 'filter' => ['type' => 'contacts']])
        ->assertSeeHtml('data-test="empty-trash"')
        ->call('emptyTrash');

    expect(Entry::withTrashed()->find($text->id))->toBeNull()
        ->and(Entry::withTrashed()->find($phones->id))->not->toBeNull();
});
