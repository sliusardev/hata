<?php

use App\Models\User;
use Hata\Exceptions\ResourceRegistrationException;
use Hata\Hata;
use Hata\Resources\Resources;
use Hata\Support\Admin\Lists\RowAction;
use Hata\Support\Admin\Lists\RowActions;
use Hata\Tables\Actions\Action;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\Fixtures\Pages\ActionsPage;
use Tests\Fixtures\Pages\ToolPage;
use Tests\Fixtures\Resources\Note;
use Tests\Fixtures\Resources\NoteResource;

beforeEach(function () {
    seedRolesAndPermissions();
    ActionsPage::$rows = ActionsPage::defaultRows();
    NoteResource::$pinned = [];
    Hata::pages()->add(ActionsPage::class);
    test()->actingAs(User::factory()->withPermissions(['admin.access'])->create());
});

/**
 * Whether the toast the component dispatched has this variant and text.
 */
function recordActionToast(string $variant, string $text): Closure
{
    return fn (string $event, array $params): bool => ($params['dataset']['variant'] ?? null) === $variant && $params['slots']['text'] === $text;
}

/**
 * The part of the page's HTML inside the "⋮" menu of one row.
 */
function recordActionMenu(string $html, string $key): string
{
    $start = strpos($html, "data-test=\"record-actions-{$key}\"");
    expect($start)->not->toBeFalse();

    return substr($html, $start, strpos($html, '</ui-dropdown>', $start) - $start);
}

it('compiles a page\'s record actions under pages.<key>, from order 200, in declaration order', function () {
    $actions = [];

    foreach (app(RowActions::class)->resolve('pages.actions')->all() as $action) {
        $actions[$action->key] = $action;
    }

    expect(array_keys($actions))->toBe(['preview', 'activate', 'settings', 'docs', 'reveal', 'go', 'refuse', 'guarded'])
        ->and($actions['preview']->order)->toBe(200)
        ->and($actions['activate']->order)->toBe(210)
        ->and($actions['activate']->isInline())->toBeTrue()
        ->and($actions['preview']->isInline())->toBeFalse()
        ->and($actions['preview']->ownerClass)->toBe(ActionsPage::class)
        ->and($actions['refuse']->danger)->toBeTrue();
});

it('labels an action by the owner\'s lines unless it sets one', function () {
    $page = new ActionsPage;

    expect(Action::make('archive')->action(fn () => null)->toRowAction($page, 200)->label)->toBe('hata_pages.actions.actions.archive')
        ->and(Action::make('archive')->action(fn () => null)->toRowAction(new NoteResource, 200)->label)->toBe('hata_resources.notes.actions.archive')
        ->and(Action::make('archive')->label('Archive')->action(fn () => null)->toRowAction($page, 200)->label)->toBe('Archive');
});

it('refuses an action that neither links nor runs, does both, or is an icon button without an icon', function (Closure $make, string $message) {
    expect(fn () => $make()->toRowAction(new ActionsPage, 200))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'neither' => [fn () => Action::make('x'), 'needs either url() or action()'],
    'both' => [fn () => Action::make('x')->url(fn () => '/')->action(fn () => null), 'needs either url() or action()'],
    'icon' => [fn () => Action::make('x')->iconButton()->action(fn () => null), 'iconButton() without an icon()'],
]);

it('refuses a color other than primary or danger', function () {
    expect(fn () => Action::make('x')->color('warning'))->toThrow(InvalidArgumentException::class, 'primary or danger');
});

it('draws a menu action in the "⋮" menu and an inline one before it, with a string key quoted', function () {
    $html = Livewire::test(ActionsPage::class)->html();
    $menu = recordActionMenu($html, 'aurora');

    expect($menu)->toContain('data-test="row-action-preview-aurora"')
        ->toContain("confirmRowAction('preview', 'aurora')")
        ->not->toContain('data-test="row-action-activate-aurora"')
        ->not->toContain('data-test="row-action-settings-aurora"')
        ->and($html)->toContain('data-test="row-action-activate-aurora"')
        ->toContain("confirmRowAction('activate', 'aurora')")
        ->toContain('data-test="row-action-settings-aurora"')
        ->toContain('href="/settings/aurora"')
        ->toContain('aria-label="Settings"')
        ->toContain('href="https://example.com/aurora"')
        ->toContain('target="_blank"')
        ->and(strpos($html, 'data-test="row-action-activate-aurora"'))->toBeLessThan(strpos($html, 'data-test="record-actions-aurora"'));
});

