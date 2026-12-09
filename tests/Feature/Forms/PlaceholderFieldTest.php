<?php

use App\Models\User;
use Hata\Actions\Content\CreateEntry;
use Hata\Actions\Content\UpdateEntry;
use Hata\Content\ContentType;
use Hata\Enums\SystemRole;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\TextInput;
use Hata\Models\Entry;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Content\EntryInput;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\HtmlString;
use Livewire\Livewire;
use Tests\Fixtures\Forms\SubtitleExtension;
use Tests\Fixtures\Resources\Machine;

beforeEach(function () {
    SubtitleExtension::register();
    app(ContentTypes::class)->register(infoFieldNotesType());
    seedRolesAndPermissions();

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);

    $this->admin = User::factory()->withRole(SystemRole::SuperAdmin->value)->create();
});

/**
 * A site's type with a content Placeholder, a view Placeholder and two fields that hold values, one of them searchable and shared.
 */
function infoFieldNotesType(): ContentType
{
    return new class extends ContentType
    {
        public function key(): string
        {
            return 'notes';
        }

        public function label(): string
        {
            return 'Note';
        }

        public function icon(): string
        {
            return 'document';
        }

        public function hierarchical(): bool
        {
            return false;
        }

        public function base(string $locale): ?string
        {
            return 'notes';
        }

        public function fields(): array
        {
            return [
                Placeholder::make('notice')->content('Prices are set by the shop module.')->label('About prices'),
                TextInput::make('subtitle')->searchable(),
                Placeholder::make('figures')->blade('form-fixtures::info-field'),
                TextInput::make('code')->shared()->searchable(),
            ];
        }
    };
}

/**
 * Stores a note through the save action, with values posted for the Placeholder fields too.
 */
function infoFieldNote(User $actor): Entry
{
    return app(CreateEntry::class)->handle($actor, app(ContentTypes::class)->get('notes'), 'en', [
        'title' => 'First', 'slug' => 'first', 'parent_id' => null, 'author_id' => null, 'image_id' => null,
        'status' => 'published', 'published_at' => null, 'excerpt' => null, 'seo_title' => null,
        'seo_description' => null, 'body' => null,
        'fields' => ['subtitle' => 'Alpha', 'code' => 'N-1', 'notice' => 'forged', 'figures' => ['forged']],
    ]);
}

/**
 * Registers a resource over the machines whose form holds a Placeholder of each kind, one inside a section.
 */
