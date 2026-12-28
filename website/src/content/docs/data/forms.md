---
title: Forms and fields
description: Build a resource's form with fields, a section and validation, put a form on a Hata page, and see where else the same fields work.
---

Every form you write for Hata is a list of field objects from `Hata\Forms\Components`. The names are Filament's
(`TextInput`, `Select`, `Toggle`, `RichEditor`, `Repeater`, `Section`, …), so if you know Filament you already know
most of them. The same fields work in four places:

- a **resource's form** (your own Eloquent model in the admin);
- a **Hata page's form** (a settings-like screen of your own: a company profile, an integration's keys);
- a **content type's** or **block type's** `fields()` (extra values of a page, a post, a block);
- a **theme's settings** (the phone number in the footer, the accent colour).

This guide builds one resource form step by step, then a form on a Hata page. Every field and method is in the
[Forms and fields reference](/hata/reference/forms/).

## 1. The model and the resource

We continue the equipment catalogue from [Your own data](/hata/data/resources-and-pages/). The table has these
columns:

```php
Schema::create('equipment', function (Blueprint $table) {
    $table->id();
    $table->string('name');
    $table->string('sku')->unique();
    $table->foreignId('equipment_category_id')->nullable()->index()->constrained()->nullOnDelete();
    $table->string('condition')->nullable();
    $table->text('summary')->nullable();
    $table->unsignedBigInteger('photo_id')->nullable();
    $table->date('bought_on')->nullable();
    $table->boolean('featured')->default(false);
    $table->searchable();
    $table->timestamps();
});
```

The `->index()` on the foreign key is for PostgreSQL and SQLite, which, unlike MySQL, do not index one by themselves.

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

A long form reads better with some cards folded. As in Filament, `collapsible()` makes a section's heading fold it,
`collapsed()` starts it folded, and `persistCollapsed()` remembers each editor's choice in their browser. A folded card
that holds a validation error opens by itself:

```php
Section::make('hata_resources.equipment.sections.purchase')->collapsed()->persistCollapsed()->schema([...]),
```

The cards in the side column (Publication, Language and translations, Address) fold the same way out of the box, the
language card starting folded; a resource returns `false` from `collapsibleSideCards()` to keep them plain.

A card the editor rarely needs can leave the form altogether. `inModal()` puts a section behind a button in the page
header, before Save, labelled with its heading (and `icon()`); the button opens the card in a panel from the right.
It is still part of the form: Save saves it, "Done" only closes it, and a save that fails on one of its fields opens it
again. `inMenu()` offers it in the header's "⋮" menu instead of as a button:

```php
Section::make('hata_resources.equipment.sections.purchase')->icon('banknotes')->inModal()->schema([...]),
Section::make('hata_resources.equipment.sections.internal')->inMenu()->schema([...]),
```

The built-in side cards do the same from the resource, each on its own: `publicationPlacement()` and
`languagePlacement()` return `'aside'` (the default), `'modal'` (a header button showing the state or the language) or
`'menu'` (an item of "⋮"); `addressPlacement()` also takes `'modal'` and `'menu'`. With nothing left in the side
column the form takes the narrow width:

```php
public function languagePlacement(): string
{
    return 'modal';
}
```

`inModal()` and `inMenu()` work on a Hata page's form as well. A section inside a tab, in a theme's settings or in an
action's form refuses them.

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
- `helperText()` draws a short hint below the input.

When a rule fails, Save keeps the form as it is and shows the message under the field, named by its label. The server
checks everything again on save, so a forged request is just another field error.

## 6. A note among the fields

`Placeholder` shows information without an input: a notice, or figures the record already holds.

```php
Placeholder::make('stock_note')->content('hata_resources.equipment.hints.stock'),
```

It holds no value: it is never validated or saved.

## 7. Defaults, placeholders, disabled fields and long selects

Three more methods, with Filament's names:

```php
Select::make('condition')->options([
    'new' => 'hata_resources.equipment.conditions.new',
    'used' => 'hata_resources.equipment.conditions.used',
])->default('new'),
TextInput::make('serial')->placeholder('hata_resources.equipment.placeholders.serial'),
TextInput::make('sku')->disabled(fn (?Model $record) => $record !== null),   // Illuminate\Database\Eloquent\Model
```

- `default()` is the value a new record starts with, in its stored shape (`'new'`, `true`, `'2026-01-02'`), or a
  closure that gives it.
- `placeholder()` is the grey text inside an empty `TextInput` or `Textarea`; on a `Select` it renames the empty
  choice ("None").
- `disabled()` draws the field greyed out and never takes its value from the request, so a forged value is ignored and
  the record keeps what it holds. With a closure it decides per form: above, the SKU is typed on the create page only.

A `Select` with more than seven options gets a search field in its dropdown on its own: type "ukr" and only the
matching options stay. It runs in the browser, with no request. `searchable()` turns it on for a shorter select,
`searchable(false)` keeps a long one plain. To let the list's search find a record by a select's value, use
`searchableInList()` (on a `Select`, `searchable()` is the dropdown's search).

## 8. Reacting to a field

Filament's state hooks work in a resource's form and a Hata page's form. A closure gets what it asks for by the names
of its parameters (`$state`, `$old`, `$record`, `$operation`), and `Get`/`Set` by their type:

```php
use Hata\Forms\Set;

TextInput::make('sku')
    ->live(onBlur: true)
    ->afterStateUpdated(fn (?string $state, Set $set) => $set('sku', mb_strtoupper(trim($state ?? '')))),
TextInput::make('price')
    ->beforeStateDehydrated(fn (Set $set, $state) => $set('price', round((float) $state, 2))),
```

- `live()` sends a change to the server at once (150 ms after the last keystroke; `onBlur: true` when the focus
  leaves the field, `debounce: 500` for a longer pause). Each change is one request, so use it only where the server
  has to react while the editor types.
- `afterStateUpdated()` runs on the server when the field's value changes, with the new `$state` and the `$old` one.
  Without `live()` it runs with the next request that carries the value (the save, at the latest).
- `afterStateHydrated()` runs once the form is filled; `beforeStateDehydrated()` runs after validation, before the
  values are stored. `$set('path', $value)` writes another field's value, `$get('path')` reads it.

A content type's own fields, a theme's settings and a repeater's rows refuse these hooks. Every rule is in the
[reference](/hata/reference/forms/).

### A button on a field

`suffixAction()` puts an action inside a text input, at its end, and `hintAction()` beside any field's label, as in
Filament. The action's closure gets `$get` and `$set` over the form's values, the field's `$state` and the `$record`
the form edits; it runs in the one request of its click and changes the form only (Save stores it):

```php
use Hata\Actions\Action;
use Hata\Forms\Get;
use Hata\Forms\Set;

TextInput::make('slug')
    ->suffixAction(Action::make('generate')->icon('sparkles')
        ->action(fn (Get $get, Set $set) => $set('slug', Str::slug($get('title'))))),
```

Give it `requiresConfirmation()` or a `schema()` and it opens its own modal first, as any action. A theme's settings,
a dashboard's filters and a repeater's rows take no field actions.

## Lists in an action's dialog

An action's `schema()` takes a `Repeater`, so a dialog can edit several rows and save them at once:

```php
use Hata\Actions\Action;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\TextInput;

Action::make('phones')
    ->schema([
        Repeater::make('phones')->schema([TextInput::make('number')->required()])->minItems(1),
    ])
    ->fillForm(fn (Client $record): array => ['phones' => $record->phones ?? []])
    ->action(fn (Client $record, array $data) => $record->update(['phones' => $data['phones']]));
```

A relationship `Repeater` and a `Builder` are not accepted in a dialog; edit those on the record's own form.

## A form on a Hata page

Not every screen is a model's list and form. A company profile is one row of settings: a Hata page with a form fits it
better than a resource. Start with `php artisan hata:page CompanyProfile` and give the page a `form()`, a `mount()`
that fills it and a `save()` that stores it:

```php
namespace App\Hata\Pages;

use App\Models\CompanyProfile;
use Hata\Forms\Components\{DatePicker, MediaFile, RichEditor, Section, Select, TextInput, Toggle};
use Hata\Notifications\Notification;
use Hata\Pages\Page;

class CompanyProfilePage extends Page
{
    public function navigationIcon(): string
    {
        return 'building-office';
    }

    public function form(): array
    {
        return [
            Section::make('hata_pages.company-profile.sections.company')->schema([
                TextInput::make('name')->required()->placeholder('hata_pages.company-profile.placeholders.name'),
                Select::make('legal_form')->options([
                    'llc' => 'hata_pages.company-profile.legal_forms.llc',
                    'sole' => 'hata_pages.company-profile.legal_forms.sole',
                    'jsc' => 'hata_pages.company-profile.legal_forms.jsc',
                ])->required(),
                Select::make('country')->options(CompanyProfile::COUNTRIES)->default('ua'),
                TextInput::make('vat')->disabled()->helperText('hata_pages.company-profile.hints.vat'),
                DatePicker::make('founded_on'),
            ]),
            Section::make('hata_pages.company-profile.sections.contacts')->schema([
                TextInput::make('email')->email()->required(),
                TextInput::make('phone')->placeholder('hata_pages.company-profile.placeholders.phone'),
            ]),
            RichEditor::make('about')->toolbarButtons(['bold', 'italic', 'link', 'bulletList', 'h3', 'attachFiles']),
            Section::make('hata_pages.company-profile.sections.brand')->schema([
                MediaFile::make('logo_id')->accept('image'),
                Toggle::make('show_in_footer')->default(true),
            ])->aside(),
        ];
    }

    public function mount(): void
    {
        $this->form->fill(CompanyProfile::current());
    }

    public function save(): void
    {
        $profile = CompanyProfile::current();
        $state = $this->form->getState();

        $profile->forceFill($state)->save();
        $this->form->recordMediaUsages($profile, $state);

        Notification::make()->title(__('hata::forms.saved'))->success()->send();
    }
}
```

- `$this->form->fill()` takes a model (each field reads its attribute) or an array. Before the first save,
  `current()` returns a new, unsaved model, so every field starts with its `default()` (`ua`, the footer switch on);
  a saved profile shows what it holds. Without a `mount()`, the form starts with the defaults.
- `$this->form->getState()` validates the form, shows the errors under the fields when something is wrong, and
  otherwise returns `name => value` ready to store: rich text cleaned, empty values as null. The disabled `vat` is left
  out, so the page never overwrites it.
- Where the values go is up to the page: a model, a settings row, an API. `recordMediaUsages()` tells the media
  library that the logo is used here (optional).
- The page draws the form for you, with Save in the header and at the bottom, Ctrl/Cmd+S, the unsaved mark and the
  "Leave without saving?" dialog, as a resource's form.

The labels come from `lang/<locale>/hata_pages.php`:

```php
return [
    'company-profile' => [
        'label' => 'Company profile',
        'sections' => ['company' => 'Company', 'contacts' => 'Contacts', 'brand' => 'Brand'],
        'fields' => ['name' => 'Company name', 'legal_form' => 'Legal form', 'vat' => 'VAT number', /* … */],
        'placeholders' => ['name' => 'Example Ltd', 'phone' => '+380 44 000 00 00'],
        'hints' => ['vat' => 'Set from the tax register; ask support to change it.'],
    ],
];
```

A page form takes the fields a resource's does, and refuses, when the page's form is built:

- the relationship fields (`Select::relationship()`, `Repeater::relationship()`) and `unique()`, which need a
  resource's model;
- the link fields `Link` and `MenuItems` (and a `Repeater` whose rows hold one), which only a content type supports;
- `shared()` (a content type's) and `translatable()` (a theme setting's);
- the search index (`searchable()`, `Select::searchableInList()`): a page has no list to search.

Each refusal names the field and ends with the fix. The full rules are in the
[Hata pages reference](/hata/reference/hata-pages/#a-page-with-a-form).

## A page made of blocks

When the editor should assemble a page from parts in an order of their choosing (a landing: a hero, a text, cards, a
FAQ, a gallery, a call to action), add a `Builder` field. It is Filament's `Builder`: you declare the kinds of block
in code, each with its own fields, and the editor adds, fills, moves, duplicates and removes blocks in the form.

```php
use Hata\Forms\Components\Builder;
use Hata\Forms\Components\Builder\Block;

Builder::make('content')->blocks([
    Block::make('hero')->icon('photo')->maxItems(1)->schema([
        MediaFile::make('image')->accept('image'),
        TextInput::make('title')->required(),
        Textarea::make('text'),
        Link::make('button'),
    ]),
    Block::make('text')->icon('document-text')->schema([
        RichEditor::make('text'),
    ]),
    Block::make('faq')->icon('question-mark-circle')->schema([
        TextInput::make('heading'),
        Repeater::make('items')->schema([
            TextInput::make('question')->required(),
            RichEditor::make('answer'),
        ])->maxItems(20),
    ]),
])->maxItems(30)->collapsed()->cloneable()->searchable();
```

- **Where**: a content type's `fields()` (pages, your own types, a block type, the home if you want it there), a
  resource's form (a JSON column with an `array` cast) and a Hata page's form. Not a theme's settings. A `Link` inside a
  block works in a content type only.
- **What a block holds**: the fields a `Repeater`'s row holds, rich text included, and plain `Repeater`s for lists
  inside a block (cards, questions). Nothing nests deeper: no builder in a builder, no list in a row of a block's list.
- **Stored** as one JSON list of `{type, data}` where the field's value lives: no table and no migration. Blocks belong
  to each translation; a new translation starts from a copy.
- **Folding** is on: a folded block draws no inputs, so a long page stays light. `collapsed()` opens the form with
  every block folded; the rows of a list inside a block always start folded.
- **`searchable()`** puts the blocks' text into the record's search index, so the admin's search finds a page by a
  word of its hero or of a FAQ answer. A plain `Repeater` takes `searchable()` too.
- **Renaming a kind in code** loses nothing: a stored block whose kind is no longer declared stays in the record, shows
  in the form as "Unknown block" (it can be moved or removed) and is not drawn on the site until its kind is back.
- **Labels** of the kinds and their fields are lines of the site's translation file, next to the field's own label;
  the [forms reference](/hata/reference/forms/#builder) has the keys.

A plain `Repeater` gained the same row tools: `collapsible()`, `collapsed()`, `cloneable()`, `itemLabel()`, and a
`RichEditor` among its row fields.

Rows and blocks are reordered by dragging their handle (or with up and down, for the keyboard), in every list: a
`Repeater`, a `Builder` and the lists inside its blocks, and a relationship `Repeater`. It is on by default;
`->reorderable(false)` (Filament's name) keeps a list in the order it was written. The drag is the menu editor's,
shared, and its script loads only on a page that has such a list.

Each row button is an action you can change, with Filament's names: `addAction()`, `deleteAction()`,
`cloneAction()`, `reorderAction()` and `collapseAction()` take a closure given the action.

```php
Repeater::make('slides')
    ->schema([TextInput::make('title')])
    ->addAction(fn (Action $action) => $action->label('Add a slide'))
    ->deleteAction(fn (Action $action) => $action->requiresConfirmation());
```

### A value nobody sees

`Hidden::make('code')` holds a value in a form or in a repeater's row without drawing it. It still comes from the
browser, so give it `rules()` as any field.

### From the fields to the page

Nothing ties a block to its look except two names: the block's name is its view's file name, and a field's name is a
variable in that view. `Block::make('hero')` is drawn by the theme's `builder/hero.blade.php`, and
`TextInput::make('title')` arrives there as `$title`. The record stores only data (`{"type": "hero", "data":
{"image": 12, "title": "Welcome"}}`); when the page is drawn Hata turns each value into something printable by the
kind of its field (a file number into the file with its address, a link into a `url` and a `label`, rich text into
cleaned HTML) and the view decides where the image, the title and the button go. Adding a kind is therefore three
small steps: the `Block` in the type's code, a view of the same name in the theme, and its labels in the site's
translation file. No migration: the blocks are one JSON value of the record.

The theme draws the blocks with one line, `@hataBuilder($entry, 'content')`, and one view per kind. The walk-through,
with a block followed from the code to the page, is in
[the theme guide](/hata/themes/guide/#how-a-blocks-fields-reach-its-view).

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

A content type lays its fields out as a resource does: `fields()` may hold `Section`s and `Tabs`, and its fields take
`aside()`, `columnSpan()`, `visibleJs()` and the state hooks. `$get('price')` reads the type's own field by the name
it declares, wherever Hata stores it. A type with no section or `aside()` keeps Hata's "Fields" card.

```php
public function fields(): array
{
    return [
        Section::make('Hero')->columns(2)->schema([
            TextInput::make('hero_title')->required()->columnSpan(2),
            MediaFile::make('hero_image')->accept('image'),
            TextInput::make('hero_button'),
        ]),
        Section::make('Contacts')->schema([
            TextInput::make('phone')->shared(),
        ])->aside(),
    ];
}
```

### The home page

The home page is its own content type, `Hata\Content\Types\HomeType`: one record per content language, opened from
"Home page" in the admin menu, drawn at `/` by the theme's `home.blade.php`. To give it fields of its own, run
`php artisan hata:home`: it writes `app/Hata/HomeType.php` and points `hata.content.home` at it. The class takes
`fields()` as above, `publicViewData()` for the queries its view needs, `publicMeta()` for the head and
`template($record)` for a template chosen in code (by language, say). `'home' => null` in `config/hata.php` switches
the home page type off.

Its templates are files of the theme's `home/` folder: `home/promo.blade.php` is the template `promo`, offered in the
home form's Template select without any manifest entry, and `template($record)` returns such a key. A language whose
home is not published yet (a draft, or no record in that language) draws `home/unpublished/default.blade.php`, or the
one `unpublishedTemplate($locale)` names in `home/unpublished/`; without either, `home.blade.php` with `$record` null.

```php
public function template(Model $record): ?string
{
    return $record->locale === 'uk' ? 'promo' : null;                 // home/promo.blade.php
}

public function unpublishedTemplate(string $locale): ?string
{
    return $locale === 'en' ? 'coming-soon' : null;                    // home/unpublished/coming-soon.blade.php, else default
}
```

```php
class HomeType extends \Hata\Content\Types\HomeType
{
    public function fields(): array
    {
        return [
            Section::make('Hero')->schema([TextInput::make('hero_title')]),
        ];
    }

    public function publicViewData(Model $record): array
    {
        return ['featured' => Product::query()->where('featured', true)->limit(4)->get()];
    }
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

Not every field or method fits every place (a resource has no `Link`, a theme setting no `Repeater`, `shared()` means
nothing on a resource); Hata refuses a wrong one when the form is registered or built, with a message naming the field
and the fix (`… uses shared(): only a content type's field may (one value for every language). Remove shared().`). The reference has the full table, every field's
methods and the [Filament fields that are not in Hata yet](/hata/reference/forms/#not-yet-in-hata).
