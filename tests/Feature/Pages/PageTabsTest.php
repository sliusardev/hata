<?php

use App\Models\User;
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

beforeEach(function () {
    seedRolesAndPermissions();
    PageTabsTestArrayPage::$countsThemes = false;
    Hata::pages()->add(PageTabsTestMachinesPage::class)->add(PageTabsTestArrayPage::class);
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

    try {
        Livewire::test(PageTabsTestArrayPage::class);
        $error = null;
    } catch (ViewException $exception) {
        // Livewire::test() mounts the page in a view
        $error = $exception->getPrevious();
    }

    expect($error)->toBeInstanceOf(LogicException::class)
        ->and($error?->getMessage())->toContain('The page [tabbed-array] shows records(), so its tab [themes] cannot count its records');
});
