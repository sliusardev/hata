<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\TextInput;
use Hata\Hata;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Pages\TabbedFormPage;

/**
 * The tabbed form page, filled with `$state` when a test gives one.
 */
class RowActionsByPathPage extends TabbedFormPage
{
    /**
     * @var array<string, mixed>|null
     */
    public static ?array $state = null;

    public function mount(): void
    {
        if (self::$state !== null) {
            $this->form->fill(self::$state);
        }
    }
}

/**
 * The same page, its form read-only.
 */
class RowActionsByPathReadOnlyPage extends RowActionsByPathPage
{
    protected function formReadOnly(): bool
    {
        return true;
    }
}

/**
 * The page with a title and a repeater `rows` of at most three rows, cloneable when asked.
 */
function rowsPage(bool $cloneable = false, string $page = RowActionsByPathPage::class): Testable
{
    TabbedFormPage::$components = [
        TextInput::make('title'),
        Repeater::make('rows')->schema([TextInput::make('title'), TextInput::make('city')])->maxItems(3)->cloneable($cloneable),
    ];

    Hata::pages()->add($page);

    return Livewire::test($page);
}

beforeEach(function () {
    seedRolesAndPermissions();
    TabbedFormPage::$configure = null;
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'tabbed-form.view'])->create());
});

afterEach(function () {
    TabbedFormPage::$components = null;
    RowActionsByPathPage::$state = null;
});

it('adds an open row', function () {
    $page = rowsPage()->rowAction('add', 'rows');
    $rows = $page->get('data.rows');

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['_key'])->toBeString()->toHaveLength(10)
        ->and($page->get('foldedRows'))->not->toHaveKey($rows[0]['_key']);
});

it('moves a row with its values and its key', function () {
    $page = rowsPage()->rowAction('add', 'rows')->rowAction('add', 'rows')
        ->set('data.rows.0.title', 'First')
        ->set('data.rows.1.title', 'Second');
    [$first, $second] = $page->get('data.rows');

    $page->rowAction('reorder', 'rows', 0, ['position' => 1]);

    expect($page->get('data.rows'))->toBe([$second, $first]);
});

it('refuses a forged row action, a 404 or 403 that changes nothing, and lets one past the list\'s limits change nothing', function (string $name, string $path, array $arguments, int $status) {
    $page = rowsPage()->rowAction('add', 'rows')->set('data.rows.0.title', 'Kept');
    $before = $page->get('data');
    $folded = $page->get('foldedRows');

    $page->call('mountAction', $name, $arguments, ['placement' => 'field', 'form' => 'data', 'path' => $path])->assertStatus($status);

    if ($status === 200) {
        expect($page->get('data'))->toBe($before)
            ->and($page->get('foldedRows'))->toBe($folded);
    }
})->with([
    'an item the list does not hold' => ['delete', 'rows', ['item' => 'no-such-key'], 404],
    'no item' => ['delete', 'rows', [], 404],
    'an item given as an index' => ['delete', 'rows', ['item' => 0], 404],
    'a fold of an item the list does not hold' => ['collapse', 'rows', ['item' => 'no-such-key'], 404],
    'a field that is no list' => ['add', 'title', [], 404],
    'a row\'s field' => ['add', 'rows.0.title', [], 404],
    'a list a row does not hold' => ['add', 'rows.0.items', [], 404],
    'a field the form does not declare' => ['add', 'nope', [], 404],
    'the state path' => ['add', 'data.rows', [], 404],
    'an action the list has not' => ['publish', 'rows', [], 404],
    'a clone of a list that is not cloneable' => ['clone', 'rows', ['item' => 'no-such-key'], 403],
    'a kind of block on a repeater' => ['add', 'rows', ['type' => 'hero'], 200],
    'a move without an item' => ['reorder', 'rows', ['position' => 0], 404],
]);

it('moves nothing to a place outside the list', function () {
    $page = rowsPage()->rowAction('add', 'rows')->set('data.rows.0.title', 'Kept');
    $before = $page->get('data');

    $page->rowAction('reorder', 'rows', 0, ['position' => 1])->rowAction('reorder', 'rows', 0, ['position' => -1])->assertOk();

    expect($page->get('data'))->toBe($before);
});

it('adds no row past maxItems()', function () {
    $page = rowsPage()->rowAction('add', 'rows')->rowAction('add', 'rows')->rowAction('add', 'rows')->rowAction('add', 'rows');

    expect($page->get('data.rows'))->toHaveCount(3)
        ->and($page->html())->not->toContain('data-test="repeater-rows-add"');
});

