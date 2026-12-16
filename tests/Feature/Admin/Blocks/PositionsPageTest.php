<?php

use App\Models\User;
use Hata\Actions\Blocks\ReorderBlockPlacements;
use Hata\Content\Pages\BlockPositionsPage;
use Hata\Content\Types\Blocks\ContactsBlock;
use Hata\Content\Types\Blocks\MenuBlock;
use Hata\Content\Types\Blocks\SliderBlock;
use Hata\Content\Types\Blocks\TextBlock;
use Hata\Enums\EntryStatus;
use Hata\Enums\SystemRole;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Hata\Themes\ThemeRepository;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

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
});

/**
 * A block (its English record) with a placement.
 *
 * @param  array<string, mixed>  $placement
 * @param  array<string, mixed>  $attributes
 */
function positionedBlock(string $title, ?string $position, int $order = 0, array $placement = [], array $attributes = []): Entry
{
    $slug = Str::slug($title);
    $block = Entry::factory()->published()->create(['type' => 'text', 'title' => $title, 'slug' => $slug, 'path' => $slug, ...$attributes]);

    BlockPlacement::query()->create([
        'entry_group_id' => $block->entry_group_id,
        'position' => $position,
        'order' => $order,
        'visibility' => 'all',
        ...$placement,
    ]);

    return $block;
}

function positionsHtml(User $user): string
{
    return test()->actingAs($user)->get(route('admin.pages.block-positions'))->assertOk()->getContent();
}

/**
 * The group ids of the rows inside an element, in the order they are drawn.
 *
 * @return list<int>
 */
function positionRows(string $html, string $container): array
{
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $rows = (new DOMXPath($document))->query('//*[@data-test="'.$container.'"]//*[@data-position-block]');

    return array_map(fn (DOMElement $row): int => (int) $row->getAttribute('data-position-block'), iterator_to_array($rows));
}

/**
 * @return list<int>
 */
function storedOrders(string $position): array
{
    return BlockPlacement::query()->where('position', $position)->orderBy('order')->orderBy('id')->pluck('order')->map(fn ($order) => (int) $order)->all();
}

it('lists the theme\'s positions in the manifest\'s order with their blocks in the public order', function () {
    $late = positionedBlock('Late', 'footer', 20);
    $first = positionedBlock('First', 'footer', 5);
    $tieA = positionedBlock('Tie A', 'footer', 10);
    $tieB = positionedBlock('Tie B', 'footer', 10);
    $head = positionedBlock('Head', 'header');
    $uk = Entry::factory()->translationOf($first, 'uk')->draft()->create(['title' => 'Перший', 'slug' => 'pershyi', 'path' => 'pershyi']);

    $html = positionsHtml($this->admin);

    expect($html)->toMatch('/data-test="position-header".*data-test="position-sidebar".*data-test="position-footer"/s')
        ->toContain('Header')->toContain('Footer')
        ->and(positionRows($html, 'position-footer'))->toBe([$first->entry_group_id, $tieA->entry_group_id, $tieB->entry_group_id, $late->entry_group_id])
        ->and(positionRows($html, 'position-header'))->toBe([$head->entry_group_id]);

    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $xpath = new DOMXPath($document);
    $chips = $xpath->query('//*[@data-position-block="'.$first->entry_group_id.'"]//*[@data-test="translation-chips"]/*');
    $states = [];
    foreach ($chips as $chip) {
        $states[$chip->textContent] = $chip->getAttribute('data-state');
    }

    expect($states)->toBe(['en' => 'published', 'uk' => 'draft'])
        ->and($html)->toContain('href="'.route('admin.content.edit', ['resource' => 'text', 'record' => $first->id]).'"')
        ->and($html)->toContain('data-test="position-empty-sidebar"');

    expect($uk->exists)->toBeTrue();
});

it('links a block to its record in the first site language it exists in', function () {
    $block = positionedBlock('Тільки українською', 'footer', attributes: ['locale' => 'uk', 'slug' => 'tilky', 'path' => 'tilky']);

    $html = positionsHtml($this->admin);

    expect($html)->toContain('href="'.route('admin.content.edit', ['resource' => 'text', 'record' => $block->id]).'"')
        ->toContain('Тільки українською');
});

