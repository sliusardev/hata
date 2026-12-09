---
title: Forms and fields
description: Build a resource's form with fields, a section and validation, and see where else the same fields work.
---

Every form you write for Hata is a list of field objects from `Hata\Forms\Components`. The names are Filament's
(`TextInput`, `Select`, `Toggle`, `RichEditor`, `Repeater`, `Section`, …), so if you know Filament you already know
most of them. The same fields work in three places:

- a **resource's form** (your own Eloquent model in the admin);
- a **content type's** or **block type's** `fields()` (extra values of a page, a post, a block);
- a **theme's settings** (the phone number in the footer, the accent colour).

This guide builds one resource form step by step. Every field and method is in the
[Forms and fields reference](/hata/reference/forms/).

## 1. The model and the resource

We continue the equipment catalogue from [Your own data](/hata/data/resources-and-pages/). The table has these
columns:

```php
Schema::create('equipment', function (Blueprint $table) {
    $table->id();
    $table->string('name');
    $table->string('sku')->unique();
    $table->foreignId('equipment_category_id')->nullable()->constrained()->nullOnDelete();
    $table->string('condition')->nullable();
    $table->text('summary')->nullable();
    $table->unsignedBigInteger('photo_id')->nullable();
    $table->date('bought_on')->nullable();
    $table->boolean('featured')->default(false);
    $table->searchable();
    $table->timestamps();
});
```

`php artisan hata:resource Equipment` writes a first form from these columns. Open
`app/Hata/Resources/EquipmentResource.php` and replace `form()` with the version we build below.

## 2. The first fields

A field's name is the model's attribute it edits:

```php
use Hata\Forms\Components\{DatePicker, MediaFile, Placeholder, Section, Select, TextInput, Textarea, Toggle};

public function form(): array
{
    return [
        TextInput::make('name')->required()->searchable(),
        TextInput::make('sku'),
        Select::make('condition')->options([
            'new' => 'hata_resources.equipment.conditions.new',
            'used' => 'hata_resources.equipment.conditions.used',
        ]),
        Textarea::make('summary'),
    ];
}
```

- `required()` makes the value compulsory.
- `searchable()` lets the list's search find the record by its name. The model needs the `Searchable` trait and the
  `search_index` column (`$table->searchable()`).
- A `Select`'s options are `value => label`; a label may be a translation key or plain text.

The labels come from `lang/<locale>/hata_resources.php`, one file per admin language:

```php
return [
    'equipment' => [
        'label' => 'Equipment',
        'plural' => 'Equipment',
        'fields' => ['name' => 'Name', 'sku' => 'SKU', 'condition' => 'Condition', 'summary' => 'Summary'],
        'conditions' => ['new' => 'New', 'used' => 'Used'],
    ],
];
```

## 3. A relation, a photo and a date

```php
Select::make('equipment_category_id')->relationship('category', 'name'),
MediaFile::make('photo_id')->accept('image'),
DatePicker::make('bought_on'),
```

- `Select::relationship()` lists the records of the model's `belongsTo` relation `category`, named by their `name`.
  The field is named by the relation's foreign key, here `equipment_category_id`. With more than 200 categories it
  becomes a button that opens a search dialog.
- `MediaFile` picks one file of the media library (an upload goes into the library first). The column holds the
  file's id.
- `DatePicker` stores the day as `Y-m-d`.

## 4. A section and the side column

Long forms read better in groups. A `Section` draws its fields in a card with a heading; `aside()` sends a field or a
section to the narrow column on the right:

```php
public function form(): array
{
    return [
        TextInput::make('name')->required()->searchable(),
        TextInput::make('sku'),
        Select::make('equipment_category_id')->relationship('category', 'name'),
        Textarea::make('summary'),

        Section::make('hata_resources.equipment.sections.purchase')->schema([
            Select::make('condition')->options([
                'new' => 'hata_resources.equipment.conditions.new',
                'used' => 'hata_resources.equipment.conditions.used',
            ]),
            DatePicker::make('bought_on'),
        ]),

        Section::make('hata_resources.equipment.sections.publishing')->schema([
            Toggle::make('featured'),
            MediaFile::make('photo_id')->accept('image'),
        ])->aside(),
    ];
}
```

A section only arranges the form: its fields are saved and validated exactly as if they were listed one by one.

## 5. Validation

Each field kind brings its own rules (a `TextInput` is a string of at most 255 characters, a `DatePicker` a date, a
`MediaFile` an existing file). Add your own with `rules()`, which takes any Laravel rule:

```php
TextInput::make('sku')
    ->required()
    ->unique()
    ->rules(['alpha_dash', 'max:32'])
    ->helperText('hata_resources.equipment.hints.sku'),
```

- `unique()` checks that no other record holds the same SKU (the record itself excepted).
- `helperText()` draws a short hint under the label.

When a rule fails, Save keeps the form as it is and shows the message under the field, named by its label. The server
checks everything again on save, so a forged request is just another field error.

## 6. A note among the fields

`Placeholder` shows information without an input: a notice, or figures the record already holds.

```php
Placeholder::make('stock_note')->content('hata_resources.equipment.hints.stock'),
```

It holds no value: it is never validated or saved.

## The same fields elsewhere

A content type takes the same fields in `fields()`, with two of its own options: `shared()` (one value for every
language of a record) and the link fields `Link` and `MenuItems`:

```php
public function fields(): array
{
    return [
        TextInput::make('subtitle'),
        TextInput::make('price')->numeric()->required()->shared(),
        Gallery::make('gallery'),
    ];
}
```

A theme declares its settings in `theme.php` with the same classes, and `translatable()` keeps one value per content
language:

```php
'settings' => [
    TextInput::make('phone'),
    Textarea::make('footer_text')->translatable(),
    ColorPicker::make('accent'),
],
```

Not every field fits every place (a resource has no `Link`, a theme setting no `Repeater`); Hata refuses a wrong one
when the form is registered, with a message naming the field. The reference has the full table, every field's
methods and the [Filament fields that are not in Hata yet](/hata/reference/forms/#not-yet-in-hata).