it('duplicates a row of a cloneable list right after it, with a new key, and not past maxItems()', function () {
    $page = rowsPage(cloneable: true)->rowAction('add', 'rows')->rowAction('add', 'rows')
        ->set('data.rows.0.title', 'First')
        ->set('data.rows.0.city', 'Kyiv')
        ->assertSeeHtml('data-test="repeater-rows-clone-0"')
        ->rowAction('clone', 'rows', 0);
    [$first, $copy] = $page->get('data.rows');

    expect($page->get('data.rows'))->toHaveCount(3)
        ->and($copy['_key'])->not->toBe($first['_key'])
        ->and(array_diff_key($copy, ['_key' => true]))->toBe(array_diff_key($first, ['_key' => true]));

    $page->rowAction('clone', 'rows', 0)->assertDontSeeHtml('data-test="repeater-rows-clone-0"');

    expect($page->get('data.rows'))->toHaveCount(3);
});

it('folds a row to its header and opens it again', function () {
    $page = rowsPage()->rowAction('add', 'rows')->set('data.rows.0.title', 'Roofs');
    $key = $page->get('data.rows.0._key');

    $page->rowAction('collapse', 'rows', 0)
        ->assertSeeHtml('data-test="repeater-rows-row-0"')
        ->assertDontSeeHtml('data-test="field-rows-0-title"')
        ->assertSeeText('Row 1 · Roofs');

    expect($page->get('foldedRows'))->toBe([$key => true]);

    $page->rowAction('collapse', 'rows', 0)->assertSeeHtml('data-test="field-rows-0-title"');

    expect($page->get('foldedRows'))->toBe([]);
});

it('starts a collapsed() list folded, and leaves a list that is not collapsible() open', function () {
    TabbedFormPage::$components = [Repeater::make('rows')->schema([TextInput::make('title')])->collapsed()];
    RowActionsByPathPage::$state = ['rows' => [['title' => 'a'], ['title' => 'b']]];
    Hata::pages()->add(RowActionsByPathPage::class);

    $page = Livewire::test(RowActionsByPathPage::class)->assertDontSeeHtml('data-test="field-rows-0-title"');

    expect(array_keys($page->get('foldedRows')))->toBe(array_column($page->get('data.rows'), '_key'));

    $page->rowAction('add', 'rows')->assertSeeHtml('data-test="field-rows-2-title"');

    TabbedFormPage::$components = [Repeater::make('rows')->schema([TextInput::make('title')])->collapsed()->collapsible(false)];
    Livewire::test(RowActionsByPathPage::class)->rowAction('collapse', 'rows', 0)->assertForbidden();
    $fixed = Livewire::test(RowActionsByPathPage::class);

    expect($fixed->get('foldedRows'))->toBe(array_fill_keys(array_column($fixed->get('data.rows'), '_key'), true))
        ->and($fixed->html())->toContain('data-test="field-rows-0-title"')
        ->not->toContain('data-test="repeater-rows-toggle-0"');
});

it('refuses every row action but the fold in a read-only form', function () {
    RowActionsByPathPage::$state = ['rows' => [['title' => 'a'], ['title' => 'b']]];
    $page = rowsPage(cloneable: true, page: RowActionsByPathReadOnlyPage::class);
    $before = $page->get('data');
    $key = $before['rows'][0]['_key'];

    foreach (['add' => [], 'delete' => ['item' => $key], 'reorder' => ['item' => $key, 'position' => 1], 'clone' => ['item' => $key]] as $name => $arguments) {
        Livewire::test(RowActionsByPathReadOnlyPage::class)
            ->call('mountAction', $name, $arguments, ['placement' => 'field', 'form' => 'data', 'path' => 'rows'])
            ->assertNotFound();
    }

    $page->assertSeeHtml('data-test="field-rows-0-title"')
        ->rowAction('collapse', 'rows', 0)
        ->assertDontSeeHtml('data-test="field-rows-0-title"')
        ->assertSeeHtml('data-test="field-rows-1-title"')
        ->assertDontSeeHtml('data-test="repeater-rows-add"');

    expect($page->get('data'))->toBe($before)
        ->and($page->get('foldedRows'))->toBe([$key => true]);
});

