<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Actions\ActionGroup;
use Hata\Hata;
use Hata\Pages\Page;
use Livewire\Component;
use Livewire\Livewire;

/**
 * A page whose header actions a test chooses (`$actions`), for the page header's buttons and its one "⋮" menu.
 */
class HeaderMenuPage extends Page
{
    /**
     * @var (Closure(): list<Action|ActionGroup>)|null
     */
    public static ?Closure $actions = null;

    public ?string $ran = null;

    public function key(): string
    {
        return 'header-menu';
    }

    public function title(): string
    {
        return 'Header menu';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function getHeaderActions(): array
    {
        return static::$actions !== null ? (static::$actions)() : [];
    }
}

/**
 * A Livewire component drawing only the page header with the slots a test gives (`$markup`), no header actions.
 */
class HeaderSlotsComponent extends Component
{
    public static string $markup = '';

    public function render(): string
    {
        return '<div><x-hata::admin.page-header heading="Record" :width-toggle="false">'.static::$markup.'</x-hata::admin.page-header></div>';
    }
}

beforeEach(function () {
    seedRolesAndPermissions();
    HeaderMenuPage::$actions = null;
    Hata::pages()->add(HeaderMenuPage::class);
    test()->actingAs(User::factory()->withPermissions(['admin.access'])->create());
});

afterEach(function () {
    HeaderMenuPage::$actions = null;
});

/**
 * An action that notes its name on the page when it runs.
 */
function headerMenuAction(string $name): Action
{
    return Action::make($name)->action(function (HeaderMenuPage $livewire) use ($name): void {
        $livewire->ran = $name;
    });
}

/**
 * The header's actions as drawn: `buttons` (from the actions' row up to the "⋮"), `menu` (the "⋮" and its items),
 * `more` (the "⋮" dropdown's opening tag) and `row` (the actions row's opening tag).
 *
 * @return array{buttons: string, menu: string, more: string, row: string}
 */
function headerMenuParts(string $html): array
{
    $start = (int) strpos($html, 'data-test="page-header-actions"');
    $more = strpos($html, 'data-test="header-more"', $start);
    preg_match('/<div\b[^>]*data-test="page-header-actions"[^>]*>/', $html, $row);
    preg_match('/<ui-dropdown\b[^>]*data-test="header-more"[^>]*>/', $html, $dropdown);

    return [
        'buttons' => substr($html, $start, ($more === false ? strlen($html) : $more) - $start),
        'menu' => $more === false ? '' : substr($html, $more),
        'more' => $dropdown[0] ?? '',
        'row' => $row[0] ?? '',
    ];
}

/**
 * The opening tag of the element whose `data-test` is given, within `$html`.
 */
function headerMenuTag(string $html, string $test): string
{
    preg_match('/<[a-z-]+\b(?:(?!>).)*data-test="'.preg_quote($test, '/').'"(?:(?!>).)*>/s', $html, $match);

    return $match[0] ?? '';
}

/**
 * Whether the button of the given `data-test` is hidden below `sm` (its wrapper's `max-sm:hidden`: folded into "⋮").
 */
function headerMenuFolded(string $buttons, string $test): bool
{
    return (bool) preg_match('/<div class="contents max-sm:hidden">(?:(?!<\/div>|<div class="contents).)*?data-test="'.preg_quote($test, '/').'"/s', $buttons);
}

function headerMenuHtml(): string
{
    return Livewire::test(HeaderMenuPage::class)->html();
}

it('keeps a single action a button, with no "⋮"', function () {
    HeaderMenuPage::$actions = fn (): array => [headerMenuAction('ping')];

    $parts = headerMenuParts(headerMenuHtml());

    expect($parts['row'])->toContain('data-expanded')->not->toContain('data-collapsed')
        ->and($parts['buttons'])->toContain('data-test="header-action-ping"')
        ->and($parts['menu'])->toBe('');
});

it('folds the actions into "⋮" on a phone: each a button from sm up and an item of "⋮" below', function () {
    HeaderMenuPage::$actions = fn (): array => [headerMenuAction('ping'), headerMenuAction('pong')];

    $parts = headerMenuParts(headerMenuHtml());

    expect($parts['row'])->toContain('data-collapsed')->not->toContain('data-expanded')
        // the "⋮" on a phone only, as nothing is always in it
        ->and($parts['more'])->toContain('sm:hidden')
        ->and($parts['buttons'])->toContain('data-test="header-action-ping"')->toContain('data-test="header-action-pong"')
        ->and(headerMenuFolded($parts['buttons'], 'header-action-ping'))->toBeTrue()
        ->and(headerMenuTag($parts['menu'], 'header-menu-action-ping'))->toContain('sm:hidden')
        ->and(headerMenuTag($parts['menu'], 'header-menu-action-pong'))->toContain('sm:hidden')
        // each item mounts the same action as its button, with the header's context
        ->toContain('mountAction(&#039;pong&#039;, {}, JSON.parse(&#039;{\u0022placement\u0022:\u0022header\u0022}&#039;))');

    Livewire::test(HeaderMenuPage::class)->call('mountAction', 'pong', [], ['placement' => 'header'])->assertSet('ran', 'pong');
});

it('never folds a primary action', function () {
    HeaderMenuPage::$actions = fn (): array => [headerMenuAction('publish')->color('primary'), headerMenuAction('ping')];

    $parts = headerMenuParts(headerMenuHtml());

    expect($parts['row'])->toContain('data-collapsed')
        ->and($parts['buttons'])->toContain('data-test="header-action-publish"')
        ->and(headerMenuFolded($parts['buttons'], 'header-action-publish'))->toBeFalse()
        ->and(headerMenuFolded($parts['buttons'], 'header-action-ping'))->toBeTrue()
        ->and($parts['menu'])->not->toContain('publish')
        ->toContain('data-test="header-menu-action-ping"');
});

it('draws an action inMenu() only as an item of "⋮", on every width, with its own data-test', function () {
    HeaderMenuPage::$actions = fn (): array => [headerMenuAction('archive')->inMenu()];

    $html = headerMenuHtml();
    $parts = headerMenuParts($html);

    expect($parts['row'])->toContain('data-expanded')
        ->and($parts['more'])->not->toBe('')->not->toContain('sm:hidden')
        ->and($parts['buttons'])->not->toContain('archive')
        ->and(substr_count($html, 'data-test="header-action-archive"'))->toBe(1)
        ->and(headerMenuTag($parts['menu'], 'header-action-archive'))->toStartWith('<button')->not->toContain('sm:hidden')
        ->and($parts['menu'])->not->toContain('data-test="header-menu-action-archive"');

    Livewire::test(HeaderMenuPage::class)->call('mountAction', 'archive', [], ['placement' => 'header'])->assertSet('ran', 'archive');
});

it('keeps an action inMenu(false) a button on every width, never in "⋮"', function () {
    HeaderMenuPage::$actions = fn (): array => [headerMenuAction('ping')->inMenu(false), headerMenuAction('pong'), headerMenuAction('archive')->inMenu()];

    $parts = headerMenuParts(headerMenuHtml());

    expect($parts['row'])->toContain('data-collapsed')
        ->and($parts['buttons'])->toContain('data-test="header-action-ping"')
        ->and(headerMenuFolded($parts['buttons'], 'header-action-ping'))->toBeFalse()
        ->and(headerMenuFolded($parts['buttons'], 'header-action-pong'))->toBeTrue()
        ->and($parts['menu'])->not->toContain('ping')
        ->toContain('data-test="header-menu-action-pong"')
        ->toContain('data-test="header-action-archive"')
        ->and(Action::make('x')->getInMenu())->toBeNull()
        ->and(Action::make('x')->inMenu()->getInMenu())->toBeTrue()
        ->and(Action::make('x')->inMenu(false)->getInMenu())->toBeFalse();
});

it('lists the folded actions first, a phone-only line, then those always in "⋮"', function () {
    HeaderMenuPage::$actions = fn (): array => [headerMenuAction('archive')->inMenu(), headerMenuAction('ping'), headerMenuAction('pong')];

    $menu = headerMenuParts(headerMenuHtml())['menu'];
    $ping = strpos($menu, 'data-test="header-menu-action-ping"');
    $pong = strpos($menu, 'data-test="header-menu-action-pong"');
    $line = strpos($menu, 'data-test="header-more-line-phone"');
    $archive = strpos($menu, 'data-test="header-action-archive"');

    expect($ping)->toBeInt()
        ->and($pong)->toBeGreaterThan($ping)
        ->and($line)->toBeGreaterThan($pong)
        ->and($archive)->toBeGreaterThan($line)
        ->and(headerMenuTag($menu, 'header-more-line-phone'))->toContain('class="sm:hidden"')
        ->and(substr_count($menu, 'data-flux-menu-separator'))->toBe(1);

    // nothing folds with a single item besides those always in "⋮": no line
    HeaderMenuPage::$actions = fn (): array => [headerMenuAction('archive')->inMenu(), headerMenuAction('erase')->inMenu()];

    expect(headerMenuParts(headerMenuHtml())['menu'])->not->toContain('data-flux-menu-separator');
});

it('merges a header ActionGroup in its "⋮" look into the one menu, set apart, and keeps a button() group a group', function () {
    HeaderMenuPage::$actions = fn (): array => [
        headerMenuAction('archive')->inMenu(),
        ActionGroup::make([headerMenuAction('copy'), headerMenuAction('move')]),
    ];

    $html = headerMenuHtml();
    $parts = headerMenuParts($html);

    expect(ActionGroup::make([])->mergesIntoHeaderMenu())->toBeTrue()
        ->and(ActionGroup::make([])->button()->mergesIntoHeaderMenu())->toBeFalse()
        ->and(ActionGroup::make([])->dropdown(false)->mergesIntoHeaderMenu())->toBeFalse()
        // no dropdown of its own: its actions are items of the header's "⋮", on every width
        ->and(substr_count($html, '<ui-dropdown'))->toBe(1)
        ->and($parts['more'])->not->toContain('sm:hidden')
        ->and($parts['buttons'])->not->toContain('copy')
        ->and(headerMenuTag($parts['menu'], 'action-copy'))->not->toContain('sm:hidden')
        ->and($parts['menu'])->toContain('data-test="action-move"')
        // set apart from the action before it
        ->and(strpos($parts['menu'], 'data-flux-menu-separator'))->toBeGreaterThan(strpos($parts['menu'], 'data-test="header-action-archive"'))
        ->toBeLessThan(strpos($parts['menu'], 'data-test="action-copy"'));

    Livewire::test(HeaderMenuPage::class)->call('mountAction', 'move', [], ['placement' => 'header'])->assertSet('ran', 'move');

    HeaderMenuPage::$actions = fn (): array => [
        headerMenuAction('archive')->inMenu(),
        ActionGroup::make([headerMenuAction('copy'), headerMenuAction('move')])->label('Tools')->button(),
    ];

    $html = headerMenuHtml();
    $parts = headerMenuParts($html);

    // its own dropdown in the actions' row, and the header's "⋮" for the rest
    expect(substr_count($html, '<ui-dropdown'))->toBe(2)
        ->and($parts['buttons'])->toContain('Tools')->toContain('data-test="action-copy"');
});

it('counts the page\'s own menu items and buttons from the slots', function () {
    $render = function (string $slots): array {
        HeaderSlotsComponent::$markup = $slots;

        return headerMenuParts(Livewire::test(HeaderSlotsComponent::class)->html());
    };

    // a Save and an item by the width: the item folds into "⋮" on a phone
    $parts = $render('<x-slot:actions><button data-test="save">Save</button></x-slot:actions><x-slot:menu :auto="1"><span data-test="slot-item">Card</span></x-slot:menu>');

    expect($parts['row'])->toContain('data-collapsed')
        ->and($parts['more'])->toContain('sm:hidden')
        ->and($parts['menu'])->toContain('data-test="slot-item"')->not->toContain('data-test="save"');

    // an item always in "⋮": the "⋮" on every width, nothing folds
    $parts = $render('<x-slot:actions><button data-test="save">Save</button></x-slot:actions><x-slot:menu :always="1"><span data-test="slot-item">Card</span></x-slot:menu>');

    expect($parts['row'])->toContain('data-expanded')
        ->and($parts['more'])->not->toBe('')->not->toContain('sm:hidden');

    // a single item by the width, and nothing else: it stays a button, no "⋮"
    $parts = $render('<x-slot:actions :primary="0"><button data-test="card">Card</button></x-slot:actions><x-slot:menu :auto="1"><span data-test="slot-item">Card</span></x-slot:menu>');

    expect($parts['row'])->toContain('data-expanded')
        ->and($parts['more'])->toBe('');
});