function infoFieldMachines(): Resource
{
    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        public function key(): string
        {
            return 'info-machines';
        }

        public function form(): array
        {
            return [
                Section::make('Main')->schema([
                    TextInput::make('name')->required()->searchable(),
                    Placeholder::make('notice')->content('Check the power before saving.'),
                ]),
                Placeholder::make('figures')->blade('form-fixtures::info-field')->aside(),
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

it('draws a text and a view in a content type\'s form, with the record and the context, and holds no value for them', function () {
    $this->actingAs($this->admin);

    $create = Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.content.create', ['type' => 'notes']);

    expect($create->get('form.fields'))->toBe(['subtitle' => '', 'code' => ''])
        ->and($create->html())->toContain('data-test="info-notice"')
        ->toContain('About prices')
        ->toContain('Prices are set by the shop module.')
        ->toContain('Field view for content.notes; record none.')
        ->not->toContain('form.fields.notice');

    $entry = infoFieldNote($this->admin);
    $edit = Livewire::test('hata::admin.content.edit', ['type' => 'notes', 'entry' => $entry]);

    expect($edit->get('form.fields'))->toBe(['subtitle' => 'Alpha', 'code' => 'N-1'])
        ->and($edit->html())->toContain("Field view for content.notes; record {$entry->id}.");
});

it('leaves a Placeholder out of the entry save, its validation and the stored fields', function () {
    $this->actingAs($this->admin);
    $type = app(ContentTypes::class)->get('notes');
    $entry = infoFieldNote($this->admin);

    // the shared code is kept with the group, the subtitle with the record, the Placeholder nowhere
    expect($entry->fields)->toBe(['subtitle' => 'Alpha'])
        ->and($entry->fieldValue('code'))->toBe('N-1')
        ->and($entry->fieldValue('notice'))->toBeNull()
        ->and(EntryInput::validate($type, 'en', null, [
            'title' => 'Second', 'slug' => 'second', 'status' => 'draft',
            'fields' => ['subtitle' => 'Gamma', 'code' => 'N-2', 'notice' => ['not', 'text'], 'figures' => 'forged'],
        ])['fields'])->toBe(['subtitle' => 'Gamma', 'code' => 'N-2']);

    app(UpdateEntry::class)->handle($this->admin, $entry, [...$entry->copyFor('en'), 'title' => 'First', 'slug' => 'first', 'fields' => ['subtitle' => 'Beta', 'code' => 'N-1', 'notice' => 'again']]);

    expect($entry->fresh()?->fields)->toBe(['subtitle' => 'Beta']);

    Livewire::test('hata::admin.content.edit', ['type' => 'notes', 'entry' => $entry])
        ->set('form.fields.notice', 'forged')
        ->call('save')
        ->assertHasNoErrors();

    expect($entry->fresh()?->fields)->toBe(['subtitle' => 'Beta'])
        ->and($entry->fresh()?->fieldValue('notice'))->toBeNull();
});

it('keeps a Placeholder out of the search index and a translation\'s copy', function () {
    $type = app(ContentTypes::class)->get('notes');
    $entry = infoFieldNote($this->admin);

    expect(array_map(fn ($field) => $field->name, $type->searchableFields()))->toBe(['subtitle', 'code'])
        ->and(array_map(fn ($field) => $field->name, $type->valueFields()))->toBe(['subtitle', 'code'])
        ->and(array_map(fn ($field) => $field->name, $type->localFormFields()))->toBe(['notice', 'subtitle', 'figures'])
        ->and($entry->copyFor('uk')['fields'])->toBe(['subtitle' => 'Alpha', 'code' => 'N-1'])
        ->and((string) $entry->search_index)->not->toContain('forged');
});

it('refuses required, rules, shared, searchable and translatable on a Placeholder', function (Closure $declare, string $what) {
    expect($declare)->toThrow(InvalidArgumentException::class, "The Placeholder [notice] only shows information and holds no value: it cannot be {$what}.");
})->with([
    'required' => [fn () => Placeholder::make('notice')->required(), 'required'],
    'rules' => [fn () => Placeholder::make('notice')->rules(['max:5']), 'given rules'],
    'shared' => [fn () => Placeholder::make('notice')->shared(), 'shared'],
    'searchable' => [fn () => Placeholder::make('notice')->searchable(), 'searchable'],
    'translatable' => [fn () => Placeholder::make('notice')->translatable(), 'translatable'],
]);

it('cannot be in a row: a repeater and a relationship Repeater refuse it', function () {
    expect(fn () => Repeater::make('slides')->schema([Placeholder::make('notice')->content('Hint')]))
        ->toThrow(InvalidArgumentException::class, 'The sub-field [notice] of the repeater [slides] cannot be in a row.')
        ->and(Repeater::make('specs')->relationship()->schema([TextInput::make('name'), Placeholder::make('notice')])->problemWithSubFields())
        ->toContain('notice');
});

it('draws a Placeholder of each kind in a resource\'s form, inside a section too, and never saves or validates it', function () {
    infoFieldMachines();
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'info-machines.create', 'info-machines.view', 'info-machines.edit'])->create());

    $create = Livewire::test('hata::admin.resources.create', ['resource' => 'info-machines']);
    $html = $create->html();

    expect($create->get('data'))->toBe(['name' => ''])
        ->and(strpos($html, 'Check the power before saving.'))->toBeGreaterThan(strpos($html, 'data-test="form-section-main"'))
        ->and($html)->toContain('Field view for resources.info-machines; record none.')
        ->and(strpos($html, 'data-test="info-figures"'))->toBeGreaterThan(strpos($html, 'data-test="form-side"'));

    // the Placeholder's name is no column of the table: writing it would fail
    $create->set('data.name', 'Extruder')->set('data.notice', 'forged')->call('save')->assertHasNoErrors();

    $machine = Machine::query()->where('name', 'Extruder')->firstOrFail();
    $resource = app(Resources::class)->get('info-machines');
    $form = ResourceForm::for($resource);

    expect(array_keys($form->rules($machine)))->toBe(['data.name'])
        ->and(array_keys($form->stateFor($machine)))->toBe(['name'])
        ->and(array_keys($form->searchTexts($machine)))->toBe(['name'])
        ->and(Livewire::test('hata::admin.resources.edit', ['resource' => 'info-machines', 'record' => $machine->id])->html())
        ->toContain("Field view for resources.info-machines; record {$machine->id}.");
});

