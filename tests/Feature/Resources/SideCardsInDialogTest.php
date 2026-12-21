<?php

use App\Models\User;
use Hata\Actions\DeleteAction;
use Hata\Enums\EntryState;
use Hata\Enums\EntryStatus;
use Hata\Hata;
use Hata\Resources\Resources;
use Hata\Support\Admin\Forms\FormCard;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Forms\PersonalExtension;
use Tests\Fixtures\Resources\Dealer;
use Tests\Fixtures\Resources\DealerResource;
use Tests\Fixtures\Resources\Product;
use Tests\Fixtures\Resources\ProductResource;

/**
 * The products (translatable, publishing, with a trash) with the side cards where a test puts them.
 */
class DialogProductResource extends ProductResource
{
    /**
     * @var 'aside'|'modal'|'menu'
     */
    public static string $publication = 'modal';

    /**
     * @var 'aside'|'modal'|'menu'
     */
    public static string $language = 'modal';

    /**
     * @var array<array-key, mixed>
     */
    public static array $headerActions = [];

    public function key(): string
    {
        return 'dialog-products';
    }

    public function publicationPlacement(): string
    {
        return static::$publication;
    }

    public function languagePlacement(): string
    {
        return static::$language;
    }

    public function getHeaderActions(string $page): array
    {
        return $page === 'edit' ? static::$headerActions : [];
    }
}

beforeEach(function () {
    seedRolesAndPermissions();
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
    DialogProductResource::$publication = 'modal';
    DialogProductResource::$language = 'modal';
    DialogProductResource::$headerActions = [];
    app(Resources::class)->register(new ProductResource);
    app(Resources::class)->register(new DialogProductResource);
    app(Resources::class)->register(new DealerResource);
    Cache::put('resources.prune_trash.dialog-products', true, now()->addHour());
});

afterEach(function () {
    DealerResource::$placement = 'title';
    DialogProductResource::$headerActions = [];
});

/**
 * @param  list<string>  $actions
 */
function dialogEditor(array $actions = ['view', 'create', 'edit', 'delete']): User
{
    $user = User::factory()->withPermissions(['admin.access', ...collect(['products', 'dialog-products', 'dealers', 'machines'])->crossJoin($actions)->map(fn (array $pair): string => implode('.', $pair))->all()])->create();
    test()->actingAs($user);

    return $user;
}

/**
 * @param  array<string, mixed>  $more
 */
function dialogProduct(string $name, array $more = []): Product
{
    /** @var Product */
    return Product::query()->create(['name' => $name, 'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)), 'search_index' => mb_strtolower($name), 'locale' => 'en', ...$more]);
}

function dialogCreate(string $resource = 'dialog-products'): Testable
{
    return Livewire::test('hata::admin.resources.create', ['resource' => $resource]);
}

function dialogEdit(int $id, string $resource = 'dialog-products'): Testable
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => $resource, 'record' => $id]);
}

/**
 * The record form's header actions: `buttons` (the actions' row up to the "⋮"), `menu` (the "⋮" and its items, up
 * to the form), `more` (the "⋮" dropdown's opening tag) and `row` (the actions row's opening tag).
 *
 * @return array{buttons: string, menu: string, more: string, row: string}
 */
function dialogHeader(string $html): array
{
    $start = (int) strpos($html, 'data-test="page-header-actions"');
    $end = (int) strpos($html, '<form id="record-form"');
    $more = strpos($html, 'data-test="header-more"', $start);
    preg_match('/<div\b[^>]*data-test="page-header-actions"[^>]*>/', $html, $row);
    preg_match('/<ui-dropdown\b[^>]*data-test="header-more"[^>]*>/', $html, $dropdown);

    return [
        'buttons' => substr($html, $start, ($more === false || $more > $end ? $end : $more) - $start),
        'menu' => $more === false || $more > $end ? '' : substr($html, $more, $end - $more),
        'more' => $dropdown[0] ?? '',
        'row' => $row[0] ?? '',
    ];
}

/**
 * The record form itself, `<form id="record-form">` to its end.
 */
