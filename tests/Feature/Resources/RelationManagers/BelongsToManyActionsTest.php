<?php

use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Resources\Resources;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\RelationManagers\MachineTagsRelationManager;
use Tests\Fixtures\Resources\RelationManagers\TagsRelationManager;
use Tests\Fixtures\Resources\Tag;
use Tests\Fixtures\Resources\TagResource;

beforeEach(function () {
    seedRolesAndPermissions();
    app(Resources::class)->register(new TagResource);
});

function manyTag(string $name, ?Machine $machine = null, ?string $note = null): Tag
{
    $tag = new Tag;
    $tag->forceFill(['name' => $name])->save();

    if ($machine !== null) {
        $machine->tags()->attach($tag->id, ['note' => $note]);
    }

    return $tag;
}

function manyNote(Machine $machine, Tag $tag): mixed
{
    return DB::table('fixture_machine_tag')->where('machine_id', $machine->id)->where('tag_id', $tag->id)->value('note');
}

it('gives a many-to-many manager attach, create, edit and detach, and keeps delete off', function () {
    rmMachines([MachineTagsRelationManager::class]);
    rmUser(rmAll());

    expect(rmActions(rmManager(MachineTagsRelationManager::class, rmMachine())))->toBe([
        'header' => ['attach', 'create'],
        'record' => ['edit', 'detach'],
        'bulk' => ['detach'],
    ]);
});

it('attaches a record not yet attached, chosen by a search, with the pivot\'s fields', function () {
    rmMachines([MachineTagsRelationManager::class]);
    rmUser(rmAll());
    $drill = rmMachine();
    manyTag('Hand tool', $drill);
    $heavy = manyTag('Heavy');
    manyTag('Hardware');

    $manager = rmManager(MachineTagsRelationManager::class, $drill)
        ->mountAction('attach', placement: 'header')
        ->assertActionMounted('attach')
        ->assertSeeHtml('data-test="field-recordId"')
        ->assertSeeHtml('data-test="field-note"');

    expect(array_values($manager->instance()->linkableOptions('h')))->toBe(['Hardware', 'Heavy']);

    $manager->set('data.recordId', (string) $heavy->id)
        ->set('pivot.note', 'Lifts')
        ->callMountedAction()
        ->assertHasNoErrors()
        ->assertActionNotMounted();

    expect(manyNote($drill, $heavy))->toBe('Lifts');

    // an attached one cannot be chosen again
    rmManager(MachineTagsRelationManager::class, $drill)
        ->mountAction('attach', placement: 'header')
        ->set('data.recordId', (string) $heavy->id)
        ->callMountedAction()
        ->assertHasErrors(['data.recordId']);
});

it('validates the pivot\'s fields with the form\'s', function () {
    rmMachines([MachineTagsRelationManager::class]);
    rmUser(rmAll());
    $drill = rmMachine();
    $heavy = manyTag('Heavy');

    rmManager(MachineTagsRelationManager::class, $drill)
        ->mountAction('attach', placement: 'header')
        ->set('pivot.note', str_repeat('x', 60))
        ->callMountedAction()
        ->assertHasErrors(['data.recordId', 'pivot.note']);

    expect($drill->tags()->count())->toBe(0)->and($heavy->exists)->toBeTrue();
});

it('creates a related record and attaches it with the pivot\'s fields', function () {
    rmMachines([MachineTagsRelationManager::class]);
    rmUser(rmAll());
    $drill = rmMachine();

    rmManager(MachineTagsRelationManager::class, $drill)
        ->mountAction('create', placement: 'header')
        ->set('data.name', 'Cordless')
        ->set('pivot.note', 'New')
        ->callMountedAction()
        ->assertHasNoErrors();

    $cordless = Tag::query()->where('name', 'Cordless')->sole();
    expect(manyNote($drill, $cordless))->toBe('New');
});

it('creates and attaches in one transaction: a failing attach leaves no related row', function () {
    $broken = new class extends MachineTagsRelationManager
    {
        protected static string $relationship = 'brokenTags';

        public function pivotForm(): array
        {
            return [TextInput::make('no_such_column')];
        }
    };
    rmMachines([$broken::class]);
    rmUser(rmAll());
    $drill = rmMachine();

    $manager = rmManager($broken::class, $drill)->mountAction('create', placement: 'header')->set('data.name', 'Ghost')->set('pivot.no_such_column', 'x');

    expect(fn () => $manager->callMountedAction())->toThrow(QueryException::class)
        ->and(Tag::query()->where('name', 'Ghost')->exists())->toBeFalse();
});