it('hides an action whose visible() is false or hidden() is true, and answers 403 when it is run anyway', function () {
    $html = Livewire::test(ActionsPage::class)->html();

    expect($html)->not->toContain('data-test="row-action-activate-birch"')
        ->toContain('data-test="row-action-activate-aurora"')
        ->not->toContain('data-test="row-action-reveal-aurora"');

    Livewire::test(ActionsPage::class)->call('runRowAction', 'activate', 'birch')->assertForbidden();
    Livewire::test(ActionsPage::class)->call('confirmRowAction', 'activate', 'birch')->assertForbidden();
    Livewire::test(ActionsPage::class)->call('runRowAction', 'reveal', 'aurora')->assertForbidden();
});

it('evaluates visible() for the live page, so it reads the page\'s state', function () {
    $component = Livewire::test(ActionsPage::class)->set('revealed', true);

    expect($component->html())->toContain('data-test="row-action-reveal-aurora"');

    $component->call('runRowAction', 'reveal', 'aurora')->assertDispatched('toast-show', recordActionToast('success', 'Revealed'));
});

it('checks authorize() per record', function () {
    Livewire::test(ActionsPage::class)->call('runRowAction', 'guarded', 'aurora')->assertForbidden();
    expect(Livewire::test(ActionsPage::class)->html())->not->toContain('row-action-guarded-aurora');

    test()->actingAs(User::factory()->withPermissions(['admin.access', 'roles.edit'])->create());

    Livewire::test(ActionsPage::class)->call('runRowAction', 'guarded', 'aurora')
        ->assertDispatched('toast-show', recordActionToast('success', 'Guarded ran'));
});

it('opens the dialog with the action\'s heading, the record\'s question and its button, and runs it on confirmation', function () {
    $component = Livewire::test(ActionsPage::class)
        ->call('confirmRowAction', 'activate', 'aurora')
        ->assertSet('showRowActionModal', true)
        ->assertSet('rowActionId', 'aurora')
        ->assertSet('ran', null);

    expect($component->get('rowActionDialog'))->toBe([
        'heading' => 'Activate the theme',
        'description' => 'Activate Aurora?',
        'confirm' => 'Yes, activate',
    ]);
    $component->assertSeeHtml('Activate Aurora?');

    $component->call('runPendingRowAction')
        ->assertSet('ran', 'aurora')
        ->assertSet('showRowActionModal', false)
        ->assertDispatched('toast-show', recordActionToast('success', 'Activated Aurora'));
});

it('runs a page\'s closure on the live page and follows a redirect it returns', function () {
    Livewire::test(ActionsPage::class)
        ->call('confirmRowAction', 'preview', 'aurora')
        ->assertSet('ran', 'aurora');

    Livewire::test(ActionsPage::class)
        ->call('runRowAction', 'go', 'aurora')
        ->assertRedirect(route('admin.dashboard'));
});

it('shows a refusal the action throws as a danger toast', function () {
    Livewire::test(ActionsPage::class)
        ->call('runRowAction', 'refuse', 'aurora')
        ->assertOk()
        ->assertDispatched('toast-show', recordActionToast('danger', 'Not this one'));
});

it('answers a record that is gone with a danger toast and a forged action name with 404', function () {
    $component = Livewire::test(ActionsPage::class)->assertSeeHtml('data-test="list-row-aurora"');
    unset(ActionsPage::$rows['aurora']);

    $component->call('runRowAction', 'preview', 'aurora')
        ->assertOk()
        ->assertSet('ran', null)
        ->assertDispatched('toast-show', recordGoneToast())
        ->assertDontSeeHtml('data-test="list-row-aurora"');

    Livewire::test(ActionsPage::class)->call('confirmRowAction', 'activate', 'aurora')
        ->assertOk()
        ->assertSet('showRowActionModal', false)
        ->assertDispatched('toast-show', recordGoneToast());

    Livewire::test(ActionsPage::class)->call('runRowAction', 'forged', 'birch')->assertNotFound();
    Livewire::test(ActionsPage::class)->call('runRowAction', 'settings', 'birch')->assertNotFound();
});

it('lets a module remove a page\'s action', function () {
    Hata::rowActions('pages.actions')->remove('preview');

    expect(Livewire::test(ActionsPage::class)->html())->not->toContain('row-action-preview-aurora');
    Livewire::test(ActionsPage::class)->call('runRowAction', 'preview', 'aurora')->assertNotFound();
});

