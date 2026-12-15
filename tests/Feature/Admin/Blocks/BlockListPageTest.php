<?php

use App\Models\User;
use Hata\Content\Types\Blocks\ContactsBlock;
use Hata\Content\Types\Blocks\MenuBlock;
use Hata\Content\Types\Blocks\SliderBlock;
use Hata\Content\Types\Blocks\TextBlock;
use Hata\Enums\EntryStatus;
use Hata\Enums\SystemRole;
use Hata\Hata;
use Hata\Livewire\Admin\BlockListPage;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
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
 * @param  array<string, string>  $query
 */
function blockList(array $query = []): Testable
{
    return Livewire::withQueryParams($query)->test('hata::admin.blocks.index');
}

it('lists the blocks of every type with their Type and Position columns', function () {
    $note = blockOf('text', 'Footer note', 'footer');
    $phones = blockOf('contacts', 'Phones', null);
    $nav = blockOf('menu', 'Main menu', 'header');
    $page = Entry::factory()->published()->create(['title' => 'About us', 'slug' => 'about', 'path' => 'about']);

    $html = $this->get(route('admin.blocks'))->assertOk()->getContent();

    expect(blockRows($html))->toEqualCanonicalizing([$note->id, $phones->id, $nav->id])
        ->and($html)->toContain(__('hata::blocks.list.columns.type'))
        ->toContain('data-test="block-type-'.$phones->id.'">'.e(app(ContentTypes::class)->get('contacts')->modelLabel()).'<')
        ->toContain('data-test="block-position-'.$note->id.'">Footer<')
        ->toContain('data-test="block-position-'.$phones->id.'">'.e(__('hata::blocks.placement.not_placed')).'<')
        ->toContain('href="'.route('admin.content.edit', ['resource' => 'menu', 'record' => $nav->id]).'"')
        ->toContain('data-test="blocks-tab-all"')
        ->toContain('data-test="blocks-tab-positions"')
        ->not->toContain('About us')
        ->not->toContain('href="/'.$note->path.'"')
        ->not->toContain('data-test="view-entry-'.$note->id.'"');

    expect($page->exists)->toBeTrue();
});

it('lists only the active block types the user may view, and is forbidden without one', function () {
    $text = blockOf('text', 'Note');
    $contacts = blockOf('contacts', 'Phones');
    $slider = blockOf('slider', 'Hero');

    $viewer = User::factory()->withPermissions(['admin.access', 'text.view', 'slider.view'])->create();
    app(SiteSettings::class)->put(['content_disabled_types' => ['slider']]);

    $html = $this->actingAs($viewer)->get(route('admin.blocks'))->assertOk()->getContent();

    expect(blockRows($html))->toBe([$text->id])
        ->and($contacts->exists && $slider->exists)->toBeTrue();

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'pages.view', 'slider.view'])->create())
        ->get(route('admin.blocks'))
        ->assertForbidden();
});

it('narrows the list by type, keeps it in the address and ignores a type it cannot list', function () {
    $text = blockOf('text', 'Note');
    $contacts = blockOf('contacts', 'Phones');

    $page = blockList(['type' => 'contacts']);

    expect(blockRows($page->html()))->toBe([$contacts->id]);

    $page->set('type', 'text')->assertSet('type', 'text');
    expect(blockRows($page->html()))->toBe([$text->id]);

    // pages are not blocks, `nope` is not a type, and a viewer of text alone cannot list contacts
    expect(blockList(['type' => 'pages'])->get('type'))->toBe('')
        ->and(blockList(['type' => 'nope'])->get('type'))->toBe('');

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.view'])->create());

    $narrowed = blockList(['type' => 'contacts']);

    expect($narrowed->get('type'))->toBe('')
        ->and(blockRows($narrowed->html()))->toBe([$text->id]);

    // one type to list: no type filter to choose from
    expect($this->get(route('admin.blocks'))->assertOk()->getContent())->not->toContain('data-test="list-type"')
        ->and($this->actingAs($this->admin)->get(route('admin.blocks', ['type' => 'text']))->assertOk()->getContent())->toContain('data-test="list-type"');
});

