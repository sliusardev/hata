<?php

use App\Models\User;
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
    $page = rowsPage()->call('toggleRow', 'rows', 0)->call('addRow', 'rows');
    $rows = $page->get('data.rows');

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['_key'])->toBeString()->toHaveLength(10)
        ->and($page->get('foldedRows'))->not->toHaveKey($rows[0]['_key']);
});

it('moves a row with its values and its key', function () {
    $page = rowsPage()->call('addRow', 'rows')->call('addRow', 'rows')
        ->set('data.rows.0.title', 'First')
        ->set('data.rows.1.title', 'Second');
    [$first, $second] = $page->get('data.rows');

    $page->call('moveRow', 'rows', 0, 1);

    expect($page->get('data.rows'))->toBe([$second, $first]);
});

it('changes nothing and throws nothing for a path or an index that is not a list\'s', function (string $method, array $arguments) {
    $page = rowsPage()->call('addRow', 'rows')->set('data.rows.0.title', 'Kept');
    $before = $page->get('data');
    $folded = $page->get('foldedRows');

    $page->call($method, ...$arguments)->assertOk();

    expect($page->get('data'))->toBe($before)
        ->and($page->get('foldedRows'))->toBe($folded);
})->with([
    'an index past the end' => ['removeRow', ['rows', 5]],
    'a negative index' => ['moveRow', ['rows', -1, 1]],
    'a move past the end' => ['moveRow', ['rows', 0, 1]],
    'a field that is no list' => ['addRow', ['title']],
    'a row\'s field' => ['addRow', ['rows.0.title']],
    'a list a row does not hold' => ['addRow', ['rows.0.items']],
    'a field the form does not declare' => ['addRow', ['nope']],
    'the state path' => ['addRow', ['data.rows']],
    'a kind of block' => ['addRow', ['rows', 'hero']],
    'a fold past the end' => ['toggleRow', ['rows', 3]],
    'a clone of a list that is not cloneable' => ['cloneRow', ['rows', 0]],
]);

it('adds no row past maxItems()', function () {
    $page = rowsPage()->call('addRow', 'rows')->call('addRow', 'rows')->call('addRow', 'rows')->call('addRow', 'rows');

    expect($page->get('data.rows'))->toHaveCount(3)
        ->and($page->html())->not->toContain('data-test="repeater-rows-add"');
});

it('duplicates a row of a cloneable list right after it, with a new key, and not past maxItems()', function () {
    $page = rowsPage(cloneable: true)->call('addRow', 'rows')->call('addRow', 'rows')
        ->set('data.rows.0.title', 'First')
        ->set('data.rows.0.city', 'Kyiv')
        ->assertSeeHtml('data-test="repeater-rows-clone-0"')
        ->call('cloneRow', 'rows', 0);
    [$first, $copy] = $page->get('data.rows');

    expect($page->get('data.rows'))->toHaveCount(3)
        ->and($copy['_key'])->not->toBe($first['_key'])
        ->and(array_diff_key($copy, ['_key' => true]))->toBe(array_diff_key($first, ['_key' => true]));

    $page->call('cloneRow', 'rows', 0)->assertDontSeeHtml('data-test="repeater-rows-clone-0"');

    expect($page->get('data.rows'))->toHaveCount(3);
});

it('folds a row to its header and opens it again', function () {
    $page = rowsPage()->call('addRow', 'rows')->set('data.rows.0.title', 'Roofs');
    $key = $page->get('data.rows.0._key');

    $page->call('toggleRow', 'rows', 0)
        ->assertSeeHtml('data-test="repeater-rows-row-0"')
        ->assertDontSeeHtml('data-test="field-rows-0-title"')
        ->assertSeeText('Row 1 · Roofs');

    expect($page->get('foldedRows'))->toBe([$key => true]);

    $page->call('toggleRow', 'rows', 0)->assertSeeHtml('data-test="field-rows-0-title"');

    expect($page->get('foldedRows'))->toBe([]);
});

it('starts a collapsed() list folded, and leaves a list that is not collapsible() open', function () {
    TabbedFormPage::$components = [Repeater::make('rows')->schema([TextInput::make('title')])->collapsed()];
    RowActionsByPathPage::$state = ['rows' => [['title' => 'a'], ['title' => 'b']]];
    Hata::pages()->add(RowActionsByPathPage::class);

    $page = Livewire::test(RowActionsByPathPage::class)->assertDontSeeHtml('data-test="field-rows-0-title"');

    expect(array_keys($page->get('foldedRows')))->toBe(array_column($page->get('data.rows'), '_key'));

    $page->call('addRow', 'rows')->assertSeeHtml('data-test="field-rows-2-title"');

    TabbedFormPage::$components = [Repeater::make('rows')->schema([TextInput::make('title')])->collapsed()->collapsible(false)];
    $fixed = Livewire::test(RowActionsByPathPage::class)->call('toggleRow', 'rows', 0);

    expect($fixed->get('foldedRows'))->toBe(array_fill_keys(array_column($fixed->get('data.rows'), '_key'), true))
        ->and($fixed->html())->toContain('data-test="field-rows-0-title"')
        ->not->toContain('data-test="repeater-rows-toggle-0"');
});

it('refuses every row action but the fold in a read-only form', function () {
    RowActionsByPathPage::$state = ['rows' => [['title' => 'a'], ['title' => 'b']]];
    $page = rowsPage(cloneable: true, page: RowActionsByPathReadOnlyPage::class);
    $before = $page->get('data');

    $page->assertSeeHtml('data-test="field-rows-0-title"')
        ->call('addRow', 'rows')
        ->call('removeRow', 'rows', 0)
        ->call('moveRow', 'rows', 0, 1)
        ->call('cloneRow', 'rows', 0)
        ->call('toggleRow', 'rows', 0)
        ->assertDontSeeHtml('data-test="field-rows-0-title"')
        ->assertSeeHtml('data-test="field-rows-1-title"')
        ->assertDontSeeHtml('data-test="repeater-rows-add"');

    expect($page->get('data'))->toBe($before)
        ->and($page->get('foldedRows'))->toBe([$before['rows'][0]['_key'] => true]);
});

it('refuses every row action on a list the form hides or disables, a disabled one still folding', function (Closure $configure, bool $folds) {
    TabbedFormPage::$components = [$configure(Repeater::make('rows')->schema([TextInput::make('title')])->cloneable())];
    RowActionsByPathPage::$state = ['rows' => [['title' => 'a'], ['title' => 'b']]];
    Hata::pages()->add(RowActionsByPathPage::class);
    $page = Livewire::test(RowActionsByPathPage::class);
    $before = $page->get('data');

    $page->call('addRow', 'rows')
        ->call('removeRow', 'rows', 0)
        ->call('moveRow', 'rows', 0, 1)
        ->call('cloneRow', 'rows', 0)
        ->call('toggleRow', 'rows', 0)
        ->assertOk();

    // a disabled list is drawn read-only, so it folds; a hidden one is not drawn
    expect($page->get('data'))->toBe($before)
        ->and($page->get('foldedRows'))->toBe($folds ? [$before['rows'][0]['_key'] => true] : []);
})->with([
    'hidden' => [fn (Repeater $rows): Repeater => $rows->hidden(), false],
    'disabled' => [fn (Repeater $rows): Repeater => $rows->disabled(), true],
]);