it('edits the related record and its pivot together', function () {
    rmMachines([MachineTagsRelationManager::class]);
    rmUser(rmAll());
    $drill = rmMachine();
    $heavy = manyTag('Heavy', $drill, 'Old');

    rmManager(MachineTagsRelationManager::class, $drill)
        ->mountAction('edit', record: $heavy->id)
        ->assertSet('data.name', 'Heavy')
        ->assertSet('pivot.note', 'Old')
        ->set('data.name', 'Heavy duty')
        ->set('pivot.note', 'New')
        ->callMountedAction()
        ->assertHasNoErrors();

    expect($heavy->fresh()?->name)->toBe('Heavy duty')->and(manyNote($drill, $heavy))->toBe('New');
});

it('edits the pivot alone for a user who may edit the parent but not the related record', function () {
    rmMachines([MachineTagsRelationManager::class]);
    rmUser(array_values(array_diff(rmAll(), ['tags.edit'])));
    $drill = rmMachine();
    $heavy = manyTag('Heavy', $drill, 'Old');

    $manager = rmManager(MachineTagsRelationManager::class, $drill)
        ->mountAction('edit', record: $heavy->id)
        ->assertSet('pivot.note', 'Old')
        ->assertDontSeeHtml('data-test="field-name"')
        ->assertSeeHtml('data-test="field-note"');

    expect($manager->instance()->dialogHasForm())->toBeFalse();

    $manager->set('data.name', 'Forged')->set('pivot.note', 'New')->callMountedAction()->assertHasNoErrors();

    expect($heavy->fresh()?->name)->toBe('Heavy')->and(manyNote($drill, $heavy))->toBe('New');
});

it('detaches a record, which stays', function () {
    rmMachines([MachineTagsRelationManager::class]);
    rmUser(rmAll());
    $drill = rmMachine();
    $heavy = manyTag('Heavy', $drill);
    $other = manyTag('Other', rmMachine('Saw'));

    rmManager(MachineTagsRelationManager::class, $drill)
        ->callAction('detach', record: $heavy->id)
        ->assertDispatched('hata-relations-changed')
        // a tag of another machine is not in this manager
        ->callAction('detach', record: $other->id);

    expect($drill->tags()->count())->toBe(0)
        ->and(Tag::query()->whereKey($heavy->id)->exists())->toBeTrue()
        ->and(DB::table('fixture_machine_tag')->where('tag_id', $other->id)->count())->toBe(1);
});

it('has no create in pages mode on a many-to-many', function () {
    $pages = new class extends MachineTagsRelationManager
    {
        protected static ?string $mode = 'pages';
    };
    rmMachines([$pages::class]);
    rmUser(rmAll());

    expect(rmActions(rmManager($pages::class, rmMachine()))['header'])->toBe(['attach']);
});

it('edits the pivot alone in the dialog in pages mode with a pivot form, and links edit to the page without one', function () {
    $pages = new class extends MachineTagsRelationManager
    {
        protected static ?string $mode = 'pages';
    };
    $plain = new class extends TagsRelationManager
    {
        // the same tags under another relationship: a resource lists one manager per relationship
        protected static string $relationship = 'brokenTags';

        protected static ?string $mode = 'pages';
    };
    rmMachines([$pages::class, $plain::class]);
    // the parent's edit, not the tags' own
    rmUser(array_values(array_diff(rmAll(), ['tags.edit'])));
    $drill = rmMachine();
    $heavy = manyTag('Heavy', $drill, 'Old');

    $manager = rmManager($pages::class, $drill);
    $edit = $manager->instance()->actionsIn('record', $manager->instance()->listActionContext('record'))->find('edit');

    expect($edit?->hasUrl())->toBeFalse()
        ->and(rmActions($manager, $heavy)['record'])->toContain('edit');

    $manager->mountAction('edit', record: $heavy->id)
        ->assertActionMounted('edit')
        ->assertSeeHtml('data-test="relation-dialog-pivot"')
        ->assertDontSeeHtml('data-test="field-name"')
        ->set('pivot.note', 'New')
        ->set('data.name', 'Renamed')
        ->callMountedAction()
        ->assertHasNoErrors();

    expect(manyNote($drill, $heavy))->toBe('New')
        ->and($heavy->fresh()?->name)->toBe('Heavy');

    $plainManager = rmManager($plain::class, $drill)->instance();
    $plainEdit = $plainManager->actionsIn('record', $plainManager->listActionContext('record'))->find('edit');

    expect($plainEdit?->hasUrl())->toBeTrue();

    // without edit on the parent there is no pivot edit
    rmUser(array_values(array_diff(rmAll(), ['rm-machines.edit'])));
    expect(rmActions(rmManager($pages::class, $drill), $heavy)['record'])->not->toContain('edit');
});

