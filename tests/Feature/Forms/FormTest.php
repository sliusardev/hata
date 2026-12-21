<?php

use Hata\Forms\Components\DatePicker;
use Hata\Forms\Components\Gallery;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Concerns\InteractsWithForm;
use Hata\Forms\Form;
use Hata\Forms\FormPlace;
use Hata\Support\Admin\Forms\FormContext;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;

it('flattens sections into fields in their order', function () {
    $form = Form::make([TextInput::make('a'), Section::make('S')->schema([TextInput::make('b')]), TextInput::make('c')]);

    expect(array_map(fn ($field) => $field->name, $form->fields()))->toBe(['a', 'b', 'c'])
        ->and($form->place)->toBe(FormPlace::Page)
        ->and($form->field('b'))->toBeInstanceOf(TextInput::class)
        ->and($form->field('x'))->toBeNull();
});

it('lays out the main and side columns', function () {
    $a = TextInput::make('a');
    $section = Section::make('S')->schema([TextInput::make('b')]);
    $c = TextInput::make('c');
    $note = TextInput::make('note')->aside();
    $meta = Section::make('Meta')->schema([TextInput::make('d')])->aside();

    $form = Form::make([$a, $section, $note, $c, $meta]);

    expect($form->layout())->toBe(['main' => [$a, $section, $c], 'side' => [$note, $meta], 'modal' => []])
        ->and($form->groups('main'))->toBe([
            ['container' => null, 'fields' => [$a]],
            ['container' => $section, 'fields' => $section->fields],
            ['container' => null, 'fields' => [$c]],
        ])
        ->and($form->groups('side'))->toBe([
            ['container' => null, 'fields' => [$note]],
            ['container' => $meta, 'fields' => $meta->fields],
        ]);
});

it('refuses a component that is not a field or a section', function () {
    Form::make(['x']);
})->throws(InvalidArgumentException::class, 'A page form holds fields, sections and tabs only, not [string].');

it('keys rules by the state path', function () {
    $rules = Form::make([TextInput::make('a')->required(), TextInput::make('b')])->rules();

    expect($rules)->toBe([
        'data.a' => ['required', 'string', 'max:255'],
        'data.b' => ['nullable', 'string', 'max:255'],
    ]);
});

it('leaves placeholders out of the values', function () {
    $form = Form::make([TextInput::make('a'), Placeholder::make('note')->content('Read me')]);

    expect(array_map(fn ($field) => $field->name, $form->valueFields()))->toBe(['a'])
        ->and(array_map(fn ($field) => $field->name, $form->fields()))->toBe(['a', 'note'])
        ->and($form->rules())->not->toHaveKey('data.note')
        ->and($form->stateFor(null))->toBe(['a' => '']);
});

it('builds the state from an array, a model or nothing', function () {
    $form = Form::make([TextInput::make('name'), DatePicker::make('released_on'), TextInput::make('a')]);
    $machine = new Machine;
    $machine->forceFill(['name' => 'Press', 'released_on' => '2026-03-04']);

    expect($form->stateFor(['a' => 'x'])['a'])->toBe('x')
        ->and($form->stateFor(['a' => 'x'])['name'])->toBe('')
        ->and($form->stateFor($machine)['released_on'])->toBe('2026-03-04')
        ->and($form->stateFor($machine)['name'])->toBe('Press')
        ->and($form->stateFor(null)['a'])->toBe('');
});

it('dehydrates through each field\'s storage', function () {
    $form = Form::make([TextInput::make('n')->integer(), RichEditor::make('body'), TextInput::make('left')]);

    expect($form->dehydrate(['n' => '5', 'body' => '<p>x</p><script>y</script>']))->toBe(['n' => 5, 'body' => '<p>x</p>']);
});

it('validates the state with labels', function () {
    $form = Form::make([TextInput::make('a')->required()])->labelsUsing(fn ($field) => 'Title of '.$field->name);

    try {
        $form->validateState(['a' => '']);
        $this->fail('The state was valid.');
    } catch (ValidationException $exception) {
        expect(array_keys($exception->errors()))->toBe(['data.a'])
            ->and($exception->errors()['data.a'][0])->toContain('Title of a');
    }

    expect($form->validateState(['a' => ' x ']))->toBe(['a' => 'x']);
});

it('lists the media of pickers and of rich text separately', function () {
    $form = Form::make([MediaFile::make('photo'), Gallery::make('gallery'), RichEditor::make('body')]);
    $state = ['photo' => 3, 'gallery' => [4, 3, 5], 'body' => '<p><img src="/x" data-media-id="7"></p>'];

    expect($form->mediaIds($state))->toBe([3, 4, 5])
        ->and($form->editorImageIds($state))->toBe([7])
        ->and($form->richTextNames())->toBe(['body']);
});

it('fills a bound component and refuses when unbound', function () {
    $component = Livewire::test(new class extends Component
    {
        use InteractsWithForm;

        public function mount(): void
        {
            $this->form->fill(['title' => 'Hello']);
        }

        protected function makeForm(): Form
        {
            return Form::make([TextInput::make('title'), TextInput::make('subtitle')]);
        }

        protected function formContext(): FormContext
        {
            return new FormContext('pages.test', null, null, false);
        }

        public function render(): string
        {
            return '<div>{{ $this->form->field(\'title\')->name }}</div>';
        }
    });

    $component->assertSet('data', ['title' => 'Hello', 'subtitle' => ''])
        ->assertSee('title');

    expect(fn () => Form::make([TextInput::make('a')])->fill())->toThrow(LogicException::class);
});