function dialogForm(string $html): string
{
    preg_match('/<form id="record-form".*?<\/form>/s', $html, $form);

    return $form[0] ?? '';
}

/**
 * The opening tag of the element whose `data-test` is given.
 */
function dialogTag(string $html, string $test): string
{
    preg_match('/<[a-z-]+\b(?:(?!>).)*data-test="'.preg_quote($test, '/').'"(?:(?!>).)*>/s', $html, $match);

    return $match[0] ?? '';
}

/**
 * The marker that opens a flyout after a refused save with an error of its card.
 */
function dialogReopens(string $html, string $name, int $round = 1): bool
{
    return (bool) preg_match('/<span hidden wire:key="record-side-'.preg_quote($name, '/').'-errors-'.$round.'-[0-9a-f]{32}" x-init="\$flux\.modal\(\'record-side-'.preg_quote($name, '/').'\'\)\.show\(\)"><\/span>/', $html);
}

it('keeps the side cards in the side column by default', function () {
    dialogEditor();
    $drill = dialogProduct('Drill');

    $html = dialogEdit($drill->id, 'products')->html();

    expect(strpos($html, 'data-test="publication-card"'))->toBeGreaterThan(strpos($html, 'data-test="form-side"'))
        ->and(strpos($html, 'data-test="translations-card"'))->toBeGreaterThan(strpos($html, 'data-test="form-side"'))
        ->and($html)->toContain('data-test="record-state-draft"')
        ->not->toContain('data-test="side-buttons"')
        ->not->toContain('data-test="side-modal-')
        ->not->toContain('data-test="menu-side-');
});

it('opens the Publication and language cards in flyouts from header buttons before Save, showing their summaries', function () {
    dialogEditor();
    $drill = dialogProduct('Drill');

    $html = dialogEdit($drill->id)->html();
    $header = dialogHeader($html);
    $form = dialogForm($html);

    expect($header['buttons'])->toContain('data-test="side-buttons"')
        ->and(strpos($header['buttons'], 'data-test="side-button-publication"'))->toBeLessThan(strpos($header['buttons'], 'data-test="save-record"'))
        ->and(strpos($header['buttons'], 'data-test="side-button-language"'))->toBeLessThan(strpos($header['buttons'], 'data-test="save-record"'))
        // the state on the button, the others drawn hidden for the browser to switch
        ->and(dialogTag($header['buttons'], 'side-button-publication-draft'))->not->toContain('display: none')
        ->and(dialogTag($header['buttons'], 'side-button-publication-published'))->toContain('display: none')
        ->and(dialogTag($header['buttons'], 'side-button-publication-scheduled'))->toContain('display: none')
        ->and($header['buttons'])->toMatch('/data-test="side-button-language".*?<span class="uppercase">en<\/span>/s')
        // the cards in their flyouts, inside the form, so its Save saves them
        ->and($form)->toContain('data-test="side-modal-publication"')->toContain('data-test="side-modal-language"')
        ->and(strpos($form, 'data-test="publication-card"'))->toBeGreaterThan(strpos($form, 'data-test="side-modal-publication"'))
        ->and(strpos($form, 'data-test="translations-card"'))->toBeGreaterThan(strpos($form, 'data-test="side-modal-language"'))
        ->and($form)->toContain('wire:model="publication.status"')
        // drawn there without their frame or folding
        ->and(dialogTag($form, 'publication-card'))->not->toContain('data-collapsible')
        // nothing else in the side column: none, and the Draft badge gives way to the button
        ->and($html)->not->toContain('data-test="form-side"')
        ->not->toContain('data-test="record-state-draft"');

    $scheduled = dialogProduct('Saw', ['status' => EntryStatus::Published, 'published_at' => now()->addWeek()]);
    $html = dialogEdit($scheduled->id)->html();

    expect($html)->not->toContain('data-test="record-state-scheduled"')
        ->and(dialogTag($html, 'side-button-publication-scheduled'))->not->toContain('display: none');
});