it('says where each block shows and marks the fallback', function () {
    $everywhere = positionedBlock('Everywhere', 'footer');
    $only = positionedBlock('Only', 'footer', placement: ['visibility' => 'only', 'targets' => ['home', ['group' => 999, 'children' => false]], 'fallback' => true]);
    $except = positionedBlock('Except', 'footer', placement: ['visibility' => 'except', 'targets' => ['home']]);
    $types = positionedBlock('Types', 'footer', placement: ['visibility' => 'types', 'targets' => ['pages']]);

    $html = positionsHtml($this->admin);

    $where = fn (Entry $block): string => trim(preg_replace('/\s+/', ' ', strip_tags(
        preg_match('/data-test="block-where-'.$block->entry_group_id.'"[^>]*>(.*?)<\//s', $html, $match) ? $match[1] : '',
    )));

    expect($where($everywhere))->toBe(__('hata::blocks.positions.where.all'))
        ->and($where($only))->toBe(trans_choice('hata::blocks.positions.where.only', 2))
        ->and($where($except))->toBe(trans_choice('hata::blocks.positions.where.except', 1))
        ->and($where($types))->toBe(__('hata::blocks.positions.where.types', ['types' => app(ContentTypes::class)->get('pages')->pluralModelLabel()]))
        ->and($html)->toContain('data-test="block-fallback-'.$only->entry_group_id.'"')
        ->not->toContain('data-test="block-fallback-'.$everywhere->entry_group_id.'"');
});

it('greys a block with no published record and a block of a switched-off type', function () {
    $draft = positionedBlock('Draft one', 'footer', attributes: ['status' => EntryStatus::Draft, 'published_at' => null]);
    $off = positionedBlock('Off one', 'footer', attributes: ['type' => 'slider']);
    $live = positionedBlock('Live one', 'footer');

    app(SiteSettings::class)->put(['content_disabled_types' => ['slider']]);

    $html = positionsHtml($this->admin);

    expect($html)->toContain('data-test="block-draft-'.$draft->entry_group_id.'"')
        ->toContain('data-test="block-type-off-'.$off->entry_group_id.'"')
        ->not->toContain('data-test="block-draft-'.$live->entry_group_id.'"')
        ->not->toContain('data-test="block-type-off-'.$live->entry_group_id.'"')
        ->and(positionRows($html, 'position-footer'))->toBe([$draft->entry_group_id, $off->entry_group_id, $live->entry_group_id]);
});

it('lists blocks whose position the theme lacks under "Not in this theme", and leaves unplaced blocks out', function () {
    $hero = positionedBlock('Hero', 'hero');
    $banner = positionedBlock('Banner', 'hero', 5);
    $aside = positionedBlock('Aside', 'aside');
    $loose = positionedBlock('Loose', null);

    $html = positionsHtml($this->admin);

    expect($html)->toContain('data-test="positions-missing"')
        ->and(positionRows($html, 'missing-position-hero'))->toBe([$hero->entry_group_id, $banner->entry_group_id])
        ->and(positionRows($html, 'missing-position-aside'))->toBe([$aside->entry_group_id])
        ->and($html)->not->toContain('data-position-block="'.$loose->entry_group_id.'"')
        ->not->toContain('data-test="move-up-'.$hero->entry_group_id.'"')
        ->toContain('data-test="positions-unplaced-hint"')
        ->toContain('href="'.e(route('admin.blocks.all.index', ['filter' => ['position' => '_none']])).'"');
});

it('explains that the built-in look has no positions, and still lists what is stored', function () {
    app(SiteSettings::class)->put(['theme' => '']);
    $footer = positionedBlock('Footer note', 'footer');

    $html = positionsHtml($this->admin);

    expect($html)->toContain('data-test="positions-no-theme"')
        ->not->toContain('data-test="position-footer"')
        ->toContain('href="'.route('admin.pages.themes').'"')
        ->and(positionRows($html, 'missing-position-footer'))->toBe([$footer->entry_group_id]);

    // without themes.manage there is no link to the Themes page
    $editor = User::factory()->withPermissions(['admin.access', 'text.view'])->create();

    expect(positionsHtml($editor))->toContain('data-test="positions-no-theme"')
        ->not->toContain('href="'.route('admin.pages.themes').'"');
});

