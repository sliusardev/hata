<?php

namespace Tests\Fixtures\Resources;

use Hata\Forms\Components\DatePicker;
use Hata\Forms\Components\Gallery;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Resources\Resource;
use Hata\Tables\Columns\IconColumn;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Filters\SelectFilter;
use Hata\Tables\Filters\TernaryFilter;

class MachineResource extends Resource
{
    public static string $model = Machine::class;

    public function form(): array
    {
        return [
            TextInput::make('name')->required(),
            Select::make('maker_id')->relationship('maker', 'name'),
            TextInput::make('model'),
            TextInput::make('power')->numeric(),
            Toggle::make('featured'),
            MediaFile::make('photo_id'),
            Gallery::make('gallery'),
            RichEditor::make('body'),
            DatePicker::make('released_on'),
            Repeater::make('specs')->relationship()->schema([
                TextInput::make('name')->required(),
                TextInput::make('value')->required(),
                TextInput::make('unit'),
            ])->orderColumn('position'),
        ];
    }

    public function table(): array
    {
        return [
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('maker.name'),
            IconColumn::make('featured')->boolean(),
            TextColumn::make('updated_at')->date()->sortable()->visibleFrom('md'),
        ];
    }

    public function filters(): array
    {
        return [SelectFilter::make('maker')->relationship('maker', 'name'), TernaryFilter::make('featured')];
    }
}
