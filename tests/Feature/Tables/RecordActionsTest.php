<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Actions\ActionList;
use Hata\Actions\ActionPlace;
use Hata\Hata;
use Hata\Resources\Resources;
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
 * The part of the page's HTML inside the "⋮" menu of one row.
 */
function recordActionMenu(string $html, string $key): string
{
    $start = strpos($html, "data-test=\"record-actions-{$key}\"");
    expect($start)->not->toBeFalse();

    return substr($html, $start, strpos($html, '</ui-dropdown>', $start) - $start);
}

/**
 * The names of a list's record actions, in order.
 *
 * @return list<string>
 */
function recordActionNames(object $component): array
{
    return array_map(fn (Action $action): string => $action->getName(), $component->actionsIn('record', $component->listActionContext('record'))->actions());
}

it('lists a page\'s record actions in declaration order, with their display and color', function () {
    $page = Livewire::test(ActionsPage::class)->instance();
    $actions = $page->actionsIn('record', $page->listActionContext('record'));

    expect(recordActionNames($page))->toBe(['preview', 'activate', 'settings', 'docs', 'reveal', 'go', 'refuse', 'guarded'])
        ->and($actions->find('activate')?->getView())->toBe('button')
        ->and($actions->find('preview')?->getView())->toBeNull()
        ->and($actions->find('refuse')?->getColor())->toBe('danger');
});

it('labels an action by the owner\'s lines unless it sets one', function () {
    app('translator')->addLines(['hata_pages.actions.actions.archive' => 'Archive by lines'], 'en');
    $byLines = ActionList::compile([], [Action::make('archive')->action(fn () => null)], 'record', ['pages.actions'], 'x', 'hata_pages.actions.actions');

    expect($byLines->find('archive')?->getLabel())->toBe('Archive by lines')
        ->and(Action::make('archive')->label('Archive')->getLabel())->toBe('Archive')
        ->and(Action::make('forceDelete')->getLabel())->toBe(__('hata::actions.forceDelete'))
        ->and(Action::make('archiveAll')->getLabel())->toBe('Archive all');
});

it('refuses an action that neither links nor runs, does both, or is an icon button without an icon', function (Closure $make, string $message) {
    expect($make()->problemIn(ActionPlace::Record))->toContain($message);
})->with([
    'neither' => [fn () => Action::make('x'), 'url()'],
    'both' => [fn () => Action::make('x')->url(fn () => '/')->action(fn () => null), 'url()'],
    'icon' => [fn () => Action::make('x')->iconButton()->action(fn () => null), 'icon'],
]);

it('draws a menu action in the "⋮" menu and an inline one before it, with a string key quoted', function () {
    $html = Livewire::test(ActionsPage::class)->html();
    $menu = recordActionMenu($html, 'aurora');

    expect($menu)->toContain('data-test="row-action-preview-aurora"')
        ->toContain('mountAction(&#039;preview&#039;, {}, ')
        ->not->toContain('data-test="row-action-activate-aurora"')
        ->not->toContain('data-test="row-action-settings-aurora"')
        ->and($html)->toContain('data-test="row-action-activate-aurora"')
        ->toContain('mountAction(&#039;activate&#039;, {}, ')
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

    Livewire::test(ActionsPage::class)->callAction('activate', record: 'birch')->assertForbidden();
    Livewire::test(ActionsPage::class)->mountAction('activate', record: 'birch')->assertForbidden();
    Livewire::test(ActionsPage::class)->callAction('reveal', record: 'aurora')->assertForbidden();
});

it('evaluates visible() for the live page, so it reads the page\'s state', function () {
    $component = Livewire::test(ActionsPage::class)->set('revealed', true);

    expect($component->html())->toContain('data-test="row-action-reveal-aurora"');

    $component->callAction('reveal', record: 'aurora')->assertNotified(toastOf('success', 'Revealed'));
});

it('checks authorize() per record', function () {
    Livewire::test(ActionsPage::class)->callAction('guarded', record: 'aurora')->assertForbidden();
    expect(Livewire::test(ActionsPage::class)->html())->not->toContain('row-action-guarded-aurora');

    test()->actingAs(User::factory()->withPermissions(['admin.access', 'roles.edit'])->create());

    Livewire::test(ActionsPage::class)->callAction('guarded', record: 'aurora')
        ->assertNotified(toastOf('success', 'Guarded ran'));
});

it('opens the dialog with the action\'s heading, the record\'s question and its button, and runs it on confirmation', function () {
    $component = Livewire::test(ActionsPage::class)
        ->mountAction('activate', record: 'aurora')
        ->assertActionMounted('activate')
        ->assertSet('mountedActions.0.context.record', 'aurora')
        ->assertSet('ran', null)
        ->assertSeeHtml('Activate the theme')
        ->assertSeeHtml('Activate Aurora?')
        ->assertSeeHtml('Yes, activate');

    $component->callMountedAction()
        ->assertSet('ran', 'aurora')
        ->assertSet('mountedActions', [])
        ->assertNotified(toastOf('success', 'Activated Aurora'));
});

it('runs a page\'s closure on the live page and follows a redirect it returns', function () {
    Livewire::test(ActionsPage::class)
        ->mountAction('preview', record: 'aurora')
        ->assertSet('ran', 'aurora');

    Livewire::test(ActionsPage::class)
        ->callAction('go', record: 'aurora')
        ->assertRedirect(route('admin.dashboard'));
});