it('narrows the list by position: one of the theme, not placed, and not in this theme', function () {
    $footer = blockOf('text', 'Footer note', 'footer');
    $header = blockOf('menu', 'Main menu', 'header');
    $loose = blockOf('text', 'Loose', null);
    $bare = blockOf('contacts', 'Bare');
    $hero = blockOf('slider', 'Hero', 'hero');

    expect(blockRows(blockList(['position' => 'footer'])->html()))->toBe([$footer->id])
        ->and(blockRows(blockList(['position' => '_none'])->html()))->toEqualCanonicalizing([$loose->id, $bare->id])
        ->and(blockRows(blockList(['position' => '_other'])->html()))->toBe([$hero->id])
        ->and(blockList(['position' => 'nowhere'])->get('position'))->toBe('');

    $html = blockList()->html();

    expect($html)->toContain('data-test="list-position"')
        ->toContain(__('hata::blocks.list.position_none'))
        ->toContain(__('hata::blocks.list.position_other'))
        ->and(blockRows($html))->toHaveCount(5)
        ->and($header->exists)->toBeTrue();
});

it('narrows the list by language and by search, and counts the tabs', function () {
    $note = blockOf('text', 'Opening note');
    $uk = Entry::factory()->translationOf($note, 'uk')->draft()->create(['title' => 'Примітка', 'slug' => 'prymitka', 'path' => 'prymitka']);
    $phones = blockOf('contacts', 'Phones');
    $draft = blockOf('menu', 'Draft menu', attributes: ['status' => EntryStatus::Draft, 'published_at' => null]);
    $binned = blockOf('slider', 'Old slider');
    $binned->delete();

    $page = blockList();

    expect($page->get('counts'))->toBe(['all' => 4, 'published' => 2, 'drafts' => 2, 'scheduled' => 0, 'trash' => 1]);

    $page->set('locale', 'uk');
    expect(blockRows($page->html()))->toBe([$uk->id]);

    $page->set('locale', '')->set('search', 'phon');
    expect(blockRows($page->html()))->toBe([$phones->id]);

    $page->set('search', '')->set('tab', 'drafts');
    expect(blockRows($page->html()))->toEqualCanonicalizing([$uk->id, $draft->id]);

    $page->set('tab', 'trash');
    expect(blockRows($page->html()))->toBe([$binned->id]);

    $page->set('tab', 'all')->set('type', 'contacts');
    expect($page->get('counts')['all'])->toBe(1);
});

it('clears the search and the position, keeping the type', function () {
    blockOf('text', 'Note', 'footer');

    blockList(['type' => 'text', 'position' => 'header', 'q' => 'zzz'])
        ->assertSeeHtml('wire:click="clearFilters"')
        ->call('clearFilters')
        ->assertSet('search', '')
        ->assertSet('position', '')
        ->assertSet('type', 'text');
});

it('refuses a row action on a block whose type the user may not change, and a record that is not a listed block', function () {
    $text = blockOf('text', 'Note');
    $contacts = blockOf('contacts', 'Phones');
    $page = Entry::factory()->published()->create();

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.view', 'text.edit', 'text.delete', 'contacts.view'])->create());

    $list = blockList();
    $html = $list->html();

    expect($html)->toContain('data-test="unpublish-entry-'.$text->id.'"')
        ->toContain('data-test="trash-entry-'.$text->id.'"')
        ->not->toContain('data-test="unpublish-entry-'.$contacts->id.'"')
        ->not->toContain('data-test="trash-entry-'.$contacts->id.'"');

    $list->call('setStatus', $contacts->id, 'draft')->assertForbidden();
    blockList()->call('confirmTrash', $contacts->id)->assertForbidden();
    blockList()->call('confirmTrash', $page->id)->assertNotFound();

    blockList()->call('setStatus', $text->id, 'draft');

    expect($text->fresh()->status)->toBe(EntryStatus::Draft)
        ->and($contacts->fresh()->status)->toBe(EntryStatus::Published);
});