it('refuses every row action on a list the form hides or disables, a disabled one still folding', function (Closure $configure, bool $folds) {
    TabbedFormPage::$components = [$configure(Repeater::make('rows')->schema([TextInput::make('title')])->cloneable())];
    RowActionsByPathPage::$state = ['rows' => [['title' => 'a'], ['title' => 'b']]];
    Hata::pages()->add(RowActionsByPathPage::class);
    $page = Livewire::test(RowActionsByPathPage::class);
    $before = $page->get('data');
    // a hidden list's state never reaches the page
    $key = $before['rows'][0]['_key'] ?? 'any';

    foreach (['add' => [], 'delete' => ['item' => $key], 'reorder' => ['item' => $key, 'position' => 1], 'clone' => ['item' => $key], ...($folds ? [] : ['collapse' => ['item' => $key]])] as $name => $arguments) {
        Livewire::test(RowActionsByPathPage::class)
            ->call('mountAction', $name, $arguments, ['placement' => 'field', 'form' => 'data', 'path' => 'rows'])
            ->assertNotFound();
    }

    if ($folds) {
        $page->rowAction('collapse', 'rows', 0)->assertOk();
    }

    // a disabled list is drawn read-only, so it folds; a hidden one is not drawn
    expect($page->get('data'))->toBe($before)
        ->and($page->get('foldedRows'))->toBe($folds ? [$key => true] : []);
})->with([
    'hidden' => [fn (Repeater $rows): Repeater => $rows->hidden(), false],
    'disabled' => [fn (Repeater $rows): Repeater => $rows->disabled(), true],
]);

it('changes a list\'s row actions with addAction() and its siblings, and draws and runs them as changed', function () {
    TabbedFormPage::$components = [
        Repeater::make('rows')->schema([TextInput::make('title')])
            ->addAction(fn (Action $action) => $action->label('Add an office')->icon('building-office'))
            ->deleteAction(fn (Action $action) => $action->hidden())
            ->collapseAction(fn (Action $action) => $action->authorize(fn (): bool => false)),
    ];
    Hata::pages()->add(RowActionsByPathPage::class);

    $page = Livewire::test(RowActionsByPathPage::class)
        ->assertSee('Add an office')
        ->rowAction('add', 'rows')
        ->assertDontSeeHtml('data-test="repeater-rows-remove-0"')
        ->assertDontSeeHtml('data-test="repeater-rows-toggle-0"');
    $key = $page->get('data.rows.0._key');

    expect($page->get('data.rows'))->toHaveCount(1);

    $page->rowAction('delete', 'rows', $key)->assertForbidden();
    Livewire::test(RowActionsByPathPage::class)->rowAction('collapse', 'rows', 'any')->assertForbidden();
});

it('draws a list\'s hint action in its header, before the count', function () {
    TabbedFormPage::$components = [Repeater::make('rows')->schema([TextInput::make('title')])->hintAction(Action::make('help')->url('/help'))];
    Hata::pages()->add(RowActionsByPathPage::class);

    expect(Livewire::test(RowActionsByPathPage::class)->html())
        ->toMatch('/data-test="rows-hint-actions".*data-test="field-action-help".*0 of 50/s')
        // the rows' own actions are drawn in the rows, never beside the label
        ->not->toMatch('/data-test="field-action-(?!help)/');
});

it('asks before a remove changed to requiresConfirmation(), and removes once confirmed', function () {
    TabbedFormPage::$components = [
        Repeater::make('rows')->schema([TextInput::make('title')])->deleteAction(fn (Action $action) => $action->requiresConfirmation()),
    ];
    Hata::pages()->add(RowActionsByPathPage::class);

    $page = Livewire::test(RowActionsByPathPage::class)->rowAction('add', 'rows');
    $page->rowAction('delete', 'rows', 0)->assertCount('mountedActions', 1)->assertCount('data.rows', 1);
    $page->call('callMountedAction')->assertCount('data.rows', 0)->assertCount('mountedActions', 0);
});

it('draws a list\'s row actions disabled, with their tooltip and colour, as any action button', function () {
    TabbedFormPage::$components = [
        Repeater::make('rows')->schema([TextInput::make('title')])->cloneable()
            ->addAction(fn (Action $action) => $action->color('primary')->tooltip('Add a row of the list'))
            ->cloneAction(fn (Action $action) => $action->disabled()->tooltip('Copies are off'))
            ->reorderAction(fn (Action $action) => $action->disabled()),
    ];
    RowActionsByPathPage::$state = ['rows' => [['title' => 'One'], ['title' => 'Two']]];
    Hata::pages()->add(RowActionsByPathPage::class);

    $html = Livewire::test(RowActionsByPathPage::class)->html();
    RowActionsByPathPage::$state = null;

    // Add: primary, with its tooltip, still mounting `add`
    expect($html)->toContain('Add a row of the list')
        ->toMatch('/<button[^>]*bg-\[var\(--color-accent\)\][^>]*wire:click="mountAction\(&#039;add&#039;[^>]*data-test="repeater-rows-add"/s')
        // Duplicate: disabled, its reason in its place, never a click
        ->toContain('Copies are off')
        ->not->toContain('mountAction(\'clone\'')
        // reorder: its arrows disabled, and no drag
        ->not->toContain('sortableRows(')
        ->not->toContain('mountAction(\'reorder\'');
});
