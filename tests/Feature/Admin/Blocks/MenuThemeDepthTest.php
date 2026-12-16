<?php

use App\Models\User;
use Hata\Content\Types\Blocks\MenuBlock;
use Hata\Enums\SystemRole;
use Hata\Forms\Components\MenuItems;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    app(ContentTypes::class)->register(new MenuBlock);
    seedRolesAndPermissions();

    useThemesFolder(['levels' => '<?php return ["name" => "Levels", "positions" => [
        "header" => ["label" => "Header", "menuDepth" => 2],
        "footer" => ["label" => "Footer", "menuDepth" => 1],
        "aside" => "Aside",
    ]];']);

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true]],
        'content_default_locale' => 'en',
        'theme' => 'levels',
    ]);

    $this->actingAs(User::factory()->withRole(SystemRole::SuperAdmin->value)->create());
});

function menuBlockForm(): Testable
{
    return Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.resources.create', ['resource' => 'menu'])
        ->set('data.title', 'Main menu');
}

/**
 * Adds a chain of items, each under the one before, `$levels` deep (as far as the form allows), every link the home.
 */
function menuBlockChain(Testable $form, int $levels): Testable
{
    $parent = '';

    for ($level = 1; $level <= $levels; $level++) {
        $form->call('addMenuItem', 'fields.items', $parent);
        $parent = $parent === '' ? '0' : $parent.'.0';
    }

    return menuBlockHome($form);
}

/**
 * Points every item of the form at the home page.
 */
function menuBlockHome(Testable $form): Testable
{
    $set = function (array $items, string $model) use (&$set, $form): void {
        foreach ($items as $index => $item) {
            $form->set("{$model}.{$index}.link.kind", 'home');
            $set($item['children'] ?? [], "{$model}.{$index}.children");
        }
    };

    $set((array) $form->get('data.fields.items'), 'data.fields.items');

    return $form;
}

function menuBlockDepth(Testable $form): int
{
    return max(0, ...array_map(MenuItems::height(...), (array) $form->get('data.fields.items')));
}

it('limits the editor to the levels the theme draws in the chosen position, and says why', function () {
    $form = menuBlockForm()->set('extensions.placement.position', 'header');

    menuBlockChain($form, 3);

    expect(menuBlockDepth($form))->toBe(2);

    $form->assertSeeHtml('data-test="menu-items-theme-depth"')
        ->assertSee('This theme shows 2 levels of a menu in Header: deeper items are not shown.')
        ->assertSeeHtml('maxDepth: 2')
        ->assertDontSeeHtml('data-test="menu-item-too-deep"');

    // indenting the second top item under the first would reach a third level: refused
    $form->call('addMenuItem', 'fields.items')
        ->call('addMenuItem', 'fields.items', '1')
        ->call('indentMenuItem', 'fields.items', '1');

    $first = $form->get('data.fields.items.0.children.0.id');
    $second = $form->get('data.fields.items.1.id');
    $form->call('placeMenuItem', 'fields.items', $second, $first, 0);

    expect(menuBlockDepth($form))->toBe(2)
        ->and($form->get('data.fields.items'))->toHaveCount(2);

    menuBlockHome($form)->call('save')->assertHasNoErrors();
});

it('uses the field\'s own depth with no position, a position without a depth, or one the theme lacks', function (string $position) {
    $form = menuBlockForm()->set('extensions.placement.position', $position);

    menuBlockChain($form, 4);

    expect(menuBlockDepth($form))->toBe(3);
    $form->assertDontSeeHtml('data-test="menu-items-theme-depth"')->assertSeeHtml('maxDepth: 3');
})->with(['not placed' => [''], 'a position without a depth' => ['aside'], 'a position the theme lacks' => ['hero']]);

it('keeps and flags items deeper than the position allows, and refuses the save until they are moved up', function () {
    $form = menuBlockChain(menuBlockForm(), 3);

    // moving the finished menu to the footer, which the theme draws one level deep
    $form->set('extensions.placement.position', 'footer')
        ->assertSee('This theme shows only the top level of a menu in Footer.')
        ->assertSeeHtml('data-test="menu-item-too-deep"')
        ->assertSeeHtml('data-test="menu-item-fields.items-0.0.0"')
        ->call('save')
        ->assertHasErrors(['data.fields.items'])
        ->assertSee('This theme shows only the top level of a menu in Footer: move the sub-items up, or choose another position.');

    expect(Entry::query()->where('type', 'menu')->count())->toBe(0)
        ->and(menuBlockDepth($form))->toBe(3);

    // moved up, nothing is lost and it saves
    $form->call('outdentMenuItem', 'fields.items', '0.0.0')
        ->call('outdentMenuItem', 'fields.items', '0.0')
        ->call('outdentMenuItem', 'fields.items', '0.0')
        ->call('save')
        ->assertHasNoErrors();

    expect(Entry::query()->where('type', 'menu')->sole()->fields['items'])->toHaveCount(3);
});

it('refuses the save in Ukrainian with the plural of the depth', function () {
    app()->setLocale('uk');
    $form = menuBlockChain(menuBlockForm(), 2)->set('extensions.placement.position', 'footer')->call('save');

    expect($form->errors()->first('data.fields.items'))->toBe('Ця тема показує 1 рівень меню в позиції «Footer»: підніміть підпункти вище або виберіть іншу позицію.');
});