it('refuses restoring or deleting for good a trashed block of a type the user may not change', function () {
    $text = blockOf('text', 'Note');
    $contacts = blockOf('contacts', 'Phones');
    $text->delete();
    $contacts->delete();

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.view', 'text.edit', 'text.delete', 'contacts.view'])->create());

    blockList(['tab' => 'trash'])->call('restore', $contacts->id)->assertForbidden();
    blockList(['tab' => 'trash'])->call('confirmDelete', $contacts->id)->assertForbidden();

    expect($contacts->fresh()->trashed())->toBeTrue();

    blockList(['tab' => 'trash'])->call('restore', $text->id);

    expect($text->fresh()->trashed())->toBeFalse();
});

it('ignores a type set from the browser that the user may not view', function () {
    $text = blockOf('text', 'Note');
    $contacts = blockOf('contacts', 'Phones');

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.view', 'menu.view'])->create());

    $page = blockList(['type' => 'text'])->set('type', 'contacts')->assertSet('type', '');

    expect(blockRows($page->html()))->toBe([$text->id])
        ->and($contacts->exists)->toBeTrue();
});

it('acts on a mixed selection only where the type allows, and reports the rest', function () {
    $text = blockOf('text', 'Note');
    $contacts = blockOf('contacts', 'Phones');
    $page = Entry::factory()->published()->create();

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.view', 'text.edit', 'text.delete', 'contacts.view'])->create());

    blockList()
        ->set('selected', [(string) $text->id, (string) $contacts->id, (string) $page->id])
        ->call('setStatusSelected', 'draft')
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => ($params['dataset']['variant'] ?? null) === 'danger'
            && $params['slots']['text'] === trans_choice('hata::content.list.bulk.refused', 1));

    expect($text->fresh()->status)->toBe(EntryStatus::Draft)
        ->and($contacts->fresh()->status)->toBe(EntryStatus::Published)
        ->and($page->fresh()->status)->toBe(EntryStatus::Published);

    $list = blockList()
        ->set('selected', [(string) $text->id, (string) $contacts->id])
        ->call('confirmBulk', 'trash')
        ->assertSet('bulkCount', 1)
        ->call('runBulk');

    expect($text->fresh()->trashed())->toBeTrue()
        ->and($contacts->fresh()->trashed())->toBeFalse();

    $list->assertDispatched('toast-show');
});

it('empties the trash of the types the user may delete, within the filters', function () {
    $text = blockOf('text', 'Note');
    $otherText = blockOf('text', 'Other note');
    $contacts = blockOf('contacts', 'Phones');
    $uk = Entry::factory()->translationOf($otherText, 'uk')->create(['title' => 'Інша', 'slug' => 'insha', 'path' => 'insha']);
    $text->delete();
    $uk->delete();
    $contacts->delete();

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.view', 'text.delete', 'contacts.view'])->create());

    blockList(['tab' => 'trash', 'locale' => 'en'])
        ->assertSeeHtml('data-test="empty-trash"')
        ->call('confirmBulk', 'empty')
        ->assertSet('bulkCount', 1)
        ->call('runBulk');

    expect(Entry::withTrashed()->find($text->id))->toBeNull()
        ->and(Entry::withTrashed()->find($uk->id))->not->toBeNull()
        ->and(Entry::withTrashed()->find($contacts->id))->not->toBeNull();
});

it('says in the empty-trash dialog what it covers: the trash of the types and the language, not the search or the position', function () {
    $footer = blockOf('text', 'Footer note', 'footer');
    $loose = blockOf('text', 'Loose note');
    $phones = blockOf('contacts', 'Phones');
    $footer->delete();
    $loose->delete();
    $phones->delete();

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.view', 'text.delete', 'contacts.view'])->create());

    $page = blockList(['tab' => 'trash', 'position' => 'footer', 'q' => 'footer', 'locale' => 'en'])
        ->call('confirmBulk', 'empty')
        // both trashed text blocks, whatever the position and the search; contacts may not be deleted
        ->assertSet('bulkCount', 2)
        ->assertSeeHtml('data-test="empty-trash-scope"')
        ->assertSee(__('hata::blocks.list.empty_scope', ['types' => app(ContentTypes::class)->get('text')->pluralModelLabel(), 'language' => 'English']));

    $page->call('runBulk');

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

    expect($this->get(route('admin.blocks'))->getContent())->not->toContain('data-test="create-block');

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.view', 'text.create', 'contacts.view'])->create());

    $html = $this->get(route('admin.blocks'))->getContent();

    expect($html)->toContain('data-test="create-block"')
        ->toContain('href="'.route('admin.content.create', 'text').'"')
        ->not->toContain('data-test="create-block-menu"');

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'text.create', 'menu.create', 'slider.view'])->create());

    $html = $this->get(route('admin.blocks'))->getContent();

    expect($html)->toContain('data-test="create-block-menu"')
        ->toContain('href="'.route('admin.content.create', 'text').'"')
        ->toContain('href="'.route('admin.content.create', 'menu').'"')
        ->not->toContain('href="'.route('admin.content.create', 'slider').'"');

    // narrowed to a type it may create, that type's button comes first
    $html = $this->get(route('admin.blocks', ['type' => 'menu']))->getContent();

    expect($html)->toMatch('/data-test="create-block".*?href="'.preg_quote(route('admin.content.create', 'menu'), '/').'"/s');
});