it('moves a block up and down, renumbering the whole position', function () {
    $a = positionedBlock('A', 'footer', 10);
    $b = positionedBlock('B', 'footer', 10);
    $c = positionedBlock('C', 'footer', 3);
    $other = positionedBlock('Other', 'header', 7);

    $this->actingAs($this->admin);

    Livewire::test(BlockPositionsPage::class)
        ->call('moveUp', 'footer', $b->entry_group_id)
        ->assertHasNoErrors();

    // c (3), b, a: b went up past a, ties are settled for good
    expect(BlockPlacement::query()->where('position', 'footer')->orderBy('order')->pluck('entry_group_id')->all())
        ->toBe([$c->entry_group_id, $b->entry_group_id, $a->entry_group_id])
        ->and(storedOrders('footer'))->toBe([10, 20, 30])
        ->and(storedOrders('header'))->toBe([7]);

    Livewire::test(BlockPositionsPage::class)->call('moveDown', 'footer', $c->entry_group_id);

    expect(BlockPlacement::query()->where('position', 'footer')->orderBy('order')->pluck('entry_group_id')->all())
        ->toBe([$b->entry_group_id, $c->entry_group_id, $a->entry_group_id]);

    // the first moved up stays first
    Livewire::test(BlockPositionsPage::class)->call('moveUp', 'footer', $b->entry_group_id);

    expect(BlockPlacement::query()->where('position', 'footer')->orderBy('order')->pluck('entry_group_id')->all())
        ->toBe([$b->entry_group_id, $c->entry_group_id, $a->entry_group_id])
        ->and($other->exists)->toBeTrue();
});

/**
 * The groups of a position in their stored order.
 *
 * @return list<int>
 */
function storedGroups(string $position): array
{
    return BlockPlacement::query()->where('position', $position)->orderBy('order')->orderBy('id')->pluck('entry_group_id')->map(fn ($id) => (int) $id)->all();
}

it('offers to undo the last move and puts the block back through the same action', function () {
    $a = positionedBlock('A', 'footer', 10);
    $b = positionedBlock('B', 'footer', 20);
    $c = positionedBlock('C', 'footer', 30);
    $this->actingAs($this->admin);

    $page = Livewire::test(BlockPositionsPage::class)
        ->assertDontSeeHtml('data-test="positions-undo"')
        ->call('moveTo', 'footer', $c->entry_group_id, 0)
        ->assertSeeHtml('data-test="positions-undo"')
        ->assertSee('Block moved.')
        ->assertSet('lastMove', ['position' => 'footer', 'group' => $c->entry_group_id, 'from' => 2, 'order' => [$c->entry_group_id, $a->entry_group_id, $b->entry_group_id]]);

    expect(storedGroups('footer'))->toBe([$c->entry_group_id, $a->entry_group_id, $b->entry_group_id]);

    $page->call('undoMove')
        ->assertSet('lastMove', null)
        ->assertDontSeeHtml('data-test="positions-undo"')
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => ($params['slots']['text'] ?? null) === 'The move is undone.');

    expect(storedGroups('footer'))->toBe([$a->entry_group_id, $b->entry_group_id, $c->entry_group_id]);

    // only the last move: a second undo changes nothing
    $page->call('undoMove');
    expect(storedGroups('footer'))->toBe([$a->entry_group_id, $b->entry_group_id, $c->entry_group_id]);

    // a step that does not move (up from the first) offers no undo
    $page->call('moveUp', 'footer', $a->entry_group_id)->assertSet('lastMove', null);
});