it('saves the flyout\'s values with the form\'s Save', function () {
    dialogEditor();
    $drill = dialogProduct('Drill');

    dialogEdit($drill->id)
        ->assertSet('publication.status', 'draft')
        ->set('publication.status', 'published')
        ->call('save')
        ->assertHasNoErrors();

    expect($drill->fresh()?->state())->toBe(EntryState::Published);

    dialogCreate()
        ->set('data.name', 'Plane')
        ->set('data.slug', 'plane')
        ->set('publication.status', 'draft')
        ->call('save')
        ->assertHasNoErrors();

    expect(Product::query()->where('slug', 'plane')->sole()->state())->toBe(EntryState::Draft);
});

it('opens the flyout again after each refused save with an error of its card', function () {
    // a creator may not publish: a forged status is the Publication card's error
    dialogEditor(['view', 'create']);

    $page = dialogCreate()->set('data.name', 'Plane')->set('data.slug', 'plane');

    expect(dialogReopens($page->html(), 'publication'))->toBeFalse();

    $page->set('publication.status', 'published')->call('save')->assertHasErrors('publication.status');

    expect(dialogReopens($page->html(), 'publication'))->toBeTrue()
        ->and(dialogReopens($page->html(), 'language'))->toBeFalse();

    $page->call('save')->assertHasErrors('publication.status');

    expect(dialogReopens($page->html(), 'publication', 2))->toBeTrue();
});

it('opens the Address card in a flyout from a header button showing the slug, and saves it with the form', function () {
    dialogEditor();
    DealerResource::$placement = 'modal';

    $html = dialogCreate('dealers')->html();
    $header = dialogHeader($html);

    expect($header['buttons'])->toContain('data-test="side-button-address"')
        ->toContain(__('hata::resources.form.side_modal.no_address'))
        ->and(dialogForm($html))->toContain('data-test="side-modal-address"')
        ->and(strpos($html, 'data-test="resource-address"'))->toBeGreaterThan(strpos($html, 'data-test="side-modal-address"'))
        ->and(substr_count($html, 'data-test="resource-slug"'))->toBe(1)
        ->and($html)->not->toContain('data-test="form-side"');

    dialogCreate('dealers')
        ->set('data.name', 'Acme')
        ->set('address.slug', 'acme-tools')
        ->call('save')
        ->assertHasNoErrors();

    $dealer = Dealer::query()->sole();

    expect($dealer->slug)->toBe('acme-tools')
        ->and(dialogHeader(dialogEdit($dealer->id, 'dealers')->html())['buttons'])->toContain('/acme-tools');

    $page = dialogCreate('dealers')->set('data.name', 'Bolt')->set('address.slug', 'Bad Slug')->call('save')->assertHasErrors('address.slug');

    expect(dialogReopens($page->html(), 'address'))->toBeTrue();
});

it('offers a card placed in the menu only as an item of "⋮" on every width, opening the same flyout', function () {
    dialogEditor();
    DealerResource::$placement = 'menu';
    DialogProductResource::$publication = 'menu';
    DialogProductResource::$language = 'menu';

    $html = dialogCreate('dealers')->html();
    $header = dialogHeader($html);

    expect($header['buttons'])->not->toContain('data-test="side-buttons"')
        ->not->toContain('side-button-address')
        ->toContain('data-test="save-record"')
        ->and($header['more'])->not->toContain('sm:hidden')
        ->and(dialogTag($header['menu'], 'menu-side-address'))->not->toContain('sm:hidden')
        ->toContain('$flux.modal(\'record-side-address\').show()')
        ->and(dialogForm($html))->toContain('data-test="side-modal-address"');

    dialogCreate('dealers')->set('data.name', 'Acme')->set('address.slug', 'acme')->call('save')->assertHasNoErrors();

    expect(Dealer::query()->sole()->slug)->toBe('acme');

    $html = dialogEdit(dialogProduct('Drill')->id)->html();
    $header = dialogHeader($html);

    expect($header['buttons'])->not->toContain('data-test="side-buttons"')
        ->and(dialogTag($header['menu'], 'menu-side-publication'))->not->toContain('sm:hidden')
        ->and(dialogTag($header['menu'], 'menu-side-language'))->not->toContain('sm:hidden')
        ->and($header['menu'])->toContain(__('hata::resources.form.side_modal.menu_item', ['card' => __('hata::content.form.language.title'), 'summary' => 'EN']))
        ->and(dialogForm($html))->toContain('data-test="side-modal-publication"')->toContain('data-test="side-modal-language"');
});