it('refuses a Placeholder with neither a text nor a view when its content type or its resource registers', function () {
    $type = new class extends ContentType
    {
        public function key(): string
        {
            return 'empty-notes';
        }

        public function label(): string
        {
            return 'Empty note';
        }

        public function icon(): string
        {
            return 'document';
        }

        public function hierarchical(): bool
        {
            return false;
        }

        public function base(string $locale): ?string
        {
            return 'empty-notes';
        }

        public function fields(): array
        {
            return [Placeholder::make('blank')];
        }
    };

    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        public function key(): string
        {
            return 'empty-info-machines';
        }

        public function form(): array
        {
            return [Section::make('Main')->schema([TextInput::make('name'), Placeholder::make('blank')->label('Heading only')])];
        }

        public function table(): array
        {
            return [];
        }
    };

    $message = 'The Placeholder [blank] shows nothing: give it a content with content() or a view with blade().';

    expect(fn () => app(ContentTypes::class)->register($type))->toThrow(InvalidArgumentException::class, $message)
        ->and(fn () => app(Resources::class)->register($resource))->toThrow(InvalidArgumentException::class, $message)
        ->and(app(ContentTypes::class)->find('empty-notes'))->toBeNull()
        ->and(app(Resources::class)->find('empty-info-machines'))->toBeNull();
});

it('heads a Placeholder on a resource\'s form by the site\'s hata_resources line for it, else by its own label, else not at all', function () {
    infoFieldMachines();
    app('translator')->addLines(['hata_resources.info-machines.fields.figures' => 'Machine figures'], 'en');
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'info-machines.create'])->create());

    $html = Livewire::test('hata::admin.resources.create', ['resource' => 'info-machines'])->html();
    $figures = substr($html, (int) strpos($html, 'data-test="info-figures"'), 400);
    $notice = substr($html, (int) strpos($html, 'data-test="info-notice"'), 2500);

    expect($figures)->toContain('Machine figures')
        ->and($notice)->toContain('Check the power before saving.')
        ->not->toContain('hata_resources.info-machines.fields.notice');

    $form = ResourceForm::for(app(Resources::class)->get('info-machines'));

    expect($form->headingFor(Placeholder::make('figures')->content('Hint')->label('About power')))->toBe('About power')
        ->and($form->headingFor(Placeholder::make('figures')->content('Hint')))->toBe('Machine figures')
        ->and($form->headingFor(Placeholder::make('notice')->content('Hint')))->toBeNull();
});

it('prints a string content escaped, an HtmlString as it is, and a Closure with the record and the context', function () {
    $record = (new Machine)->forceFill(['name' => 'Lathe']);

    expect((string) Placeholder::make('a')->content('<b>plain</b>')->contentFor())->toBe('<b>plain</b>')
        ->and(e(Placeholder::make('a')->content('<b>plain</b>')->contentFor()))->toBe('&lt;b&gt;plain&lt;/b&gt;')
        ->and(e(Placeholder::make('b')->content(new HtmlString('<b>bold</b>'))->contentFor()))->toBe('<b>bold</b>')
        ->and(Placeholder::make('c')->content(fn (?Machine $machine): string => 'Name: '.$machine?->name)->contentFor($record))->toBe('Name: Lathe')
        ->and(e(Placeholder::make('d')->content(fn (): HtmlString => new HtmlString('<i>x</i>'))->contentFor($record)))->toBe('<i>x</i>');
});