it('refuses to undo once the position changed since the move, and keeps the browser from writing the move', function () {
    $a = positionedBlock('A', 'footer', 10);
    $b = positionedBlock('B', 'footer', 20);
    $c = positionedBlock('C', 'footer', 30);
    $this->actingAs($this->admin);

    $page = Livewire::test(BlockPositionsPage::class)->call('moveDown', 'footer', $a->entry_group_id);

    // someone else moves a block of the same position meanwhile
    Livewire::test(BlockPositionsPage::class)->call('moveUp', 'footer', $c->entry_group_id);
    $changed = storedGroups('footer');

    $page->call('undoMove')
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => ($params['slots']['text'] ?? null) === 'The position has changed since this move, so it was not undone.');

    expect(storedGroups('footer'))->toBe($changed);

    expect(fn () => Livewire::test(BlockPositionsPage::class)->set('lastMove', ['position' => 'footer', 'group' => $a->entry_group_id, 'from' => 0, 'order' => []]))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

/**
 * The danger toast with `$text`, for `assertDispatched()`.
 */
function dangerToast(string $text): Closure
{
    return fn (string $event, array $params): bool => ($params['slots']['text'] ?? null) === $text && ($params['dataset']['variant'] ?? null) === 'danger';
}

it('refuses an undo to an actor who lost the right to edit, and leaves the order', function () {
    $a = positionedBlock('A', 'footer', 10);
    $b = positionedBlock('B', 'footer', 20);
    $editor = User::factory()->withPermissions(['admin.access', 'text.view', 'text.edit'])->create();
    $this->actingAs($editor);

    $page = Livewire::test(BlockPositionsPage::class)->call('moveDown', 'footer', $a->entry_group_id);
    $editor->revokePermissionTo('text.edit');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $page->call('undoMove')->assertDispatched('toast-show', dangerToast(__('hata::blocks.positions.reorder_denied')));

    expect(storedGroups('footer'))->toBe([$b->entry_group_id, $a->entry_group_id]);
});

it('refuses an undo once a block of the position is trashed or a new one is placed', function (string $change) {
    $a = positionedBlock('A', 'footer', 10);
    $b = positionedBlock('B', 'footer', 20);
    $c = positionedBlock('C', 'footer', 30);
    $this->actingAs($this->admin);

    $page = Livewire::test(BlockPositionsPage::class)->call('moveDown', 'footer', $a->entry_group_id);

    match ($change) {
        'trashed' => $c->delete(),
        'placed' => positionedBlock('D', 'footer', 40),
    };
    $before = storedGroups('footer');

    $page->call('undoMove')->assertDispatched('toast-show', dangerToast(__('hata::blocks.positions.undo_stale')));

    expect(storedGroups('footer'))->toBe($before);
})->with(['trashed', 'placed']);

it('refuses an undo once the theme no longer declares the position', function () {
    $a = positionedBlock('A', 'footer', 10);
    $b = positionedBlock('B', 'footer', 20);
    $this->actingAs($this->admin);

    $page = Livewire::test(BlockPositionsPage::class)->call('moveDown', 'footer', $a->entry_group_id);
    useThemesFolder(['blocks' => '<?php return ["name" => "Blocks", "positions" => ["header" => "Header"]];']);
    // the next request reads the themes anew, as a site's next request does
    app()->forgetInstance(ThemeRepository::class);
    app()->forgetScopedInstances();

    $page->call('undoMove')->assertDispatched('toast-show', dangerToast(__('hata::blocks.positions.not_in_theme')));

    expect(storedGroups('footer'))->toBe([$b->entry_group_id, $a->entry_group_id]);
});

it('puts a dropped block at the place it was dropped, under the rules of the buttons', function () {
    $a = positionedBlock('A', 'footer', 10);
    $b = positionedBlock('B', 'footer', 20);
    $c = positionedBlock('C', 'footer', 30);
    $d = positionedBlock('D', 'footer', 40);
    $order = fn (): array => BlockPlacement::query()->where('position', 'footer')->orderBy('order')->pluck('entry_group_id')->all();

    $this->actingAs($this->admin);

    // a drag lands D second: the blocks between shift by one, the position is renumbered
    Livewire::test(BlockPositionsPage::class)->call('moveTo', 'footer', $d->entry_group_id, 1)->assertNotDispatched('toast-show');

    expect($order())->toBe([$a->entry_group_id, $d->entry_group_id, $b->entry_group_id, $c->entry_group_id])
        ->and(storedOrders('footer'))->toBe([10, 20, 30, 40]);

    app(ReorderBlockPlacements::class)->moveTo($this->admin, 'footer', $a->entry_group_id, 3);

    expect($order())->toBe([$d->entry_group_id, $b->entry_group_id, $c->entry_group_id, $a->entry_group_id]);

    // a place outside the position leaves it as it is
    app(ReorderBlockPlacements::class)->moveTo($this->admin, 'footer', $b->entry_group_id, 4);
    app(ReorderBlockPlacements::class)->moveTo($this->admin, 'footer', $b->entry_group_id, -1);

    expect($order())->toBe([$d->entry_group_id, $b->entry_group_id, $c->entry_group_id, $a->entry_group_id]);

    // the same refusals as the buttons
    $editor = User::factory()->withPermissions(['admin.access', 'text.view'])->create();

    expect(fn () => app(ReorderBlockPlacements::class)->moveTo($editor, 'footer', $a->entry_group_id, 0))
        ->toThrow(ProtectedActionException::class, __('hata::blocks.positions.reorder_denied'))
        ->and(fn () => app(ReorderBlockPlacements::class)->moveTo($this->admin, 'hero', $a->entry_group_id, 0))
        ->toThrow(ProtectedActionException::class, __('hata::blocks.positions.not_in_theme'));

    $this->actingAs($editor);

    Livewire::test(BlockPositionsPage::class)
        ->call('moveTo', 'footer', $a->entry_group_id, 0)
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => $params['slots']['text'] === __('hata::blocks.positions.reorder_denied'));

    expect($order())->toBe([$d->entry_group_id, $b->entry_group_id, $c->entry_group_id, $a->entry_group_id]);
});