it('sends the list address of a block type to the Blocks page, and leads a block form back to it', function () {
    $this->get(route('admin.content.index', 'text'))->assertRedirect(route('admin.blocks', ['type' => 'text']));

    // an old bookmark keeps its view; what the Blocks list does not know is dropped
    $this->get(route('admin.content.index', ['resource' => 'text', 'tab' => 'trash', 'q' => 'note', 'filter' => ['locale' => 'uk', 'categories' => '5'], 'sort' => 'title', 'dir' => 'desc', 'other' => 'x']))
        ->assertRedirect(route('admin.blocks', ['type' => 'text', 'tab' => 'trash', 'q' => 'note', 'locale' => 'uk', 'sort' => 'title', 'dir' => 'desc']));
    $this->get(route('admin.content.index', 'pages'))->assertOk();

    $block = blockOf('text', 'Note');

    expect(Livewire::test('hata::admin.resources.edit', ['resource' => 'text', 'record' => $block->id])->html())
        ->toContain('href="'.route('admin.blocks', ['type' => 'text']).'"');

    Livewire::test('hata::admin.resources.edit', ['resource' => 'text', 'record' => $block->id])
        ->call('delete')
        ->assertRedirect(route('admin.blocks', ['type' => 'text']));
});

it('resolves registered list entries for content.@blocks only, with the listed types in the context', function () {
    $block = blockOf('text', 'Note');
    $seen = [];

    Hata::columns('content.@blocks')->add(new TableColumn(key: 'kinds', label: 'Kinds', value: function (Entry $entry, ListContext $context) use (&$seen): string {
        $seen = [$context->target, $context->type, array_map(fn ($type) => $type->key(), $context->types)];

        return 'kinds-cell';
    }));
    Hata::columns('content.text')->add(new TableColumn(key: 'texty', label: 'Texty only', value: fn (): string => 'texty-cell'));
    Hata::rowActions('content.*')->add(RowAction::link('everywhere', 'Everywhere', 'eye', fn (): string => 'https://example.test/x'));
    Hata::bulkActions('content.text')->add(new BulkAction('texty-bulk', 'Texty bulk', 'star', ArchiveBulkHandler::class));

    $html = blockList(['type' => 'text'])->html();

    expect($html)->toContain('kinds-cell')
        ->toContain('Everywhere')
        ->not->toContain('Texty only')
        ->not->toContain('Texty bulk')
        ->and($seen)->toBe(['content.@blocks', null, ['text']])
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

        $html = $this->get(route('admin.blocks'))->assertOk()->getContent();
        // every block and its translation is listed (one page of them)
        expect(count(blockRows($html)))->toBe(min($blocks * 2, BlockListPage::PER_PAGE));
        // and the list holds as many types as the user may list (the type select is drawn only for several)
        expect(str_contains($html, 'data-test="list-type"'))->toBe(count($types) > 1);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('admin.blocks'))->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    $few = $count(['text'], 2);

    expect($count(['text', 'contacts', 'slider', 'menu'], 12))->toBe($few);

    $this->assertListQueriesStable(
        fn (int $blocks) => collect(range(1, $blocks))->each(fn () => blockOf('menu', 'Menu '.Str::random(8), 'header')),
        fn () => blockList()->html(),
    );
});
