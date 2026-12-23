<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Hata;
use Hata\Notifications\Notification;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Admin\Forms\FormCard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Forms\SubtitleExtension;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\Maker;
use Tests\Fixtures\Resources\Rating;

beforeEach(function () {
    seedRolesAndPermissions();
});

/**
 * @param  list<string>  $permissions
 */
function actingAsFormUser(array $permissions): User
{
    $user = User::factory()->withPermissions(['admin.access', ...$permissions])->create();
    test()->actingAs($user);

    return $user;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function formMachine(string $name, array $attributes = []): Machine
{
    $machine = new Machine;
    $machine->forceFill(['name' => $name, ...$attributes])->save();

    return $machine;
}

function machineCreateForm(): Testable
{
    return Livewire::test('hata::admin.resources.create', ['resource' => 'machines']);
}

function machineEditForm(Machine $machine): Testable
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => 'machines', 'record' => $machine->id]);
}

/**
 * Registers a resource over the machines with sections, an aside field and a site field kind, under the key
 * `rated-machines`.
 */
function registerRatedMachines(): Resource
{
    View::addNamespace('fixtures', dirname(__DIR__, 2).'/fixtures/views');

    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        public function key(): string
        {
            return 'rated-machines';
        }

        public function form(): array
        {
            return [
                Section::make('Characteristics')->schema([
                    TextInput::make('name')->required(),
                    Rating::make('power')->label('hata_resources.machines.fields.power'),
                ]),
                Section::make('Visibility')->schema([Toggle::make('featured')])->aside(),
                TextInput::make('model')->aside(),
            ];
        }

        public function table(): array
        {
            return [];
        }
    };

    app(Resources::class)->register($resource);

    return $resource;
}

/**
 * The form controls of the page's HTML that a user could change: every input (but hidden ones), textarea, select
 * and button inside the form that is not disabled. What sits inside a `<template>` is not on the page: the browser
 * draws it (a searchable select's search field, while its select is enabled).
 *
 * @return list<string>
 */
function enabledFormControls(string $html): array
{
    preg_match('/<form\b.*<\/form>/s', $html, $form);
    $drawn = preg_replace('/<template\b(?:[^<]|<(?!\/?template\b)|(?R))*<\/template>/s', '', $form[0] ?? '');
    preg_match_all('/<(input|textarea|select)\b[^>]*>/', (string) $drawn, $tags);

    return array_values(array_filter($tags[0], fn (string $tag): bool => ! str_contains($tag, 'type="hidden"') && ! preg_match('/\sdisabled(=|\s|>)/', $tag)));
}

it('opens the create page with the resource\'s create permission only', function () {
    actingAsFormUser(['machines.create']);
    $this->get(route('admin.resources.create', ['resource' => 'machines']))
        ->assertOk()
        ->assertSee('New Machine')
        ->assertSee('data-test="save-record"', false);

    actingAsFormUser(['machines.view', 'machines.edit']);
    $this->get(route('admin.resources.create', ['resource' => 'machines']))->assertForbidden();
});

it('opens the edit page with view alone, read-only, and refuses a forged save', function () {
    actingAsFormUser(['machines.view']);
    $machine = formMachine('Extruder', ['model' => 'X-1', 'power' => 40, 'body' => '<p>Strong</p>']);

    $this->get(route('admin.resources.edit', ['resource' => 'machines', 'record' => $machine->id]))
        ->assertOk()
        ->assertSee('Extruder');

    $page = machineEditForm($machine);
    $html = $page->html();

    expect($html)->not->toContain('data-test="save-record"')
        ->not->toContain('data-test="save-bar"')
        ->not->toContain('data-test="delete-record"')
        ->toContain('data-test="read-only-callout"')
        ->toContain('wire:model="data.name"')
        ->and(enabledFormControls($html))->toBe([]);

    $page->set('data.name', 'Forged')->call('save')->assertForbidden();
    machineEditForm($machine)->set('data.name', 'Forged')->call('saveAndGo', '/admin')->assertForbidden();

    expect($machine->fresh()->name)->toBe('Extruder');
});

it('answers 404 for a record that does not exist and for an unknown resource', function () {
    actingAsFormUser(['machines.view', 'machines.edit']);

    $this->get(route('admin.resources.edit', ['resource' => 'machines', 'record' => 999]))->assertNotFound();
    $this->get('/admin/resources/nothing/1/edit')->assertNotFound();
    $this->get('/admin/resources/machines/abc/edit')->assertNotFound();
});

