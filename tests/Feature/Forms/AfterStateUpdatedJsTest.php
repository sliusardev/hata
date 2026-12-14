<?php

use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\TextInput;
use Hata\Forms\FormPlace;

it('watches the field\'s value in the browser with $state, $old, $get and $set, and has nothing without code', function () {
    $field = TextInput::make('name')->afterStateUpdatedJs(<<<'JS'
        $set('code', ($state ?? '').toUpperCase())
        JS);

    expect($field->xAfterStateUpdated('data.name'))
        ->toStartWith('void $wire.$watch(\'data.name\', ($state, $old) => {')
        ->toContain('const $get = (path) =>')
        ->toContain("const \$set = (path, value) => \$wire.\$set('data.' + path, value, false);")
        ->toContain("\$set('code', (\$state ?? '').toUpperCase())")
        ->and(TextInput::make('name')->xAfterStateUpdated('data.name'))->toBeNull()
        ->and(TextInput::make('name')->afterStateUpdatedJs('  ')->afterStateUpdatedJs)->toBeNull();
});

it('is a resource\'s and a page\'s field method only', function () {
    $field = TextInput::make('name')->afterStateUpdatedJs('console.log($state)');

    expect($field->problemIn(FormPlace::Resource))->toBeNull()
        ->and($field->problemIn(FormPlace::Page))->toBeNull()
        ->and($field->problemIn(FormPlace::ContentType))->toContain('afterStateUpdatedJs()')
        ->and($field->problemIn(FormPlace::ThemeSettings))->toContain('afterStateUpdatedJs()')
        ->and(fn () => Repeater::make('rows')->schema([$field]))->toThrow(InvalidArgumentException::class, 'afterStateUpdatedJs()');
});