describe('on a resource', function () {
    beforeEach(function () {
        app(Resources::class)->register(new NoteResource);
        Cache::put('resources.prune_trash.notes', true, now()->addHour());
        test()->actingAs(User::factory()->withPermissions(['admin.access', 'notes.view', 'notes.edit', 'notes.delete'])->create());
    });

    it('draws the action after Hata\'s own and runs it with the resource as $this', function () {
        $note = Note::query()->create(['title' => 'Groceries']);
        $component = Livewire::test('hata::admin.resources.index', ['resource' => 'notes']);
        $menu = recordActionMenu($component->html(), (string) $note->id);

        expect(strpos($menu, "row-action-delete-{$note->id}"))->toBeLessThan(strpos($menu, "row-action-pin-{$note->id}"))
            ->and($menu)->toContain('Pin');

        $component->call('runRowAction', 'pin', $note->id)
            ->assertDispatched('toast-show', recordActionToast('success', 'Pinned in notes'));

        expect(NoteResource::$pinned)->toBe([$note->id]);
    });

    it('answers a row deleted meanwhile with a danger toast', function () {
        $note = Note::query()->create(['title' => 'Groceries']);
        $component = Livewire::test('hata::admin.resources.index', ['resource' => 'notes']);
        $note->forceDelete();

        $component->call('runRowAction', 'pin', $note->id)
            ->assertOk()
            ->assertDispatched('toast-show', recordGoneToast());
        $component->call('confirmRowAction', 'delete', $note->id)
            ->assertOk()
            ->assertSet('showDeleteModal', false);
        $component->call('deleteRecord', $note->id)->assertOk();

        expect(NoteResource::$pinned)->toBe([]);
    });

    it('refuses a record action named like one of Hata\'s own', function (string $name) {
        $resource = new class extends NoteResource
        {
            public static string $actionName = '';

            public function key(): string
            {
                return 'own-named';
            }

            public function recordActions(): array
            {
                return [Action::make(self::$actionName)->action(fn () => null)];
            }
        };
        $resource::$actionName = $name;

        expect(fn () => app(Resources::class)->register($resource))->toThrow(ResourceRegistrationException::class, "The record action [{$name}] of the resource [own-named]");
    })->with(Resources::OWN_ROW_ACTIONS);

    it('takes record actions in a keyed array, ordered as declared', function () {
        app(Resources::class)->register(new class extends NoteResource
        {
            public function key(): string
            {
                return 'keyed-notes';
            }

            public function recordActions(): array
            {
                return [
                    'pin' => Action::make('pin')->action(fn () => null),
                    'star' => Action::make('star')->action(fn () => null),
                ];
            }
        });

        $orders = [];

        foreach (app(RowActions::class)->resolve('resources.keyed-notes')->all() as $action) {
            $orders[$action->key] = $action->order;
        }

        expect($orders['pin'])->toBe(200)->and($orders['star'])->toBe(210);
    });
});

it('names every one of Hata\'s own row actions of a resource in OWN_ROW_ACTIONS', function () {
    $own = array_map(fn (RowAction $action): string => $action->key, app(RowActions::class)->resolve('resources.makers')->all());

    expect($own)->toEqualCanonicalizing(Resources::OWN_ROW_ACTIONS);
});

it('draws an inline action as a menu item on a list that draws its own rows, and runs its closure', function () {
    Hata::rowActions('resources.users')->add(new RowAction(key: 'wave', label: 'Wave', icon: 'hand-raised', action: fn (Model $record): string => 'Waved', display: 'button'));
    $other = User::factory()->create();
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'users.view'])->create());

    $component = Livewire::test('hata::admin.resources.index', ['resource' => 'users']);

    expect($component->html())->toContain("confirmRowAction('wave', {$other->id})");
    $component->call('runRowAction', 'wave', $other->id)->assertDispatched('toast-show', recordActionToast('success', 'Waved'));
});

it('runs a closure declared on an abstract base page in the base\'s scope, so it reaches the base\'s private helpers', function () {
    Hata::pages()->add(ToolPage::class);

    Livewire::test(ToolPage::class)
        ->call('runRowAction', 'stamp', 'anvil')
        ->assertDispatched('toast-show', recordActionToast('success', 'Stamped'))
        ->assertSet('stamped', 'anvil');
});
