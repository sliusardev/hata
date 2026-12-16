<?php

use App\Models\User;
use Hata\Content\BlockType;
use Hata\Content\Types\Blocks\MenuBlock;
use Hata\Enums\SystemRole;
use Hata\Forms\Components\MenuItems;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    seedRolesAndPermissions();

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true]],
        'content_default_locale' => 'en',
    ]);

    $this->admin = User::factory()->withRole(SystemRole::SuperAdmin->value)->create();
});

/**
 * Registers a block type under the key holding the given menu items field.
 */
function menuDepthType(string $key, MenuItems $field): void
{
    app(ContentTypes::class)->register(new class($key, $field) extends BlockType
    {
        public function __construct(private readonly string $typeKey, private readonly MenuItems $items) {}

        public function key(): string
        {
            return $this->typeKey;
        }

        public function navigationIcon(): string
        {
            return 'bars-3';
        }

        public function fields(): array
        {
            return [$this->items];
        }
    });
}

/**
 * The create form of a block type of that key.
 *
 * @return Testable<Livewire\Component>
 */
function menuDepthForm(string $key): Testable
{
    return Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.resources.create', ['resource' => $key]);
}

/**
 * A chain of items as the form sends it, each the only child of the one before, `$levels` deep.
 *
 * @return list<array<string, mixed>>
 */
function menuChain(int $levels): array
{
    $chain = [];

    for ($level = $levels; $level >= 1; $level--) {
        $chain = [['id' => '', 'label' => "Level {$level}", 'link' => ['kind' => 'home', 'group' => null, 'type' => '', 'url' => ''], 'children' => $chain]];
    }

    return $chain;
}

/**
 * The validation errors of storing that tree in a record of the type, by key (none when it saved).
 *
 * @param  list<array<string, mixed>>  $items
 * @return array<string, list<string>>
 */