it('draws a drag handle on the rows of a position the user may reorder, and none elsewhere', function () {
    $text = positionedBlock('Text', 'footer');
    $slider = positionedBlock('Slider', 'footer', 5, attributes: ['type' => 'slider']);
    $alone = positionedBlock('Alone', 'header');
    positionedBlock('Second', 'header', 10);
    $hero = positionedBlock('Hero', 'hero');

    $html = positionsHtml($this->admin);

    expect($html)->toContain('data-test="position-handle-'.$text->entry_group_id.'"')
        ->toContain("sortableRows({ action: 'moveTo', args: ['footer'], byId: true })")
        // a position the theme lacks is not reordered
        ->not->toContain('data-test="position-handle-'.$hero->entry_group_id.'"');

    $editor = User::factory()->withPermissions(['admin.access', 'text.view', 'text.edit'])->create();
    $html = positionsHtml($editor);

    expect($html)->not->toContain('data-test="position-handle-'.$text->entry_group_id.'"')
        ->toContain('data-test="position-handle-'.$alone->entry_group_id.'"')
        ->and($slider->exists)->toBeTrue();
});

it('refuses an id that is not in the position, and a position the theme lacks', function () {
    $footer = positionedBlock('Footer', 'footer');
    $header = positionedBlock('Header', 'header');
    $hero = positionedBlock('Hero', 'hero');

    $action = app(ReorderBlockPlacements::class);

    expect(fn () => $action->handle($this->admin, 'footer', $header->entry_group_id, 'up'))
        ->toThrow(ProtectedActionException::class, __('hata::blocks.positions.not_in_position'))
        ->and(fn () => $action->handle($this->admin, 'hero', $hero->entry_group_id, 'up'))
        ->toThrow(ProtectedActionException::class, __('hata::blocks.positions.not_in_theme'));

    $this->actingAs($this->admin);

    Livewire::test(BlockPositionsPage::class)
        ->call('moveDown', 'footer', $header->entry_group_id)
        ->assertDispatched('toast-show');

    expect(BlockPlacement::query()->where('entry_group_id', $footer->entry_group_id)->value('order'))->toBe(0);
});

it('reorders a position only with edit on the type of every block in it', function () {
    $text = positionedBlock('Text', 'footer');
    $slider = positionedBlock('Slider', 'footer', 5, attributes: ['type' => 'slider']);
    $alone = positionedBlock('Alone', 'header');

    $editor = User::factory()->withPermissions(['admin.access', 'text.view', 'text.edit'])->create();

    expect(fn () => app(ReorderBlockPlacements::class)->handle($editor, 'footer', $text->entry_group_id, 'up'))
        ->toThrow(ProtectedActionException::class, __('hata::blocks.positions.reorder_denied'));

    $html = positionsHtml($editor);

    // the slider is not listed to a user who may not view it, and the footer is shown without the arrows
    expect(positionRows($html, 'position-footer'))->toBe([$text->entry_group_id])
        ->and($html)->not->toContain('data-test="move-up-'.$text->entry_group_id.'"')
        // the header's one block cannot move: no arrows, and no lock either, since the user may edit it
        ->not->toContain('data-test="move-up-'.$alone->entry_group_id.'"')
        ->not->toContain('data-test="position-readonly-header"');

    app(ReorderBlockPlacements::class)->handle($editor, 'header', $alone->entry_group_id, 'down');

    expect(storedOrders('header'))->toBe([10])
        ->and(storedOrders('footer'))->toBe([0, 5]);

    $viewer = User::factory()->withPermissions(['admin.access', 'text.view'])->create();

    expect(positionsHtml($viewer))->not->toContain('data-test="move-up-'.$alone->entry_group_id.'"');
});

