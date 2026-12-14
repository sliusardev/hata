<?php

namespace Tests\Fixtures;

use Hata\Content\ContentType;
use Hata\Forms\Components\DatePicker;
use Hata\Forms\Components\Gallery;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;

/**
 * Test-only type with one field of every kind; `price` is shared between languages.
 */
class ProductsType extends ContentType
{
    public function key(): string
    {
        return 'products';
    }

    public function modelLabel(): string
    {
        return 'Product';
    }

    public function pluralModelLabel(): string
    {
        return 'Products';
    }

    public function navigationIcon(): string
    {
        return 'shopping-bag';
    }

    public function hierarchical(): bool
    {
        return false;
    }

    public function base(string $locale): ?string
    {
        return 'products';
    }

    public function fields(): array
    {
        return [
            TextInput::make('subtitle'),
            Textarea::make('summary'),
            RichEditor::make('details'),
            TextInput::make('price')->numeric()->shared()->required(),
            DatePicker::make('released'),
            Toggle::make('featured'),
            Select::make('size')->options(['s' => 'Small', 'l' => 'Large']),
            MediaFile::make('cover'),
            Gallery::make('photos'),
        ];
    }
}