it('saves a new machine and goes to its edit page with a toast', function () {
    actingAsFormUser(['machines.view', 'machines.create', 'machines.edit']);

    $page = machineCreateForm()
        ->assertSet('data.name', '')
        ->set('data.name', 'Press')
        ->set('data.power', '75')
        ->set('data.featured', true)
        ->call('save')
        ->assertHasNoErrors();

    $machine = Machine::query()->sole();

    $page->assertRedirect(route('admin.resources.edit', ['resource' => 'machines', 'record' => $machine->id]))
        ->assertSet('finished', true);

    expect($machine->name)->toBe('Press')
        ->and($machine->power)->toBe(75)
        ->and($machine->featured)->toBeTrue();

    Notification::assertNotified(__('hata::resources.form.created', ['title' => 'Press']));
});

it('saves an existing machine and stays on the page', function () {
    actingAsFormUser(['machines.view', 'machines.edit']);
    $machine = formMachine('Press', ['power' => 10]);

    machineEditForm($machine)
        ->assertSet('data.name', 'Press')
        ->set('data.name', 'Big press')
        ->set('data.power', '12')
        ->call('save')
        ->assertHasNoErrors()
        ->assertNoRedirect()
        ->assertDispatched('record-saved')
        ->assertNotified(toastOf('success', __('hata::forms.saved')))
        ->assertSee('Big press');

    expect($machine->fresh())->name->toBe('Big press')->power->toBe(12);
});

it('saves and tells the browser to go to a page of the site, never to another site', function () {
    actingAsFormUser(['machines.view', 'machines.edit']);
    $machine = formMachine('Press');
    $list = route('admin.resources.index', ['resource' => 'machines']);

    $component = machineEditForm($machine)
        ->set('data.name', 'Big press')
        ->call('saveAndGo', url('/admin/media'))
        ->assertSet('finished', true)
        ->assertDispatched('form-leave', url: url('/admin/media'))
        ->assertNotDispatched('record-saved')
        ->assertNoRedirect();

    $toasts = collect($component->effects['dispatches'] ?? [])->where('name', Notification::EVENT);

    expect($machine->fresh()->name)->toBe('Big press')
        ->and($toasts)->toHaveCount(1)
        ->and(data_get($toasts->first(), 'params.notifications'))->toHaveCount(1)
        ->and(data_get($toasts->first(), 'params.notifications.0.title'))->toBe(__('hata::forms.saved'))
        ->and(session()->has(Notification::SESSION_KEY))->toBeFalse();

    machineEditForm($machine)
        ->call('saveAndGo', 'https://elsewhere.test/steal')
        ->assertDispatched('form-leave', url: $list);

    machineEditForm($machine)
        ->call('saveAndGo', '//elsewhere.test/steal')
        ->assertDispatched('form-leave', url: $list);

    machineEditForm($machine)
        ->call('saveAndGo', "/\t/elsewhere.test/steal")
        ->assertDispatched('form-leave', url: $list);
});

it('stays on the form when save and go fails', function () {
    actingAsFormUser(['machines.view', 'machines.edit']);
    $machine = formMachine('Press');

    machineEditForm($machine)
        ->set('data.name', '')
        ->call('saveAndGo', url('/admin/media'))
        ->assertHasErrors(['data.name'])
        ->assertSet('finished', false)
        ->assertNotDispatched('form-leave')
        ->assertNotNotified()
        ->assertNoRedirect();
});

it('shows the field errors under their fields and saves nothing', function () {
    actingAsFormUser(['machines.view', 'machines.create']);

    machineCreateForm()
        ->set('data.name', '')
        ->set('data.power', 'a lot')
        ->call('save')
        ->assertHasErrors(['data.name', 'data.power'])
        ->assertNoRedirect()
        ->assertDispatched('record-form-invalid')
        ->assertSee(__('validation.required', ['attribute' => 'Name']))
        ->assertSee(__('validation.numeric', ['attribute' => 'Power']));

    expect(Machine::query()->count())->toBe(0);
});

it('opens a record whose nullable columns are all null', function () {
    actingAsFormUser(['machines.view', 'machines.edit']);
    $machine = formMachine('Bare');

    machineEditForm($machine)
        ->assertOk()
        ->assertSet('data.model', '')
        ->assertSet('data.power', '')
        ->assertSet('data.featured', false)
        ->assertSet('data.released_on', '')
        ->assertSee('Bare');
});