function menuDepthErrors(User $actor, string $key, array $items): array
{
    try {
        saveEntry($actor, $key, 'en', ['title' => 'Menu', 'slug' => 'menu-'.Str::lower(Str::random(8)), 'status' => 'published', 'fields' => ['items' => $items]]);
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    return [];
}

/**
 * How many levels the form's tree spans.
 */
function menuFormDepth(Testable $form): int
{
    $deepest = 0;

    foreach ((array) $form->get('data.fields.items') as $item) {
        $deepest = max($deepest, MenuItems::height($item));
    }

    return $deepest;
}

it('is three levels deep unless set, takes an int or a closure, and refuses less than one', function () {
    config(['testing.menu_depth' => 7]);

    expect(MenuItems::make('items')->getMaxDepth())->toBe(MenuItems::DEFAULT_MAX_DEPTH)
        ->and(MenuItems::DEFAULT_MAX_DEPTH)->toBe(3)
        ->and(MenuItems::make('items')->maxDepth(10)->getMaxDepth())->toBe(10)
        ->and(MenuItems::make('items')->maxDepth(fn (): int => config('testing.menu_depth'))->getMaxDepth())->toBe(7)
        ->and(fn () => MenuItems::make('items')->maxDepth(0))
        ->toThrow(InvalidArgumentException::class, 'The menu items field [items] needs a maxDepth() of at least 1 (a flat list), 0 given.')
        ->and(fn () => MenuItems::make('items')->maxDepth(fn (): int => -1)->getMaxDepth())
        ->toThrow(InvalidArgumentException::class, 'at least 1')
        ->and(fn () => MenuItems::make('items')->maxDepth(fn (): string => '4')->getMaxDepth())
        ->toThrow(InvalidArgumentException::class, 'must return an integer');

    // the built-in Menu block takes its depth from a subclass
    $deeper = new class extends MenuBlock
    {
        protected function maxDepth(): int
        {
            return 6;
        }
    };

    expect((new MenuBlock)->field('items')?->getMaxDepth())->toBe(3)
        ->and($deeper->field('items')?->getMaxDepth())->toBe(6);

    // the site's config sets the built-in menu's depth; a subclass's own maxDepth() still wins
    config(['hata.content.menu_depth' => 5]);

    expect((new MenuBlock)->field('items')?->getMaxDepth())->toBe(5)
        ->and($deeper->field('items')?->getMaxDepth())->toBe(6);

    config(['hata.content.menu_depth' => 0]);

    expect(fn () => (new MenuBlock)->field('items'))->toThrow(InvalidArgumentException::class, 'needs a maxDepth() of at least 1');
});

it('keeps a depth of one flat: no sub-item, no indent, no drop under an item, and a save with children refused', function () {
    menuDepthType('flatmenus', MenuItems::make('items')->maxDepth(1));
    $this->actingAs($this->admin);

    $form = menuDepthForm('flatmenus')
        ->call('addMenuItem', 'fields.items')
        ->call('addMenuItem', 'fields.items')
        ->call('addMenuItem', 'fields.items', '0')
        ->call('indentMenuItem', 'fields.items', '1');

    [$a, $b] = array_column($form->get('data.fields.items'), 'id');
    $form->call('placeMenuItem', 'fields.items', $b, $a, 0);

    expect(menuFormDepth($form))->toBe(1)
        ->and($form->get('data.fields.items'))->toHaveCount(2);

    $form->assertDontSeeHtml('data-test="menu-item-add-child"')
        ->assertDontSeeHtml('--sort-indent: clamp')
        ->assertSee(__('hata::content.form.menu.hint_flat'));

    expect(menuDepthErrors($this->admin, 'flatmenus', menuChain(2)))
        ->toBe(['data.fields.items.0.children' => ['A menu has one level only.']]);
});

it('builds and saves a five-level tree, and refuses a sixth level in add, indent, drop and save', function () {
    menuDepthType('deepmenus', MenuItems::make('items')->maxDepth(5));
    $this->actingAs($this->admin);

    $form = menuDepthForm('deepmenus')
        ->call('addMenuItem', 'fields.items')
        ->call('addMenuItem', 'fields.items', '0')
        ->call('addMenuItem', 'fields.items', '0.0')
        ->call('addMenuItem', 'fields.items', '0.0.0')
        ->call('addMenuItem', 'fields.items', '0.0.0.0')
        // the fifth level takes no child
        ->call('addMenuItem', 'fields.items', '0.0.0.0.0');

    expect(menuFormDepth($form))->toBe(5);

    $form->assertSeeHtml('data-test="menu-item-fields.items-0.0.0.0.0"')
        ->assertSeeHtml('maxDepth: 5')
        ->assertSeeHtml('--sort-indent: clamp(0.75rem, calc((100cqi - 14rem) / 4), 1.75rem)')
        ->assertSeeHtml('margin-inline-start: calc(4 * var(--sort-indent, 1.75rem))')
        ->assertDontSeeHtml('wire:click="addMenuItem(\'fields.items\', \'0.0.0.0.0\')"');

    // a second item with a child, indented under the first's fifth level, would reach a sixth: refused
    $form->call('addMenuItem', 'fields.items')
        ->call('addMenuItem', 'fields.items', '0.0.0.0')
        ->call('indentMenuItem', 'fields.items', '0.0.0.0.1');

    expect(menuFormDepth($form))->toBe(5);

    $fifth = $form->get('data.fields.items.0.children.0.children.0.children.0.children.0.id');
    $second = $form->get('data.fields.items.1.id');
    $form->call('placeMenuItem', 'fields.items', $second, $fifth, 0);

    expect(menuFormDepth($form))->toBe(5)
        ->and($form->get('data.fields.items'))->toHaveCount(2);

    // within the five, a drop places
    $fourth = $form->get('data.fields.items.0.children.0.children.0.id');
    $form->call('placeMenuItem', 'fields.items', $second, $fourth, 0);
    expect($form->get('data.fields.items'))->toHaveCount(1);

    expect(menuDepthErrors($this->admin, 'deepmenus', menuChain(5)))->toBe([])
        ->and(menuDepthErrors($this->admin, 'deepmenus', menuChain(6)))
        ->toBe(['data.fields.items.0.children.0.children.0.children.0.children.0.children' => ['A menu has at most 5 levels.']]);

    app()->setLocale('uk');
    expect(menuDepthErrors($this->admin, 'deepmenus', menuChain(6)))
        ->toBe(['data.fields.items.0.children.0.children.0.children.0.children.0.children' => ['Меню може мати щонайбільше 5 рівнів.']]);
});

it('keeps the default of three levels on the form', function () {
    menuDepthType('plainmenus', MenuItems::make('items'));
    $this->actingAs($this->admin);

    $form = menuDepthForm('plainmenus')
        ->call('addMenuItem', 'fields.items')
        ->call('addMenuItem', 'fields.items', '0')
        ->call('addMenuItem', 'fields.items', '0.0')
        ->call('addMenuItem', 'fields.items', '0.0.0');

    expect(menuFormDepth($form))->toBe(3)
        ->and(menuDepthErrors($this->admin, 'plainmenus', menuChain(4)))
        ->toBe(['data.fields.items.0.children.0.children.0.children' => ['A menu has at most 3 levels.']]);

    $form->assertSeeHtml('maxDepth: 3')->assertSeeHtml('/ 2), 1.75rem)');
});

it('reads a closure\'s depth on every action and on save', function () {
    config(['testing.menu_depth' => 2]);
    menuDepthType('closuremenus', MenuItems::make('items')->maxDepth(fn (): int => config('testing.menu_depth')));
    $this->actingAs($this->admin);

    $form = menuDepthForm('closuremenus')
        ->call('addMenuItem', 'fields.items')
        ->call('addMenuItem', 'fields.items', '0')
        ->call('addMenuItem', 'fields.items', '0.0');

    expect(menuFormDepth($form))->toBe(2)
        ->and(menuDepthErrors($this->admin, 'closuremenus', menuChain(3)))
        ->toBe(['data.fields.items.0.children.0.children' => ['A menu has at most 2 levels.']]);
});