it('draws a card by the width as a button from sm up and an item of "⋮" on a phone, the page\'s items first', function () {
    dialogEditor();
    DealerResource::$placement = 'modal';
    $dealer = Dealer::query()->create(['name' => 'Acme', 'slug' => 'acme']);

    $header = dialogHeader(dialogEdit($dealer->id, 'dealers')->html());
    $menu = $header['menu'];

    expect($header['row'])->toContain('data-collapsed')
        ->and(dialogTag($header['buttons'], 'side-buttons'))->toBe('<div class="flex flex-wrap items-center gap-2"  data-test="side-buttons">')
        ->and($header['buttons'])->toContain('max-sm:group-data-collapsed/header-actions:hidden')
        ->and(dialogTag($menu, 'menu-side-address'))->toContain('sm:hidden group-data-expanded/header-actions:hidden')
        // the page's item, a phone-only line, then the actions always in "⋮"
        ->and(strpos($menu, 'data-test="menu-side-address"'))->toBeLessThan(strpos($menu, 'data-test="header-more-line-phone"'))
        ->and(strpos($menu, 'data-test="header-more-line-phone"'))->toBeLessThan(strpos($menu, 'data-test="view-record"'))
        ->and(strpos($menu, 'data-test="view-record"'))->toBeLessThan(strpos($menu, 'data-test="delete-record"'))
        ->and($menu)->not->toContain('save-record');
});

it('puts View on site, Replicate, Delete and Delete for good in "⋮" and keeps Save and Restore buttons', function () {
    dialogEditor(['view', 'create', 'edit', 'delete', 'restore', 'forceDelete']);
    $dealer = Dealer::query()->create(['name' => 'Acme', 'slug' => 'acme']);

    $header = dialogHeader(dialogEdit($dealer->id, 'dealers')->html());

    expect($header['buttons'])->toContain('data-test="save-record"')
        ->not->toContain('data-test="view-record"')
        ->not->toContain('data-test="delete-record"')
        ->and($header['row'])->toContain('data-expanded')
        ->and($header['more'])->not->toContain('sm:hidden')
        ->and($header['menu'])->toContain('data-test="view-record"')
        ->and(dialogTag($header['menu'], 'delete-record'))->toContain('mountAction(&#039;delete&#039;, {}, JSON.parse(&#039;{\u0022placement\u0022:\u0022header\u0022}&#039;))');

    // the item mounts the same action as a button would
    dialogEdit($dealer->id, 'dealers')->call('mountAction', 'delete', [], ['placement' => 'header'])->assertActionMounted('delete');

    DialogProductResource::$headerActions = ['replicate' => true];
    $drill = dialogProduct('Drill');
    $header = dialogHeader(dialogEdit($drill->id)->html());

    expect($header['menu'])->toContain('data-test="header-action-replicate"')
        ->and($header['buttons'])->not->toContain('replicate');

    $drill->delete();
    $header = dialogHeader(dialogEdit($drill->id)->html());

    expect($header['buttons'])->toContain('data-test="restore-record"')
        ->not->toContain('data-test="force-delete-record"')
        ->and($header['menu'])->toContain('data-test="force-delete-record"')
        ->not->toContain('restore-record');
});

it('brings a built-in action back as a button through the resource\'s map', function () {
    dialogEditor();
    DialogProductResource::$headerActions = ['delete' => fn (DeleteAction $action) => $action->inMenu(false)];
    $drill = dialogProduct('Drill');

    $header = dialogHeader(dialogEdit($drill->id)->html());

    expect($header['buttons'])->toContain('data-test="delete-record"')
        ->and($header['menu'])->not->toContain('delete-record');
});

