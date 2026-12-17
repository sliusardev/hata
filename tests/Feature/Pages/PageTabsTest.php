<?php

use App\Models\User;
use Hata\Forms\Components\Tab as FormTab;
use Hata\Forms\Components\Tabs;
use Hata\Forms\Components\TextInput;
use Hata\Hata;
use Hata\Pages\Page;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\ViewException;
use Livewire\Livewire;
use Tests\Fixtures\Pages\ArrayReportRecord;
use Tests\Fixtures\Resources\Machine;

/**
 * A page of the machines with a tab of the strong ones, counted.
 */
class PageTabsTestMachinesPage extends Page
{
    public static string $model = Machine::class;

    public function key(): string
    {
        return 'tabbed-machines';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function table(): array
    {
        return [TextColumn::make('name')];
    }

    public function getTabs(): array
    {
        return [
            'strong' => Tab::make('Strong')->modifyQueryUsing(fn (Builder $query) => $query->where('power', '>', 100))->badge(),
        ];
    }
}

/**
 * A page of array records that narrows them by the open tab itself.
 */
class PageTabsTestArrayPage extends Page
{
    public static string $model = ArrayReportRecord::class;

    /**
     * Whether the tab of themes counts its records (refused).
     */
    public static bool $countsThemes = false;

    /**
     * Whether the page adds a trash tab (refused: an array has no trash).
     */
    public static bool $trash = false;

    public function key(): string
    {
        return 'tabbed-array';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function table(): array
    {
        return [TextColumn::make('name')];
    }

    public function getTabs(): array
    {
        return [
            'themes' => self::$countsThemes ? Tab::make('Themes')->badge() : Tab::make('Themes')->badge(1),
            ...(self::$trash ? ['bin' => Tab::trash()] : []),
        ];
    }

    public function records(): array
    {
        $rows = [
            'cedar' => ['name' => 'Cedar', 'kind' => 'theme'],
            'ember' => ['name' => 'Ember', 'kind' => 'plugin'],
        ];

        return $this->activeTab === 'themes' ? array_filter($rows, fn (array $row): bool => $row['kind'] === 'theme') : $rows;
    }
}

/**
 * A page with a form only.
 */
class PageTabsTestFormPage extends Page
{
    public function key(): string
    {
        return 'tabbed-form-only';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function form(): array
    {
        return [TextInput::make('a')];
    }

    public function save(): void
    {
        $this->form->getState();
    }
}

/**
 * The machines' page with a form whose tabs keep theirs under `?tab=` too.
 */
class PageTabsTestClashPage extends PageTabsTestMachinesPage
{
    public function key(): string
    {
        return 'tabbed-clash';
    }

    public function form(): array
    {
        return [Tabs::make('Sections')->tabs([FormTab::make('One')->schema([TextInput::make('a')])])->persistTabInQueryString()];
    }

    public function save(): void
    {
        $this->form->getState();
    }
}

/**
 * The exception a page's mount throws, out of the view `Livewire::test()` mounts it in.
 */
function pageTabsError(string $page): ?Throwable
{
    try {
        Livewire::test($page);
    } catch (ViewException $exception) {
        return $exception->getPrevious();
    }

    return null;
}

beforeEach(function () {
    seedRolesAndPermissions();
    PageTabsTestArrayPage::$countsThemes = false;
    PageTabsTestArrayPage::$trash = false;
    Hata::pages()->add(PageTabsTestMachinesPage::class)->add(PageTabsTestArrayPage::class)->add(PageTabsTestFormPage::class)->add(PageTabsTestClashPage::class);
    test()->actingAs(User::factory()->withPermissions(['admin.access'])->create());
});

function tabbedMachine(string $name, int $power): Machine
{
    $machine = new Machine;
    $machine->forceFill(['name' => $name, 'power' => $power])->save();

    return $machine;
}

it('draws tabs over a page\'s table of a query, counted in one query', function () {
    tabbedMachine('Tractor', 300);
    tabbedMachine('Mower', 20);

    $page = Livewire::test(PageTabsTestMachinesPage::class)
        ->assertSeeHtml('data-test="tab-all"')
        ->assertSeeHtml('data-test="tab-strong"')
        ->assertSee(['Tractor', 'Mower']);

    expect(array_keys($page->instance()->tabs()))->toBe(['all', 'strong'])
        ->and($page->instance()->tabCounts())->toBe(['all' => 2, 'strong' => 1]);

    $page->set('activeTab', 'strong')->assertSee('Tractor')->assertDontSee('Mower');

    Livewire::withQueryParams(['tab' => 'strong'])->test(PageTabsTestMachinesPage::class)->assertSet('activeTab', 'strong')->assertDontSee('Mower');
    Livewire::withQueryParams(['tab' => 'nope'])->test(PageTabsTestMachinesPage::class)->assertSet('activeTab', 'all')->assertSee('Mower');
});

it('lets a module change a page\'s tabs', function () {
    Hata::tabs('pages.tabbed-machines')->remove('all');

    $page = Livewire::test(PageTabsTestMachinesPage::class);

    expect(array_keys($page->instance()->tabs()))->toBe(['strong'])
        // one tab: no tab bar, the tab still narrows
        ->and($page->instance()->tabCounts())->toBe([]);
    $page->assertDontSeeHtml('data-test="tab-strong"');
});

it('lets a page of records() read the open tab', function () {
    $page = Livewire::test(PageTabsTestArrayPage::class)
        ->assertSee(['Cedar', 'Ember'])
        ->assertSeeHtml('data-test="tab-badge-themes"')
        // the built-in All is not counted on an array table
        ->assertDontSeeHtml('data-test="tab-badge-all"');

    $page->set('activeTab', 'themes')->assertSee('Cedar')->assertDontSee('Ember');
});

it('refuses a counted tab on a page of records()', function () {
    PageTabsTestArrayPage::$countsThemes = true;

    $error = pageTabsError(PageTabsTestArrayPage::class);

    expect($error)->toBeInstanceOf(LogicException::class)
        ->and($error?->getMessage())->toContain('The page [tabbed-array] shows records(), so its tab [themes] cannot count its records');
});

it('refuses a trash tab on a page of records()', function () {
    PageTabsTestArrayPage::$trash = true;

    expect(pageTabsError(PageTabsTestArrayPage::class)?->getMessage())->toContain('The tab [bin] of [pages.tabbed-array] is a Tab::trash(), but its records have no trash');
});

it('gives a page without a table no tabs, whatever a module adds', function () {
    Hata::tabs('pages.*')->add('extra', fn (): Tab => Tab::make('Extra'));

    $page = Livewire::withQueryParams(['tab' => 'extra'])->test(PageTabsTestFormPage::class)->assertOk()->assertDontSeeHtml('data-test="tab-extra"');

    expect($page->instance()->tabs())->toBe([])
        // the address is left as it is (a form's tabs may keep theirs there)
        ->and($page->get('activeTab'))->toBe('extra');
});

it('refuses table tabs and form tabs under one query string key', function () {
    expect(pageTabsError(PageTabsTestClashPage::class)?->getMessage())->toContain('The page [tabbed-clash] has table tabs, which keep the open tab under the query string key [tab]');
});
