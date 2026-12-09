<?php

use Hata\Forms\Components\Relationships\BelongsToSelect;
use Hata\Forms\Components\Relationships\HasManyRepeater;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Columns\ViewColumn;
use Hata\Tables\Filters\SelectFilter;
use Tests\Fixtures\Resources\Machine;

/**
 * A resource of machines whose form holds the given fields.
 *
 * @param  list<mixed>  $form
 */
function refusalsMachines(array $form): Resource
{
    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        /** @var list<mixed> */
        public array $declared = [];

        public function key(): string
        {
            return 'refusal-machines';
        }

        public function form(): array
        {
            return $this->declared;
        }

        public function table(): array
        {
            return [];
        }
    };
    $resource->declared = $form;

    return $resource;
}

it('refuses a relationship Select named other than the relation\'s foreign key, naming the key to use', function () {
    $resource = refusalsMachines([TextInput::make('name'), Select::make('maker')->relationship('maker', 'name')]);

    expect(fn () => ResourceForm::for($resource)->fields())
        ->toThrow(InvalidArgumentException::class, 'The Select [maker] of the resource [refusal-machines] chooses the relation [maker], which writes [maker_id]: name the field maker_id.');
});

it('accepts a relationship Select named by its foreign key', function () {
    $resource = refusalsMachines([TextInput::make('name'), Select::make('maker_id')->relationship('maker', 'name')]);

    expect(ResourceForm::for($resource)->field('maker_id'))->toBeInstanceOf(BelongsToSelect::class);
});

it('refuses counts() on a column not named <relation>_count', function () {
    expect(fn () => TextColumn::make('machines')->counts('machines'))
        ->toThrow(InvalidArgumentException::class, 'The column [machines] counts [machines], so it is named machines_count.')
        ->and(fn () => TextColumn::make('total')->counts('specLines'))
        ->toThrow(InvalidArgumentException::class, 'so it is named spec_lines_count.')
        ->and(TextColumn::make('spec_lines_count')->counts('specLines'))->toBeInstanceOf(TextColumn::class);
});

it('refuses a SelectFilter with neither options() nor relationship() when it is compiled', function () {
    $resource = refusalsMachines([TextInput::make('name')]);

    expect(fn () => SelectFilter::make('status')->toTableFilter($resource, 10))
        ->toThrow(InvalidArgumentException::class, 'The SelectFilter [status] of [refusal-machines] offers nothing: give it options() or relationship().')
        ->and(SelectFilter::make('status')->options(['new' => 'New'])->toTableFilter($resource, 10)->key)->toBe('status');
});

it('refuses a ViewColumn without a view when it is compiled', function () {
    $resource = refusalsMachines([TextInput::make('name')]);

    expect(fn () => ViewColumn::make('stock')->toTableColumn($resource, 10))
        ->toThrow(InvalidArgumentException::class, 'The ViewColumn [stock] draws nothing: give it a view with view().');
});

it('carries what was set on a Select before relationship() into the relationship field', function () {
    $field = Select::make('maker_id')->label('Who made it')->helperText('pick one')->required()->rules(['integer'])->aside()
        ->relationship('maker', 'title');

    expect($field)->toBeInstanceOf(BelongsToSelect::class)
        ->and($field->name)->toBe('maker_id')
        ->and($field->relation)->toBe('maker')
        ->and($field->titleAttribute)->toBe('title')
        ->and($field->labelKey)->toBe('Who made it')
        ->and($field->getHelperText())->toBe('pick one')
        ->and($field->isRequired)->toBeTrue()
        ->and($field->isAside)->toBeTrue()
        ->and($field->validationRules())->toContain('integer');
});

it('carries a Repeater\'s settings into the relationship field, its row limit only when one was given', function () {
    $given = Repeater::make('specs')->label('Specs')->schema([TextInput::make('name')])->maxItems(7)->aside()->relationship();
    $default = Repeater::make('specs')->schema([TextInput::make('name')])->relationship('specLines');

    expect($given)->toBeInstanceOf(HasManyRepeater::class)
        ->and($given->relation)->toBe('specs')
        ->and($given->labelKey)->toBe('Specs')
        ->and($given->isAside)->toBeTrue()
        ->and(array_map(fn ($field) => $field->name, $given->subFields))->toBe(['name'])
        ->and($given->maxRows)->toBe(7)
        ->and($default->relation)->toBe('specLines')
        ->and($default->maxRows)->toBe((new HasManyRepeater('specs'))->maxRows)
        ->and($default->maxRows)->not->toBe((new Repeater('specs'))->maxRows);
});
