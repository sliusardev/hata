<?php

use App\Models\User;
use Hata\Forms\Components\Builder;
use Hata\Forms\Components\Builder\Block;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\TextInput;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Illuminate\Support\Facades\Lang;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;

beforeEach(function () {
    seedRolesAndPermissions();

    app(Resources::class)->register(new class extends Resource
    {
        public static string $model = Machine::class;

        public function key(): string
        {
            return 'brochure-machines';
        }

        public function form(): array
        {
            return [
                TextInput::make('name')->required(),
                // the machines' JSON column `gallery` (an `array` cast) holds the blocks
                Builder::make('gallery')->blocks([
                    Block::make('hero')->icon('photo')->schema([TextInput::make('title')->required()]),
                    Block::make('specs')->schema([
                        RichEditor::make('intro'),
                        Repeater::make('rows')->schema([TextInput::make('label'), TextInput::make('value')]),
                    ]),
                ])->cloneable(),
            ];
        }

        public function table(): array
        {
            return [];
        }
    });

    Lang::addLines([
        'hata_resources.brochure-machines.fields.gallery.label' => 'Sections',
        'hata_resources.brochure-machines.fields.gallery.blocks.hero.label' => 'Banner',
        'hata_resources.brochure-machines.fields.gallery.blocks.hero.fields.title' => 'Headline',
        'hata_resources.brochure-machines.fields.gallery.blocks.specs.fields.rows.label' => 'Lines',
        'hata_resources.brochure-machines.fields.gallery.blocks.specs.fields.rows.fields.value' => 'Amount',
    ], 'en');

    $this->actingAs(User::factory()->withRole('super-admin')->create());
});

it('saves the blocks into the model\'s JSON column and opens them as saved', function () {
    Livewire::test('hata::admin.resources.create', ['resource' => 'brochure-machines'])
        ->set('data.name', 'Mower')
        ->rowAction('add', 'gallery', null, ['type' => 'hero'])
        ->rowAction('add', 'gallery', null, ['type' => 'specs'])
        ->rowAction('add', 'gallery.1.rows')
        ->set('data.gallery.0.data.title', 'Quiet and fast')
        ->set('data.gallery.1.data.intro', '<p>Built <em>to last</em></p>')
        ->set('data.gallery.1.data.rows.0.label', 'Power')
        ->set('data.gallery.1.data.rows.0.value', '2 kW')
        ->call('save')
        ->assertHasNoErrors();

    $machine = Machine::query()->where('name', 'Mower')->sole();
    $blocks = [
        ['type' => 'hero', 'data' => ['title' => 'Quiet and fast']],
        ['type' => 'specs', 'data' => ['intro' => '<p>Built <em>to last</em></p>', 'rows' => [['label' => 'Power', 'value' => '2 kW']]]],
    ];

    expect(keysSorted($machine->gallery))->toBe(keysSorted($blocks));

    $edit = Livewire::test('hata::admin.resources.edit', ['resource' => 'brochure-machines', 'record' => $machine->id])->assertOk();

    expect(array_column($edit->get('data.gallery'), 'type'))->toBe(['hero', 'specs']);

    $edit->call('save')->assertHasNoErrors();

    expect(keysSorted($machine->fresh()->gallery))->toBe(keysSorted($blocks));
});

it('names the builder, its blocks and their fields under the resource\'s own label key', function () {
    $form = Livewire::test('hata::admin.resources.create', ['resource' => 'brochure-machines'])
        ->rowAction('add', 'gallery', null, ['type' => 'hero'])
        ->rowAction('add', 'gallery', null, ['type' => 'specs'])
        ->rowAction('add', 'gallery.1.rows')
        ->assertSeeText('Sections')
        ->assertSeeText('Banner')
        ->assertSeeText('Headline')
        ->assertSeeText('Lines')
        ->assertSeeText('Amount')
        // without a line, the headline of the name
        ->assertSeeText('Specs')
        ->assertSeeText('Intro')
        ->set('data.name', 'Mower')
        ->call('save');

    expect($form->errors()->first('data.gallery.0.data.title'))->toContain('Headline');
});