it('leaves a block whose records are all in the trash out of the list and of the reorder', function () {
    $a = positionedBlock('A', 'footer', 10);
    $binned = positionedBlock('Binned', 'footer', 20);
    $c = positionedBlock('C', 'footer', 30);
    $binned->delete();

    $html = positionsHtml($this->admin);

    expect(positionRows($html, 'position-footer'))->toBe([$a->entry_group_id, $c->entry_group_id])
        ->and($html)->toMatch('/data-test="move-up-'.$c->entry_group_id.'"(?![^>]*disabled)/');

    $this->actingAs($this->admin);
    Livewire::test(BlockPositionsPage::class)->call('moveUp', 'footer', $c->entry_group_id);

    // C passed A at once; the trashed block kept its order
    expect(positionRows(positionsHtml($this->admin), 'position-footer'))->toBe([$c->entry_group_id, $a->entry_group_id])
        ->and(BlockPlacement::query()->where('entry_group_id', $binned->entry_group_id)->value('order'))->toBe(20)
        ->and(fn () => app(ReorderBlockPlacements::class)->handle($this->admin, 'footer', $binned->entry_group_id, 'up'))
        ->toThrow(ProtectedActionException::class, __('hata::blocks.positions.not_in_position'));
});

it('lets a leftover placement of a type no longer registered stand aside', function () {
    $a = positionedBlock('A', 'footer', 10);
    $leftover = positionedBlock('Leftover', 'footer', 15, attributes: ['type' => 'gone']);
    $b = positionedBlock('B', 'footer', 20);

    $editor = User::factory()->withPermissions(['admin.access', 'text.view', 'text.edit'])->create();

    $html = positionsHtml($editor);

    expect(positionRows($html, 'position-footer'))->toBe([$a->entry_group_id, $b->entry_group_id])
        ->and($html)->toContain('data-test="move-up-'.$b->entry_group_id.'"')
        ->not->toContain('data-test="position-readonly-footer"');

    app(ReorderBlockPlacements::class)->handle($editor, 'footer', $b->entry_group_id, 'up');

    expect(BlockPlacement::query()->whereIn('entry_group_id', [$a->entry_group_id, $b->entry_group_id])->orderBy('order')->pluck('entry_group_id')->all())
        ->toBe([$b->entry_group_id, $a->entry_group_id])
        ->and(BlockPlacement::query()->where('entry_group_id', $leftover->entry_group_id)->value('order'))->toBe(15);
});

it('opens to a user who may view an active block type, and is forbidden to everyone else', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'pages.view'])->create())
        ->get(route('admin.pages.block-positions'))
        ->assertForbidden();

    $viewer = User::factory()->withPermissions(['admin.access', 'menu.view'])->create();

    $this->actingAs($viewer)
        ->get(route('admin.pages.block-positions'))
        ->assertOk()
        ->assertSee(__('hata::blocks.positions.description'));

    // the only type the user may view is switched off: as on the All blocks tab, nothing to open
    app(SiteSettings::class)->put(['content_disabled_types' => ['menu']]);

    $this->get(route('admin.pages.block-positions'))->assertForbidden();
});

it('opens to a user who may only create or only edit a block type', function () {
    foreach (['menu.create', 'menu.edit'] as $permission) {
        $this->actingAs(User::factory()->withPermissions(['admin.access', $permission])->create())
            ->get(route('admin.pages.block-positions'))
            ->assertOk();
    }
});

it('refuses the moves to a user who may not open the page, from the browser too', function () {
    $block = positionedBlock('A', 'footer', 10);
    positionedBlock('B', 'footer', 20);

    $stranger = User::factory()->withPermissions(['admin.access', 'pages.view'])->create();

    // the page was open; the user lost every block type since (another role, say)
    $opened = function () use ($stranger) {
        $this->actingAs($this->admin);
        $page = Livewire::test(BlockPositionsPage::class);
        $this->actingAs($stranger);

        return $page;
    };

    $opened()->call('moveDown', 'footer', $block->entry_group_id)->assertForbidden();
    $opened()->call('moveTo', 'footer', $block->entry_group_id, 1)->assertForbidden();
    Livewire::test(BlockPositionsPage::class)->assertForbidden();

    expect(storedOrders('footer'))->toBe([10, 20]);
});