it('shows a refusal the action throws as a danger toast', function () {
    Livewire::test(ActionsPage::class)
        ->callAction('refuse', record: 'aurora')
        ->assertOk()
        ->assertNotified(toastOf('danger', 'Not this one'));
});

it('answers a record that is gone with a danger toast and a forged action name with 404', function () {
    $component = Livewire::test(ActionsPage::class)->assertSeeHtml('data-test="list-row-aurora"');
    unset(ActionsPage::$rows['aurora']);

    $component->callAction('preview', record: 'aurora')
        ->assertOk()
        ->assertSet('ran', null)
        ->assertNotified(toastOf('danger', __('hata::common.actions.record_gone')))
        ->assertDontSeeHtml('data-test="list-row-aurora"');

    Livewire::test(ActionsPage::class)->mountAction('activate', record: 'aurora')
        ->assertOk()
        ->assertSet('mountedActions', [])
        ->assertNotified(toastOf('danger', __('hata::common.actions.record_gone')));

    Livewire::test(ActionsPage::class)->callAction('forged', record: 'birch')->assertNotFound();
    Livewire::test(ActionsPage::class)->callAction('settings', record: 'birch')->assertNotFound();
});

it('lets a module remove a page\'s action', function () {
    Hata::recordActions('pages.actions')->remove('preview');

    expect(Livewire::test(ActionsPage::class)->html())->not->toContain('row-action-preview-aurora');
    Livewire::test(ActionsPage::class)->callAction('preview', record: 'aurora')->assertNotFound();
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

        $component->callAction('pin', record: $note->id)
            ->assertNotified(toastOf('success', 'Pinned in notes'));

        expect(NoteResource::$pinned)->toBe([$note->id]);
    });

    it('answers a row deleted meanwhile with a danger toast', function () {
        $note = Note::query()->create(['title' => 'Groceries']);
        $component = Livewire::test('hata::admin.resources.index', ['resource' => 'notes']);
        $note->forceDelete();

        $component->callAction('pin', record: $note->id)
            ->assertOk()
            ->assertNotified(toastOf('danger', __('hata::common.actions.record_gone')));
        $component->mountAction('delete', record: $note->id)
            ->assertOk()
            ->assertSet('mountedActions', []);

        expect(NoteResource::$pinned)->toBe([]);
    });

    it('refuses a resource whose action map is wrong when it registers, naming it', function (string $method, array $map, string $message) {
        $resource = new class extends NoteResource
        {
            /** @var array<string, array<array-key, mixed>> */
            public static array $maps = [];

            public function key(): string
            {
                return 'keyed-notes';
            }

            public function recordActions(): array
            {
                return self::$maps['recordActions'] ?? [];
            }

            public function bulkActions(): array
            {
                return self::$maps['bulkActions'] ?? [];
            }

            public function toolbarActions(): array
            {
                return self::$maps['toolbarActions'] ?? [];
            }
        };
        $resource::$maps = [$method => $map];

        expect(fn () => app(Resources::class)->register($resource))
            ->toThrow(InvalidArgumentException::class, $message)
            ->and(app(Resources::class)->find('keyed-notes'))->toBeNull();
    })->with([
        'a key naming no built-in' => ['recordActions', ['pin' => Action::make('pin')->action(fn () => null)], "The resource [keyed-notes]'s record actions name the action [pin]"],
        'a record action in the bulk bar' => ['bulkActions', [Action::make('pin')->action(fn () => null)], 'is not a BulkAction'],
        'something else' => ['toolbarActions', ['nope'], "The resource [keyed-notes]'s toolbar actions hold string"],
    ]);

    it('takes at registration any built-in a resource may have, without running the map\'s closures', function () {
        $ran = false;
        $resource = new class extends NoteResource
        {
            public static ?Closure $spy = null;

            public function key(): string
            {
                return 'mapped-notes';
            }

            public function recordActions(): array
            {
                return ['restore' => false, 'delete' => self::$spy];
            }
        };
        $resource::$spy = function (Action $action) use (&$ran): Action {
            $ran = true;

            return $action;
        };

        app(Resources::class)->register($resource);

        expect($ran)->toBeFalse()->and(app(Resources::class)->find('mapped-notes'))->not->toBeNull();
    });
});

it('draws an inline action as a menu item on a list that draws its own rows, and runs its closure', function () {
    Hata::recordActions('resources.users')->add(Action::make('wave')->label('Wave')->icon('hand-raised')->button()->action(fn (Model $record): string => 'Waved'));
    $other = User::factory()->create();
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'users.view'])->create());

    $component = Livewire::test('hata::admin.resources.index', ['resource' => 'users']);

    expect($component->html())->toContain('data-test="row-action-wave-'.$other->id.'"');
    $component->callAction('wave', record: $other->id)->assertNotified(toastOf('success', 'Waved'));
});

it('runs a closure declared on an abstract base page in the base\'s scope, so it reaches the base\'s private helpers', function () {
    Hata::pages()->add(ToolPage::class);

    Livewire::test(ToolPage::class)
        ->callAction('stamp', record: 'anvil')
        ->assertNotified(toastOf('success', 'Stamped'))
        ->assertSet('stamped', 'anvil');
});