it('draws a section as a card with its heading, and an aside field in the side column', function () {
    registerRatedMachines();
    actingAsFormUser(['rated-machines.create']);

    $html = Livewire::test('hata::admin.resources.create', ['resource' => 'rated-machines'])->html();

    $main = strpos($html, 'data-test="form-main"');
    $side = strpos($html, 'data-test="form-side"');

    expect($main)->toBeInt()
        ->and($side)->toBeInt()->toBeGreaterThan($main)
        ->and(strpos($html, 'Characteristics'))->toBeGreaterThan($main)->toBeLessThan($side)
        ->and(strpos($html, 'wire:model="data.name"'))->toBeGreaterThan($main)->toBeLessThan($side)
        ->and(strpos($html, 'Visibility'))->toBeGreaterThan($side)
        ->and(strpos($html, 'wire:model="data.featured"'))->toBeGreaterThan($side)
        ->and(strpos($html, 'wire:model="data.model"'))->toBeGreaterThan($side)
        ->and($html)->toContain('data-test="form-section-characteristics"');
});

it('draws a site field kind with its own view', function () {
    registerRatedMachines();
    actingAsFormUser(['rated-machines.create']);

    Livewire::test('hata::admin.resources.create', ['resource' => 'rated-machines'])
        ->assertSeeHtml('data-test="rating-field"')
        ->assertSeeHtml('wire:model="data.power"')
        ->assertSee('Power');
});

it('draws a field labelled like a site language file, as the label itself', function () {
    // `__('hata_permissions')` is the site's whole hata_permissions.php (an array): the label is shown as given
    app(Resources::class)->register(new class extends Resource
    {
        public static string $model = Machine::class;

        public function key(): string
        {
            return 'labelled-machines';
        }

        public function form(): array
        {
            return [
                Section::make('hata_permissions')->schema([
                    TextInput::make('name')->label('hata_permissions')->required(),
                ]),
            ];
        }

        public function table(): array
        {
            return [];
        }
    });
    actingAsFormUser(['labelled-machines.create']);

    expect(__('hata_permissions'))->toBeArray();

    Livewire::test('hata::admin.resources.create', ['resource' => 'labelled-machines'])
        ->assertOk()
        ->assertSeeHtml('wire:model="data.name"')
        ->assertSee('hata_permissions');
});

describe('a form card under resources.machines', function () {
    beforeEach(function () {
        SubtitleExtension::register();
        SubtitleExtension::$saves = [];
        SubtitleExtension::$fail = false;
        SubtitleExtension::$duplicate = false;
        SubtitleExtension::$invalid = null;

        Hata::formCards('resources.machines')->add(new FormCard('subtitle', SubtitleExtension::class));
    });

    it('renders, validates with the form and saves with the record', function () {
        actingAsFormUser(['machines.view', 'machines.create', 'machines.edit']);

        machineCreateForm()
            ->assertSeeHtml('data-test="form-card-subtitle"')
            ->assertSeeHtml('wire:model="extensions.subtitle.text"')
            ->assertSet('extensions', ['subtitle' => ['text' => '']])
            ->set('data.name', '')
            ->call('save')
            ->assertHasErrors(['data.name', 'extensions.subtitle.text'])
            ->set('data.name', 'Press')
            ->set('extensions.subtitle.text', 'The big one')
            ->call('save')
            ->assertHasNoErrors();

        $machine = Machine::query()->sole();

        expect(DB::table('entry_subtitles')->where('entry_id', $machine->id)->value('subtitle'))->toBe('The big one')
            ->and(SubtitleExtension::$saves)->toHaveCount(1);

        machineEditForm($machine)->assertSet('extensions.subtitle.text', 'The big one');
    });

    it('rolls the record back when the card fails to save', function () {
        actingAsFormUser(['machines.view', 'machines.edit']);
        $machine = formMachine('Press');
        SubtitleExtension::$invalid = ['text' => 'Taken'];

        machineEditForm($machine)
            ->set('data.name', 'Renamed')
            ->set('extensions.subtitle.text', 'Hello')
            ->call('save')
            ->assertHasErrors(['extensions.subtitle.text'])
            ->assertSet('data.name', 'Renamed');

        expect($machine->fresh()->name)->toBe('Press');
    });
});