it('is the Positions tab of the Blocks cluster, beside All blocks', function () {
    $html = positionsHtml($this->admin);

    expect(route('admin.pages.block-positions', absolute: false))->toBe('/admin/blocks/positions')
        ->and($html)->toContain('data-test="cluster-tab-resources.blocks"')
        ->toContain('href="'.route('admin.blocks.all.index').'"')
        ->toContain(e(__('hata::navigation.blocks')))
        ->toMatch('/data-test="cluster-tab-block-positions"[^>]*data-current|data-current[^>]*data-test="cluster-tab-block-positions"/');
});

it('is closed to a super admin too while no block type is active', function () {
    app(SiteSettings::class)->put(['content_disabled_types' => ['text', 'contacts', 'slider', 'menu']]);

    $this->actingAs($this->admin)->get(route('admin.pages.block-positions'))->assertForbidden();
    // All blocks is not there at all: its group has no member
    $this->get(route('admin.blocks.all.index'))->assertNotFound();
});

it('loads with the same number of queries for 2 blocks as for 10', function () {
    $count = function (int $blocks): int {
        BlockPlacement::query()->delete();
        Entry::query()->forceDelete();

        foreach (range(1, $blocks) as $index) {
            $block = positionedBlock("Block {$index}", $index % 2 === 0 ? 'footer' : 'gone', $index, $index % 3 === 0 ? ['visibility' => 'types', 'targets' => ['pages']] : []);
            Entry::factory()->translationOf($block, 'uk')->create(['title' => "Блок {$index}", 'slug' => "blok-{$index}", 'path' => "blok-{$index}"]);
        }

        $this->actingAs($this->admin)->get(route('admin.pages.block-positions'))->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('admin.pages.block-positions'))->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    $two = $count(2);

    // the placements with their groups' types, then the records of the placed groups
    expect($count(10))->toBe($two)
        ->and($two)->toBe(2);
});

it('draws no handle, no arrows and no drag for a position of one block, until a second is placed there', function () {
    $alone = positionedBlock('Alone', 'header');

    $html = positionsHtml($this->admin);

    expect($html)->not->toContain('data-test="position-handle-'.$alone->entry_group_id.'"')
        ->not->toContain('data-test="move-up-'.$alone->entry_group_id.'"')
        ->not->toContain("sortableRows({ action: 'moveTo', args: ['header']")
        ->not->toContain('data-test="position-readonly-header"');

    positionedBlock('Second', 'header', 10);

    expect(positionsHtml($this->admin))->toContain('data-test="position-handle-'.$alone->entry_group_id.'"')
        ->toContain("sortableRows({ action: 'moveTo', args: ['header'], byId: true })");
});

it('drops a block at an index counted among the listed blocks, inert placements between them left out', function () {
    $a = positionedBlock('A', 'footer', 10);
    $binned = positionedBlock('Binned', 'footer', 20);
    $b = positionedBlock('B', 'footer', 30);
    $gone = positionedBlock('Gone', 'footer', 40, attributes: ['type' => 'removed-module']);
    $c = positionedBlock('C', 'footer', 50);
    $binned->delete();

    $this->actingAs($this->admin);

    // the page lists A, B, C: C dropped at place 0 goes first, the binned and unregistered blocks keep their orders
    Livewire::test(BlockPositionsPage::class)->call('moveTo', 'footer', $c->entry_group_id, 0);

    $orders = BlockPlacement::query()->whereIn('entry_group_id', [$a->entry_group_id, $b->entry_group_id, $c->entry_group_id])
        ->orderBy('order')->pluck('entry_group_id')->all();

    expect($orders)->toBe([$c->entry_group_id, $a->entry_group_id, $b->entry_group_id])
        ->and(BlockPlacement::query()->where('entry_group_id', $binned->entry_group_id)->value('order'))->toBe(20)
        ->and(BlockPlacement::query()->where('entry_group_id', $gone->entry_group_id)->value('order'))->toBe(40);
});
