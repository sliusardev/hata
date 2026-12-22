<?php

use App\Models\User;
use Hata\Contracts\HataUser;
use Hata\Resources\RelationManagers\ContentTabPosition;
use Hata\Resources\RelationManagers\RelationGroup;
use Hata\Resources\RelationManagers\RelationManager;
use Hata\Resources\Resources;
use Hata\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineResource;
use Tests\Fixtures\Resources\MachineSpec;
use Tests\Fixtures\Resources\RelationManagers\SpecsRelationManager;
use Tests\Fixtures\Resources\RelationManagers\TagsRelationManager;
use Tests\Fixtures\Resources\Tag;

beforeEach(function () {
    seedRolesAndPermissions();
    test()->actingAs(User::factory()->withPermissions(['admin.access'])->create());
});

/**
 * Registers a machines resource of its own key with the given managers (Hata's pages, open to every user), whose form
 * may be the first tab.
 *
 * @param  list<class-string<RelationManager>|RelationGroup>  $relations
 */
function tabbedMachines(array $relations, bool $combined = false, string $key = 'tabbed-machines', ContentTabPosition $position = ContentTabPosition::Before): void
{
    app(Resources::class)->register(new class($relations, $combined, $key, $position) extends MachineResource
    {
        /**
         * @param  list<class-string<RelationManager>|RelationGroup>  $relations
         */
        public function __construct(private array $relations, private bool $combined, private string $ownKey, private ContentTabPosition $position) {}

        public function key(): string
        {
            return $this->ownKey;
        }

        public function getRelations(): array
        {
            return $this->relations;
        }

        public function hasCombinedRelationManagerTabsWithContent(): bool
        {
            return $this->combined;
        }

        public function getContentTabPosition(): ContentTabPosition
        {
            return $this->position;
        }

        public function can(string $action, HataUser $user, ?Model $record = null): bool
        {
            return true;
        }
    });
}

function editTabsMachine(): Machine
{
    $machine = new Machine;
    $machine->forceFill(['name' => 'Lathe'])->save();

    foreach (['Weight', 'Height', 'Width'] as $name) {
        $spec = new MachineSpec;
        $spec->forceFill(['machine_id' => $machine->id, 'name' => $name, 'value' => '1'])->save();
    }

    $tag = new Tag;
    $tag->forceFill(['name' => 'Heavy'])->save();
    $machine->tags()->attach($tag);

    return $machine;
}

/**
 * @param  array<string, string>  $query
 */
function tabbedEdit(Machine $machine, string $key = 'tabbed-machines', array $query = []): Testable
{
    return Livewire::withQueryParams($query)->test('hata::admin.resources.edit', ['resource' => $key, 'record' => $machine->id]);
}

/**
 * The queries of drawing an edit page.
 *
 * @return list<string>
 */
function tabbedQueries(Closure $draw): array
{
    $draw(); // the first draw also reads the user's permissions once

    DB::flushQueryLog();
    DB::enableQueryLog();
    $draw();
    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    return $queries;
}

it('adds no query and no markup to an edit page without managers', function () {
    tabbedMachines([], key: 'plain-machines');
    tabbedMachines([SpecsRelationManager::class]);
    $machine = editTabsMachine();

    $plainPage = tabbedEdit($machine, 'plain-machines')
        ->assertDontSeeHtml('data-test="relation-managers"')
        ->assertDontSeeHtml('data-test="relation-tabs"');

    expect($plainPage->effects['url'] ?? [])->not->toHaveKey('relation');

    $plain = tabbedQueries(fn () => tabbedEdit($machine, 'plain-machines')->html());
    $managed = tabbedQueries(fn () => tabbedEdit($machine)->html());

    // the one manager costs its count, in one query on the record, and nothing else
    expect(count($managed))->toBe(count($plain) + 1)
        ->and(array_values(array_diff($managed, $plain)))->toHaveCount(1)
        ->and(array_values(array_diff($managed, $plain))[0])->toContain('hata_relation_0');
});

it('heads a single manager with its title and count, without a tab bar, and mounts it lazily', function () {
    tabbedMachines([SpecsRelationManager::class]);

    tabbedEdit(editTabsMachine())
        ->assertSeeHtml('data-test="relation-managers"')
        ->assertSeeHtml('data-test="relation-heading"')
        ->assertSee('Specifications')
        ->assertSeeHtml('data-test="relation-badge-specs">3<')
        ->assertDontSeeHtml('data-test="relation-tabs"')
        ->assertSeeHtml('data-test="relation-manager-loading-specs"');
});

it('draws a tab per manager, opens the first, and opens the one ?relation= names, mounting only it', function () {
    tabbedMachines([TagsRelationManager::class, SpecsRelationManager::class]);
    $machine = editTabsMachine();

    tabbedEdit($machine)
        ->assertSeeHtml('data-test="relation-tabs"')
        ->assertSeeHtml('data-test="relation-tab-tags"')
        ->assertSeeHtml('data-test="relation-tab-specs"')
        ->assertSeeHtml('data-test="relation-badge-tags">1<')
        ->assertSeeHtml('data-test="relation-badge-specs">3<')
        ->assertSeeHtml('data-test="relation-manager-loading-tags"')
        ->assertDontSeeHtml('data-test="relation-manager-loading-specs"')
        ->assertDontSeeHtml('data-test="relation-heading"');

    tabbedEdit($machine, query: ['relation' => 'specs'])
        ->assertSet('relation', 'specs')
        ->assertSeeHtml('data-test="relation-manager-loading-specs"')
        ->assertDontSeeHtml('data-test="relation-manager-loading-tags"')
        ->set('relation', 'tags')
        ->assertSeeHtml('data-test="relation-manager-loading-tags"')
        ->assertDontSeeHtml('data-test="relation-manager-loading-specs"');

    // the page binds ?relation= when it mounts, so the browser keeps the open tab in the address as it switches; the
    // first tab stays out of it, as a list's default tab does
    expect(tabbedEdit($machine)->effects['url']['relation'] ?? null)->toMatchArray(['as' => 'relation', 'except' => 'tags']);

    // an unknown relationship opens the first tab
    tabbedEdit($machine, query: ['relation' => 'gadgets'])->assertSeeHtml('data-test="relation-manager-loading-tags"');
});