it('asks before deleting on the edit page, deletes and goes back to the list', function () {
    actingAsFormUser(['machines.view', 'machines.edit', 'machines.delete']);
    $machine = formMachine('Extruder');

    machineEditForm($machine)
        ->assertSeeHtml('data-test="delete-record"')
        ->mountAction('delete')
        ->assertActionMounted('delete')
        ->assertSee('“Extruder” will be deleted for good.', false)
        ->callMountedAction()
        ->assertRedirect(route('admin.resources.index', ['resource' => 'machines']));

    $this->assertModelMissing($machine);
    Notification::assertNotified(__('hata::resources.messages.deleted', ['title' => 'Extruder']));
});

it('keeps a record that others refer to and says it is in use', function () {
    actingAsFormUser(['makers.view', 'makers.edit', 'makers.delete']);
    $maker = new Maker;
    $maker->forceFill(['name' => 'Siemens'])->save();
    formMachine('Extruder', ['maker_id' => $maker->id]);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'makers', 'record' => $maker->id])
        ->callAction('delete')
        ->assertNoRedirect()
        ->assertNotified(toastOf('danger', __('hata::resources.messages.in_use', ['title' => 'Siemens'])));

    $this->assertModelExists($maker);
});

it('deletes on the edit page only through its header action, which a module may change or remove', function () {
    actingAsFormUser(['machines.view', 'machines.edit', 'machines.delete']);
    $machine = formMachine('Extruder');

    // the list's row action is another placement: changing it leaves the record page's Delete as it is
    Hata::recordActions('resources.machines')->remove('delete');
    machineEditForm($machine)->assertSeeHtml('data-test="delete-record"');

    Hata::headerActions('resources.machines', page: 'edit')->modify('delete', fn (Action $action) => $action->authorize(fn (): bool => false));

    machineEditForm($machine)
        ->assertDontSeeHtml('data-test="delete-record"')
        ->callAction('delete')
        ->assertForbidden();

    Hata::headerActions('resources.machines', page: 'edit')->remove('delete');

    machineEditForm($machine)
        ->assertDontSeeHtml('data-test="delete-record"')
        ->callAction('delete')
        ->assertNotFound();

    $this->assertModelExists($machine);
});

it('refuses a delete without the delete permission', function () {
    actingAsFormUser(['machines.view', 'machines.edit']);
    $machine = formMachine('Extruder');

    machineEditForm($machine)
        ->assertDontSeeHtml('data-test="delete-record"')
        ->callAction('delete')
        ->assertForbidden();

    $this->assertModelExists($machine);
});

it('leads the list\'s New button, its first column and its Edit action to the form pages', function () {
    actingAsFormUser(['machines.view', 'machines.create', 'machines.edit']);
    $machine = formMachine('Extruder');

    Livewire::test('hata::admin.resources.index', ['resource' => 'machines'])
        ->assertSeeHtml('href="'.route('admin.resources.create', ['resource' => 'machines']).'"')
        ->assertSeeHtml('href="'.route('admin.resources.edit', ['resource' => 'machines', 'record' => $machine->id]).'"');
});

it('gives the media library the record\'s edit page', function () {
    $viewer = actingAsFormUser(['machines.view']);
    $machine = formMachine('Extruder');

    expect($machine->mediaUsageUrl('photo_id', $viewer))->toBe(route('admin.resources.edit', ['resource' => 'machines', 'record' => $machine->id]))
        ->and($machine->mediaUsageUrl('photo_id', User::factory()->withPermissions(['admin.access'])->create()))->toBeNull();
});

it('shows a number under a plain text field and keeps it when another field is saved', function (Closure $field) {
    app(Resources::class)->register(new class($field()) extends Resource
    {
        public static string $model = Machine::class;

        public function __construct(private Field $field) {}

        public function key(): string
        {
            return 'numbered-machines';
        }

        public function form(): array
        {
            return [TextInput::make('name'), $this->field];
        }

        public function table(): array
        {
            return [];
        }
    });
    actingAsFormUser(['numbered-machines.view', 'numbered-machines.edit']);
    $machine = formMachine('Drill', ['power' => 750]);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'numbered-machines', 'record' => $machine->id])
        ->assertSet('data.power', '750')
        ->set('data.name', 'Drill 2')
        ->call('save')
        ->assertHasNoErrors();

    expect($machine->fresh()?->power)->toBe(750)
        ->and($machine->fresh()?->name)->toBe('Drill 2');
})->with([
    'TextInput' => [fn () => TextInput::make('power')],
    'Textarea' => [fn () => Textarea::make('power')],
]);