it('refuses a pivot form that cannot work, on the manager\'s first request', function (Closure $field, string $message) {
    $manager = new class extends MachineTagsRelationManager
    {
        public static ?Closure $field = null;

        public function pivotForm(): array
        {
            return [(self::$field)()];
        }
    };
    $manager::$field = $field;
    rmMachines([$manager::class]);
    rmUser(rmAll());

    // Livewire's test wraps an exception thrown at mount in a ViewException that keeps its message
    expect(fn () => rmManager($manager::class, rmMachine()))->toThrow($message);
})->with([
    'a column withPivot() does not read' => [fn () => TextInput::make('colour'), 'The field [colour] of the pivot form of the relation manager'],
    'a state hook' => [fn () => TextInput::make('note')->afterStateUpdated(fn () => null), 'runs no field code'],
    'a server search' => [fn () => Select::make('note')->getSearchResultsUsing(fn () => [])->getOptionLabelUsing(fn () => null), 'uses getSearchResultsUsing(): a relation manager\'s pivot form'],
    'rows' => [fn () => Repeater::make('note')->schema([TextInput::make('line')]), 'holds rows (Repeater)'],
]);

it('refuses a forged attach, detach or bulk detach without edit on the parent, and changes nothing', function () {
    rmMachines([MachineTagsRelationManager::class]);
    rmUser(array_values(array_diff(rmAll(), ['rm-machines.edit'])));
    $drill = rmMachine();
    $heavy = manyTag('Heavy', $drill);
    $light = manyTag('Light');

    expect(rmActions(rmManager(MachineTagsRelationManager::class, $drill), $heavy))->toBe(['header' => [], 'record' => ['edit'], 'bulk' => []]);

    rmManager(MachineTagsRelationManager::class, $drill)->mountAction('attach', placement: 'header')->assertForbidden();
    rmManager(MachineTagsRelationManager::class, $drill)->callAction('detach', record: $heavy->id)->assertForbidden();
    rmManager(MachineTagsRelationManager::class, $drill)->set('selected', [(string) $heavy->id])->callAction('detach', placement: 'bulk')->assertForbidden();

    expect($drill->tags()->pluck('name')->all())->toBe(['Heavy'])
        ->and($light->fresh())->not->toBeNull();
});

it('searches the records to attach without regard to case, taking % and _ literally', function () {
    rmMachines([MachineTagsRelationManager::class]);
    rmUser(rmAll());
    manyTag('Heavy Duty');
    manyTag('100% steel');
    manyTag('100 steel');
    manyTag('a_b');
    manyTag('axb');

    $manager = rmManager(MachineTagsRelationManager::class, rmMachine())->mountAction('attach', placement: 'header')->instance();
    $labels = fn (string $search): array => array_values($manager->linkableOptions($search));

    expect($labels('heavy duty'))->toBe(['Heavy Duty'])
        ->and($labels('HEAVY'))->toBe(['Heavy Duty'])
        ->and($labels('0%'))->toBe(['100% steel'])
        ->and($labels('a_'))->toBe(['a_b']);
});

it('refuses a second submit of a record attached in the meantime, leaving one pivot row', function () {
    rmMachines([MachineTagsRelationManager::class]);
    rmUser(rmAll());
    $drill = rmMachine();
    $heavy = manyTag('Heavy');

    $dialog = rmManager(MachineTagsRelationManager::class, $drill)
        ->mountAction('attach', placement: 'header')
        ->set('data.recordId', (string) $heavy->id);

    // the first submit (another tab, a double click) attached it after this dialog opened
    $drill->tags()->attach($heavy->id, ['note' => 'First']);

    $dialog->callMountedAction()->assertHasErrors(['data.recordId']);

    expect($drill->tags()->whereKey($heavy->id)->count())->toBe(1)
        ->and(manyNote($drill, $heavy))->toBe('First');
});

it('searches on the server once there are more records to attach than one search answers', function () {
    rmMachines([MachineTagsRelationManager::class]);
    rmUser(rmAll());
    foreach (range(1, Select::SEARCH_RESULTS_LIMIT) as $number) {
        manyTag(sprintf('Tag %02d', $number));
    }

    $manager = rmManager(MachineTagsRelationManager::class, rmMachine())->mountAction('attach', placement: 'header');

    expect($manager->instance()->searchFormSelect('recordId', 'Tag 07'))->toBe([['value' => (string) Tag::query()->where('name', 'Tag 07')->value('id'), 'label' => 'Tag 07']])
        ->and($manager->html())->not->toContain('Tag 49');
});