it('opens a modal form card from the header on a record form and saves it with the form', function () {
    dialogEditor();
    PersonalExtension::register();
    PersonalExtension::$saves = [];
    PersonalExtension::$fail = false;
    PersonalExtension::$refuse = false;
    $this->actingAs(User::factory()->withRole('admin')->create());
    Hata::formCards('resources.users')->add(new FormCard(key: 'personal', extension: PersonalExtension::class, area: 'modal', heading: 'Personal', icon: 'user'));
    $user = User::factory()->withRole('author')->create();

    $page = Livewire::test('hata::admin.resources.edit', ['resource' => 'users', 'record' => $user->id]);
    $html = $page->html();
    $header = dialogHeader($html);
    $form = dialogForm($html);

    expect($header['buttons'])->toContain('data-test="side-button-card-personal"')
        ->and(strpos($header['buttons'], 'data-test="side-button-card-personal"'))->toBeLessThan(strpos($header['buttons'], 'data-test="save-record"'))
        ->and($form)->toContain('data-test="side-modal-card-personal"')
        ->and(strpos($form, 'data-test="form-card-personal"'))->toBeGreaterThan(strpos($form, 'data-test="side-modal-card-personal"'))
        ->and(dialogTag($form, 'form-card-personal'))->not->toContain('data-collapsible')
        ->and($html)->not->toContain('data-test="form-side"');

    $page->set('extensions.personal.birthday', 'not a date')->call('save')->assertHasErrors('extensions.personal.birthday');

    expect(dialogReopens($page->html(), 'card-personal'))->toBeTrue();

    $page->set('extensions.personal.birthday', '1980-01-02')->set('extensions.personal.gender', 'other')->call('save')->assertHasNoErrors();

    expect(DB::table('users')->where('id', $user->id)->value('gender'))->toBe('other');
});

it('offers a modal form card inMenu only in "⋮", and inMenu: false only as a button', function () {
    dialogEditor();
    view()->addNamespace('form-fixtures', dirname(__DIR__, 3).'/workbench/resources/views/forms');
    Hata::formCards('resources.machines')
        ->add(FormCard::info('stock', 'form-fixtures::info', area: 'modal', heading: 'Stock', icon: 'cube', inMenu: true))
        ->add(FormCard::info('notes', 'form-fixtures::info', area: 'modal', heading: 'Notes', inMenu: false));

    $html = Livewire::test('hata::admin.resources.create', ['resource' => 'machines'])->html();
    $header = dialogHeader($html);

    expect($header['buttons'])->not->toContain('side-button-card-stock')
        ->toContain('data-test="side-button-card-notes"')
        ->and(dialogTag($header['buttons'], 'side-button-card-notes'))->not->toContain('max-sm:')
        ->and(dialogTag($header['menu'], 'menu-side-card-stock'))->not->toContain('sm:hidden')
        ->and($header['menu'])->not->toContain('menu-side-card-notes')
        ->and(dialogForm($html))->toContain('data-test="side-modal-card-stock"')->toContain('data-test="side-modal-card-notes"');
});

it('refuses a modal form card without a heading, and inMenu on a card outside the modal area', function () {
    expect(fn () => FormCard::info('stock', 'form-fixtures::info', area: 'modal'))
        ->toThrow(InvalidArgumentException::class, 'The form card [stock] is in the modal area without a heading')
        ->and(fn () => FormCard::info('stock', 'form-fixtures::info', area: 'side', heading: 'Stock', inMenu: true))
        ->toThrow(InvalidArgumentException::class, 'The form card [stock] sets inMenu in the area [side]')
        ->and(fn () => FormCard::info('stock', 'form-fixtures::info', area: 'main', inMenu: false))
        ->toThrow(InvalidArgumentException::class, 'sets inMenu in the area [main]')
        ->and(FormCard::info('stock', 'form-fixtures::info', area: 'modal', heading: 'Stock', inMenu: true)->inMenu)->toBeTrue();
});