it('folds a group into one tab with its members, the address naming the open member', function () {
    tabbedMachines([RelationGroup::make('Parts', [TagsRelationManager::class, SpecsRelationManager::class])->icon('cube')]);
    $machine = editTabsMachine();

    tabbedEdit($machine)
        ->assertDontSeeHtml('data-test="relation-tabs"')
        ->assertSeeHtml('data-test="relation-heading"')
        ->assertSee('Parts')
        ->assertSeeHtml('data-test="relation-badge-tags">4<')
        ->assertSeeHtml('data-test="relation-members"')
        ->assertSeeHtml('data-test="relation-member-tags"')
        ->assertSeeHtml('data-test="relation-member-specs"')
        ->assertSeeHtml('data-test="relation-manager-loading-tags"');

    tabbedEdit($machine, query: ['relation' => 'specs'])->assertSeeHtml('data-test="relation-manager-loading-specs"');
});

it('makes the form the first tab in combined mode, with the Save bar on that tab only', function () {
    tabbedMachines([SpecsRelationManager::class], combined: true);
    $machine = editTabsMachine();

    tabbedEdit($machine)
        ->assertSeeHtml('data-test="relation-tabs"')
        ->assertSeeHtmlInOrder(['data-test="relation-tab-form"', 'data-test="relation-tab-specs"'])
        ->assertSee($machine->name)
        ->assertSeeHtmlInOrder(['data-test="relation-form-panel"', 'data-test="save-bar"'])
        ->assertDontSeeHtml('data-test="relation-manager-loading-specs"');

    // a manager's tab keeps the form in the page, hidden, and mounts the manager
    tabbedEdit($machine, query: ['relation' => 'specs'])
        ->assertSeeHtml('data-test="relation-form-panel"')
        ->assertSeeHtml('data-test="record-form"')
        ->assertSeeHtml('data-test="relation-manager-loading-specs"');
});

it('puts the form\'s tab last with ContentTabPosition::After, and opens on the first manager', function () {
    tabbedMachines([SpecsRelationManager::class], combined: true, position: ContentTabPosition::After);
    $machine = editTabsMachine();

    tabbedEdit($machine)
        ->assertSet('relation', 'specs')
        ->assertSeeHtmlInOrder(['data-test="relation-tab-specs"', 'data-test="relation-tab-form"'])
        ->assertSeeHtml('data-test="relation-manager-loading-specs"')
        ->set('relation', '')->assertSet('relation', '')
        ->set('relation', 'unknown')->assertSet('relation', 'specs');

    tabbedEdit($machine, query: ['relation' => ''])->assertSet('relation', '')->assertDontSeeHtml('data-test="relation-manager-loading-specs"');
});

it('leaves a manager that shows no count out of the count query, and its tab without a badge', function () {
    tabbedMachines([SpecsRelationManager::class, get_class(new class extends RelationManager
    {
        protected static string $relationship = 'tags';

        protected static bool $showsCount = false;

        public function table(): array
        {
            return [TextColumn::make('name')];
        }
    })]);
    $machine = editTabsMachine();

    $queries = tabbedQueries(fn () => tabbedEdit($machine)->html());
    $counts = array_values(array_filter($queries, fn (string $query): bool => str_contains($query, 'hata_relation_')));

    expect($counts)->toHaveCount(1)
        ->and($counts[0])->toContain('hata_relation_0')->not->toContain('hata_relation_1');

    tabbedEdit($machine)
        ->assertSeeHtml('data-test="relation-badge-specs">3<')
        ->assertDontSeeHtml('data-test="relation-badge-tags"');
});

it('counts every manager of the page in one query', function () {
    tabbedMachines([TagsRelationManager::class, SpecsRelationManager::class]);
    $machine = editTabsMachine();

    $queries = tabbedQueries(fn () => tabbedEdit($machine)->html());
    $counts = array_values(array_filter($queries, fn (string $query): bool => str_contains($query, 'hata_relation_')));

    expect($counts)->toHaveCount(1)
        ->and($counts[0])->toContain('hata_relation_0')->toContain('hata_relation_1');
});

it('shows no managers on the create page', function () {
    tabbedMachines([SpecsRelationManager::class]);

    Livewire::test('hata::admin.resources.create', ['resource' => 'tabbed-machines'])
        ->assertOk()
        ->assertDontSeeHtml('data-test="relation-managers"');
});

it('reads the tabs\' badges again when a manager changes its records', function () {
    tabbedMachines([SpecsRelationManager::class]);
    $machine = editTabsMachine();
    $page = tabbedEdit($machine)->assertSeeHtml('data-test="relation-badge-specs">3<');

    MachineSpec::query()->where('machine_id', $machine->id)->limit(1)->delete();

    $page->dispatch('hata-relations-changed')->assertSeeHtml('data-test="relation-badge-specs">2<');
});
