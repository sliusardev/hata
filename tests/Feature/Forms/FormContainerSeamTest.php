<?php

use App\Models\User;
use Hata\Forms\Components\Tab;
use Hata\Forms\Components\Tabs;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Form;
use Hata\Forms\Schema;
use Hata\Hata;
use Hata\Resources\Resource;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Tests\Fixtures\Forms\TestGrid;
use Tests\Fixtures\Resources\Machine;

/*
 * The container seam: a container class the form core has never heard of (a test-only grid with a view of its own)
 * works in a resource form as a section does, with no change to `Form` or `Schema`.
 */

beforeEach(function () {
    seedRolesAndPermissions();
    View::addNamespace('fixtures', dirname(__DIR__, 2).'/fixtures/views');

    Hata::resources()->register(new class extends Resource
    {
        public static string $model = Machine::class;

        public function key(): string
        {
            return 'grid-desks';
        }

        public function form(): array
        {
            return [
                TextInput::make('name')->required(),
                TestGrid::make()->schema([
                    TextInput::make('model')->required(),
                    TextInput::make('power')->numeric()->visibleJs(<<<'JS'
                        $get('name') === 'Press'
                        JS),
                ]),
                TestGrid::make()->aside()->schema([TextInput::make('body')]),
            ];
        }

        public function table(): array
        {
            return [];
        }
    });

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'grid-desks.view', 'grid-desks.create', 'grid-desks.edit'])->create());
});

it('lays a new container out in its column and lists its fields as the form\'s', function () {
    $form = Form::make([TextInput::make('a'), TestGrid::make()->schema([TextInput::make('b')]), TestGrid::make()->aside()->schema([TextInput::make('c')])]);

    expect(array_map(fn ($field) => $field->name, $form->fields()))->toBe(['a', 'b', 'c'])
        ->and($form->layout()['main'][1])->toBeInstanceOf(TestGrid::class)
        ->and($form->layout()['side'][0])->toBeInstanceOf(TestGrid::class)
        ->and($form->groups('main')[1]['container'])->toBeInstanceOf(TestGrid::class);

    $tabbed = Form::make([Tabs::make()->tabs([Tab::make('Main')->schema([TestGrid::make()->schema([TextInput::make('d')])])])]);

    expect($tabbed->tabPaths())->toBe(['d' => ['main']])
        ->and(Schema::narrow(TestGrid::make()->schema([TextInput::make('e'), TextInput::make('f')]), fn ($field): bool => $field->name === 'f', fn () => null)?->children())
        ->toHaveCount(1);
});

it('draws a new container through its own view, its fields at data.<name> with their visibleJs()', function () {
    $html = Livewire::test('hata::admin.resources.create', ['resource' => 'grid-desks'])->assertOk()->html();

    preg_match('/data-test="form-main".*?data-test="form-side"/s', $html, $main);

    expect(substr_count($html, 'data-test="test-grid"'))->toBe(2)
        ->and($main[0] ?? '')->toMatch('/wire:key="form-main-grid-1" data-test="test-grid">.*data-test="field-model".*data-test="field-power"/s')
        ->and($html)->toContain('wire:model="data.model"')
        ->and($html)->toContain('wire:model="data.power"')
        ->and($html)->toMatch('/data-test="field-power"[^>]*x-show="[^"]*\$get\(&#039;name&#039;\) === &#039;Press&#039;/')
        ->and($html)->toMatch('/data-test="form-side".*data-test="test-grid".*data-test="field-body"/s');
});

it('validates and saves the fields of a new container', function () {
    Livewire::test('hata::admin.resources.create', ['resource' => 'grid-desks'])
        ->set('data.name', 'Press')
        ->call('save')
        ->assertHasErrors(['data.model']);

    Livewire::test('hata::admin.resources.create', ['resource' => 'grid-desks'])
        ->set('data.name', 'Press')
        ->set('data.model', 'P-1')
        ->set('data.power', '75')
        ->set('data.body', 'Strong')
        ->call('save')
        ->assertHasNoErrors();

    $machine = Machine::query()->sole();

    expect($machine->only(['name', 'model', 'power', 'body']))->toBe(['name' => 'Press', 'model' => 'P-1', 'power' => 75, 'body' => 'Strong']);
});
