# Forms and fields

A form in Hata is a list of field objects from `Hata\Forms\Components`. A field knows its name, its label, its rules,
how its value is stored and which Blade view draws its input. The page that holds the form (a resource's, a content
type's, a theme's settings or a Hata page) fills it, validates it and saves it; the field only describes. The class names and most
method names are Filament's (decision 94), so a form written for Filament reads almost the same here. Hata's fields
are its own code, with no Filament dependency.

This page is the reference for the fields. Where a form lives has its own spec: [resources](resources.md) (a model's
form, relationship fields), [content](content.md) (content types, the body editor, the trash),
[blocks](blocks.md) (block types are content types), [themes](themes.md) (theme settings), [hata-pages](hata-pages.md)
(a Hata page's own form). The step-by-step
introduction is the guide page "Forms and fields" on the documentation site.

## Where forms are used

| Place | Declared in | Accepts | Stored in |
|---|---|---|---|
| A resource's form | `Resource::form()`: fields, `Section`s and `Tabs` | every field but `Link`, `MenuItems`, a `Repeater` with a `Link` in its rows and a `Builder` with a `Link` in a block (or its rows); plus `Select::relationship()`, `Repeater::relationship()` and `CheckboxList::relationship()`, which only a resource accepts | the model's own attributes: the field's name is the attribute (written with `forceFill` by `SaveRecord`); a relationship `Repeater`'s rows are rows of the related table; a relationship `CheckboxList`'s keys are rows of the pivot table; a `shared()` field (on a `Translatable` model) is a column of every row of the record's group |
| A content type's form (and a block type's) | `ContentType::fields()`: fields, `Section`s and `Tabs` (the type's whole form is `ContentType::form()`, a resource form; with any container or `aside()` field the type places its own part, [content](content.md), "Layout of a type's fields") | every field but the relationship ones; no `translatable()` field | the record's JSON column `entries.fields` (the field named `fields.<name>` in the form), or `entries.shared` (`shared.<name>`, the same on every record of the group) for a `shared()` field; no migration needed |
| A theme's settings | the manifest's `settings` (a list, or tabs of lists) | `TextInput`, `Textarea`, `RichEditor`, `DatePicker`, `Toggle`, `Select`, `Radio`, `Slider`, `Hidden`, `MediaFile`, `Gallery`, `ColorPicker` and a site's own field kind; not `Repeater`, `Builder`, `MenuItems`, `Link`, `Placeholder` or a relationship field | one row of the `settings` table per theme (`theme.<key>`), a JSON object of the fields' stored values; a `translatable()` field holds `locale => value` |
| A Hata page's form | `Page::form()`: fields, `Section`s and `Tabs` | the fields a resource accepts, without the relationship ones, `unique()` and `searchable()` (refused, see "Where each method applies"); plus `translatable()` | wherever the page's `save()` puts the values `$this->form->getState()` returns (a model with `forceFill`, a settings row, …); a `translatable()` field's value is the map `locale => value` |
| A relation manager's dialog (v0.28.0) | `RelationManager::form()` ([resources](resources.md), "Relation managers", "Modes"): the dialog's own form (`FormPlace::RelationManager`, `Field::problemInRelationManager()`), and `pivotForm()`, a second form with state path `pivot` beside it; without `form()` the dialog draws the related resource's form (the resource's place) | the fields a Hata page's form accepts but a relationship `Repeater` (saved by a resource's form page), `MenuItems`, `Link` and `aside()` (the dialog has no side column) | the related record's attributes (written with `forceFill` through the relation, with the tie to the parent); the pivot's fields are the pivot row's columns |
| A relation manager's pivot form (v0.28.0) | `RelationManager::pivotForm()` ([resources](resources.md), "Relation managers"): state path `pivot`, beside the dialog's form, checked on the manager's first request | the fields of the dialog's own form but rows (`Repeater`, `Builder`), media, `translatable()`, state hooks and `Select::getSearchResultsUsing()` (it runs no field code), and a field whose column the relationship's `withPivot()` does not read (`FormPlace::RelationPivot`, `Field::problemInPivot()`) | the pivot row's columns |
| A dashboard's filters (v0.27.0) | `Dashboard::filtersForm()` ([widgets](widgets.md), "Filters"): a second form of the page, state path `filters` (`Form::statePath()`, `getStatePath()`; `data` for every other form), every field made `live()` | the fields a Hata page's form accepts but media (`MediaFile`, `Gallery`), rows (`Repeater`, `Builder`, `MenuItems`), `Link`, rich text, `translatable()`, `aside()`, `visibleJs()`/`hiddenJs()`, `afterStateUpdatedJs()` and state hooks other than `live()` (`FormPlace::DashboardFilters`, `Field::problemInFilters()`) | nowhere: the page's `$filters`, kept in the session per panel and dashboard; each widget reads `$pageFilters` |
| An action's form (v0.30.0) | `Action::schema([...])` or `steps([Step::make('…')->schema([...]), …])` ([admin-extensions](admin-extensions.md), "Actions"): a second form of the component, state path `mountedActionsData.<n>` (`Form::statePath()`; `StatePath::jsGet()` and friends, `Get`/`Set`, `afterStateUpdated` and the validation keys follow it), validated on its own, one step at a time with steps (Next validates the current step only); `fillForm()` fills it, the lifecycle hooks run around it | the fields a Hata page's form accepts, a `Repeater` included (v0.46.0, below), but a relationship `Repeater`, a `Builder`, links to content records (`Link`, `MenuItems`), `aside()` (`FormPlace::Action`, `Field::problemInAction()`) and `disableOptionWhen()` (a disabled option keeps its value by the page form's kept values); a `Select`'s server search (`getSearchResultsUsing()`) and a `CheckboxList`'s `bulkToggleable()` work there, on any component with actions (a list, a table widget too): the dropdown and the buttons send the form's state root (`mountedActionsData.<n>`), and the runner finds the field in that action's form (`InteractsWithActions::searchFormSelect()`, `toggleCheckboxListOptions()`; a root that is no mounted action's, or a hidden field, is a 404) | nowhere: the action's closure gets the validated `$data`. A field's label: its `label()`, else the owner's line beside the action's (`hata_resources.<key>.fields.<name>` for an action of that resource, `hata_pages.<key>.fields.<name>` on a page), else the content lines (`hata_content.fields.<name>`, Hata's `content.fields.<name>`), else the headline of its name, never a raw key |

A wrong field is refused where it is declared, never on a later request. Which methods apply in which place is one
rule, `Field::problemIn(FormPlace $place)` (the table "Where each method applies" below; decision 97): it gives the end
of a one-line sentence naming the method and the fix, and each place refuses on it.

- **A content type** with a field `problemIn()` refuses (a relationship field, `translatable()`, `aside()`,
  `unique()`, `disabled()`, `disableOptionWhen()`, `getSearchResultsUsing()`, `columnSpan()`, `hidden()`/`visible()`, `password()`, `confirmed()`, a `required()` closure, `dehydrated()`/`dehydrateStateUsing()`, `formatStateUsing()`), a `shared()` field whose values belong to each translation (`Repeater`, `Builder`, `MenuItems`), or a
  `Placeholder` that shows nothing: `ContentTypes::register()` throws an `InvalidArgumentException`:
  `The field [code] of the content type [notes] uses unique(): only a resource's field may (it checks the resource's table). Remove unique().`
  A type whose own `form()` puts fields in the JSON columns is checked like a resource's form when that form is first
  built (`Resources::checkForm()`, from `ResourceForm::for()`, once per process; registering builds no form and costs no
  query): a JSON column mixing local and shared fields (`shared.x` not `shared()`, `fields.x` `shared()`), a field a
  content type's place refuses (`problemIn(FormPlace::ContentType)` for the `fields.`/`shared.` fields, the resource
  place for the others) or an empty `Placeholder` throws a `ResourceRegistrationException`.
- **A resource** with a field `problemIn()` refuses (`Link`, `MenuItems`, a `Repeater` with a `Link` sub-field, a
  `Builder` with a `Link` in a block or a block's rows, naming the block, `translatable()`), a `shared()` field on a model without the `Translatable` trait, holding rows (a `Repeater`) or
  choosing a `Translatable` record (a relationship `Select`), a `searchable()` field on a model without the
  `Searchable` trait, a relationship
  `Repeater` with a row field it cannot hold, or an empty `Placeholder`: `Resources` throws a
  `ResourceRegistrationException` when the resource registers
  (`ResourceRegistrationException::methodNotApplicable()`:
  `The field [code] of the resource [machines] uses translatable(): only a theme setting or a page form may (a value per content language). Remove translatable().`;
  `ResourceRegistrationException::sharedWithoutTranslations()`: `The field [code] of the resource [machines] is shared(), but its model [App\Models\Machine] has no translations: add the Translatable trait and $table->translatable(), or remove shared().`).
  A relationship `Select` named otherwise than its relation's foreign key throws the first time the form is drawn or
  saved, naming the right name.
- **A theme** with a field `problemIn()` refuses (a relationship field, `shared()`, `aside()`, `unique()`,
  `searchable()`, `disabled()`, `disableOptionWhen()`, `getSearchResultsUsing()`, `columnSpan()`, `hidden()`/`visible()`, `password()`, `confirmed()`, a `required()` closure, `dehydrated()`/`dehydrateStateUsing()`, `formatStateUsing()`) or a field the settings page cannot edit: the manifest is marked broken with a one-line
  reason (`settings: the field "phone" uses aside(): only a resource's or a page's form has a side column. Remove aside().`);
  nothing is thrown, a public page never fails on it ([themes](themes.md), "Broken themes").
- **A Hata page** with a field `problemIn()` refuses (a relationship field, `Link`, `MenuItems`, a `Repeater` with a
  `Link`, a `Builder` with a `Link` in a block (`The field [content] of the page [company] links to content records
  (Link, MenuItems) in its block [hero], which only a content type's form supports. Remove the link from the block.`),
  `shared()`, `unique()`, `searchable()`), a `Placeholder` that shows nothing, or a form with
  a field and no public `save()`: refused when the page's form is built (`Form::make()`), on the page's own requests
  (`InvalidArgumentException`, `LogicException`), naming the page
  (`The field [name] of the page [company] uses unique(): …`); a page's `form()` is never read when the page registers
  ([hata-pages](hata-pages.md), "A page with a form").
- **A repeater's sub-field** (a `Repeater`'s or a relationship `Repeater`'s) that cannot sit there
  (`Field::canSitIn()`: `The sub-field [inner] of the repeater [slides] cannot be in a row.`), or with `aside()`, `disabled()`, `unique()`,
  `password()`, `confirmed()`, a `required()` closure, `dehydrated()`/`dehydrateStateUsing()`, `formatStateUsing()`, `hidden()`/`visible()` or the search index
  (`searchable()`, a `Select`'s `searchableInList()`), or a relationship field (`CheckboxList::relationship()`):
  `schema()` throws at once (`The sub-field [title] of the repeater [slides] uses aside() (a row has no side column). Remove aside().`),
  a relationship `Repeater` when its resource registers.
- **A block's field** (`Block::schema()`) on the same rules at `RowPlace::Block` (a plain `Repeater` may sit there;
  never a `Builder`, `MenuItems`, `Placeholder` or a relationship field), and a block's `Repeater`'s own sub-fields
  checked again at `RowPlace::BlockRow`: `schema()` throws (`The field [inner] of the block [hero] cannot be in a
  block.`). A block's name must be a view file's (`[a-z0-9][a-z0-9_-]*`), and a builder's block names are unique
  (`Builder::blocks()` throws).

### Where each method applies

| Method | Resource | Content type | Theme setting | Page form |
|---|---|---|---|---|
| `default()`, `placeholder()`, `helperText()`, `required()`, `rules()`, `label()` | yes | yes | yes | yes |
| `shared()` | yes, on a `Translatable` model (not on rows, blocks or a relationship `Select` to a `Translatable` model) | yes (not on a `Repeater` or `Builder`) | refused | refused |
| `translatable()` | refused (translations are rows, decision 99) | refused (a record is one per language) | yes | yes |
| `aside()` | yes | yes | refused | yes |
| `unique()` | yes | refused | refused | refused |
| `searchable()` (the index; on a `Select`: `searchableInList()`) | yes (the model needs `Searchable`) | yes | refused | refused |
| `Select::searchable()` (the dropdown's search) | yes | yes | yes | yes |
| `disabled()` | yes | refused | refused | yes |
| `hidden()`, `visible()` | yes | yes | refused | yes |
| `visibleJs()`, `hiddenJs()` (a field's and a `Section`'s) | yes | yes (`$get('phone')` reads the type's own field) | refused | yes |
| `afterStateUpdatedJs()` (a field's) | yes | yes | refused | yes |
| `CheckboxList::disableOptionWhen()`, `Select::disableOptionWhen()` | yes | refused | refused | yes (a `Select`'s not with `translatable()`) |
| `Select::getSearchResultsUsing()`, `getOptionLabelUsing()` | yes (not on a relationship `Select`) | refused | refused | yes (not with `translatable()`) |
| `columnSpan()` (and `Section::columns()`) | yes | yes | refused | yes |
| `required(Closure)` (per operation) | yes | refused | refused | yes (always `'edit'`) |
| `dehydrated()`, `dehydrateStateUsing()` | yes | yes | refused | yes |
| `formatStateUsing()`, `afterStateHydrated()`, `beforeStateDehydrated()`, `live()`, `afterStateUpdated()` | yes | yes (through `SaveRecord`, as a resource's) | refused | yes |
| `Section`, `Tabs` (any container) | yes | yes (`ContentType::fields()`; the type then places its own part) | the settings' own tabs only (`Section::visibleJs()`/`columns()` refused) | yes |
| `TextInput::password()`, `confirmed()` | yes | refused | refused | yes (`confirmed()` not with `translatable()`; an action's form takes `password()` alone) |
| relationship `Select`/`Repeater`/`CheckboxList` | yes (a `CheckboxList` neither `shared()` nor `searchable()`) | refused | refused | refused |
| `Link`, `MenuItems`, a `Repeater` with a `Link`, a `Builder` with a `Link` in a block | refused | yes | refused (the settings page cannot edit them) | refused |
| `Builder` | yes (a JSON column, `array` cast) | yes (also a block type's) | refused | yes |
| `suffixAction()`, `hintAction()` (field actions) | yes | yes | refused | yes (and an action's form, a relation manager's form; refused in a dashboard's filters, a pivot form and a row) |

`disabled()` is refused in content types and theme settings for now: a content record's fields are copied between
translations and a theme setting has no record, so each needs its own rule for keeping a disabled field's stored
value.

### Reading the values

- **Resource**: the model's attributes, as any Eloquent code reads them. Cast a `Gallery` or a plain `Repeater` column
  as `array`.
- **Content type**: `$entry->fieldValue('name')` (the raw stored value, a shared field read from the group), or
  `$entry->displayFields()` (every field as rows ready to print). A block's view gets its values ready through
  `BlockFields` ([blocks](blocks.md), "The variables contract").
- **A `Builder` on the public side**: `@hataBuilder($record, 'content')` in a theme view (`Hata::builder($record,
  'content')` in code, an `HtmlString`) draws the field's blocks through the theme's `builder/` views, each with its
  fields ready to print ([themes](themes.md), "Builder blocks in a theme"). The values of a block type's fields and
  of a builder's blocks are resolved by one class, `Hata\Support\Content\FieldValues` (a `MediaFile` its `Media`, a
  `Link` `{url, label, current}`, a `RichEditor` an `HtmlString`, a `Repeater` its rows, a `Builder` the list of its
  blocks `{type, data}` of a declared kind).
- **Theme**: `theme('name')` or `$theme->setting('name')`; a `RichEditor` setting comes back as an `HtmlString`
  rendered by `BodyRenderer` ([themes](themes.md), "Theme settings").
- **Page: what `getState()` returns**: `name => stored value` for every field of the page's form that holds a value,
  validated and through each field's `toStorage()` (the same stored values a resource writes into its model: rich
  text cleaned for the field's toolbar, numbers cast, empty → null, a `Gallery` a list of ids, a `Repeater` a list of
  rows with their declared sub-fields); a `Placeholder` and any key the form does not declare are left out. The page
  stores them where it likes; `$this->form->fill($thatArray)` or `fill($model)` reads them back. Each `getState()` first clears the
  component's errors, so it reports what is wrong now (an error the page's `save()` added before calling it goes too).

## A first example

```php
use Hata\Forms\Components\{MediaFile, Section, Select, TextInput, Textarea, Toggle};

public function form(): array
{
    return [
        TextInput::make('name')->required()->searchable(),
        TextInput::make('sku')->unique()->rules(['alpha_dash', 'max:32']),
        Select::make('size')->options(['s' => 'Small', 'm' => 'Medium', 'l' => 'Large']),
        Textarea::make('summary')->helperText('hata_resources.equipment.hints.summary'),
        Section::make('hata_resources.equipment.sections.publishing')->schema([
            Toggle::make('featured'),
            MediaFile::make('photo_id')->accept('image'),
        ])->aside(),
    ];
}
```

The same fields on a Hata page, whose own `save()` stores the values (the page's `mount()` fills the form, the
default view draws it; [hata-pages](hata-pages.md), "A page with a form"):

```php
use Hata\Forms\Components\{Section, Select, TextInput, Toggle};
use Hata\Notifications\Notification;

public function form(): array
{
    return [
        Section::make('hata_pages.company-profile.sections.company')->schema([
            TextInput::make('name')->required()->placeholder('hata_pages.company-profile.placeholders.name'),
            Select::make('country')->options(CompanyProfile::COUNTRIES)->default('ua'),
            TextInput::make('vat')->disabled()->helperText('hata_pages.company-profile.hints.vat'),
        ]),
        Toggle::make('show_in_footer')->default(true)->aside(),
    ];
}

public function mount(): void
{
    $this->form->fill(CompanyProfile::current());
}

public function save(): void
{
    CompanyProfile::current()->forceFill($this->form->getState())->save();

    Notification::make()->title(__('hata::forms.saved'))->success()->send();
}
```

## The common field API

Every field extends `Hata\Forms\Components\Field`. These methods return the field, so they chain.

| Method | Meaning | Places |
|---|---|---|
| `make(string $name): static` | a new field; `$name` is the attribute (resource), the key in `fields` (content type), the setting's name (theme) or the key of `getState()` (page) | all |
| `label(string $key): static` | a translation key (or a plain string) for the label, instead of the place's own convention (below) | all |
| `helperText(string $key): static` | a translation key for a short hint, drawn below the input (Filament's place; under a `Toggle`'s label beside the switch) | all, every kind |
| `default(mixed $state): static` | the value the field starts with where nothing is stored, in its stored shape (`'ua'`, `true`, `'2026-01-02'`), or a `Closure` giving it, called when the form fills | all: a resource's create page; a content type's new record (not a new translation, which copies its source); a repeater's new row (a relationship `Repeater`'s too); a page form's `fill()` without the field's key (a key given as null stays empty); a theme setting while nothing is stored, in the settings form and on the public side (`theme('x')`: the stored value, else the default, else the call's own fallback) |
| `placeholder(string $key): static` | a translation key or plain text shown inside the empty input; on a `Select` the label of the empty choice instead of "None" | `TextInput` (text and number), `Textarea`, `Select` (a relationship one too) only: on another kind the method does not exist; all places |
| `disabled(bool\|Closure $condition = true): static` | the field is drawn disabled (a muted background, flat border and muted text in both modes; a media field as its read-only list), is never validated and never takes its value from the request: a page form's `getState()` leaves it out, a resource keeps the record's stored value (a new record gets the field's `default()`, else nothing). A `Closure(?Model $record, ?FormContext $context): bool` decides per form: `->disabled(fn (?Model $record) => $record !== null)` is editable on create only (`$context->creating` says the same) | resource, page form; refused elsewhere |
| `hidden(bool\|Closure $condition = true): static`, `visible(bool\|Closure $condition = true): static` | Filament's names: the field is left out of the form, neither drawn, validated nor written (a resource keeps the record's value, a page form's `getState()` leaves the key out), and its stored value is not filled into the page's state (`Form::stateFor()` gives it no key), so it never reaches the browser; a card left with no field is not drawn. A `Closure` is given by name `$record` (null on create and on a page form), `$operation` and `$context`: `->hidden(fn (?Model $record) => $record?->is_system)`, `->visible(fn (string $operation) => $operation === 'create')`. With both, the field shows when it is visible and not hidden. Works on a `Placeholder` too | resource, content type, page form; refused in a theme's settings and a row |
| `required(bool\|Closure $condition = true): static` | the value may not be empty (Laravel's `required`; a `Toggle` ignores it, a `Repeater` then needs one row, a `Link` a kind, a `CheckboxList` one checked option). A `Closure` decides per form, given by name (below) `$operation` (`'create'` or `'edit'`; a page form is always `'edit'`), `$record` (null on create) and `$context`: `->required(fn (string $operation) => $operation === 'create')`, Filament's form; the views draw the field as the form resolves it (`Field::resolvedFor()`: a relationship `Select` required on create only has no empty choice there) | all; a closure in a resource and a page form only |
| `dehydrated(bool\|Closure $condition = true): static` | Filament's name: whether the value is written. `false` leaves it out of the stored values (a resource keeps the record's value, a page's `getState()` leaves the key out); a `Closure` decides per save, given by name `$state` (the form value), `$operation` and `$record`: `->dehydrated(fn (?string $state) => filled($state))` writes a password only when one was typed. The value is still validated | resource, content type, page form; refused in a theme's settings and a row |
| `formatStateUsing(?Closure $callback): static` | Filament's name: the form state the field starts with, given by name `$state` (the stored value: the record's attribute, the array's key; null where none), `$record` (the saved record; null on create and on a page form), `$operation` and `$context`, returning the stored-shape value (then through the kind's `toForm()`): `->formatStateUsing(fn (?Model $record) => $record?->permissions->pluck('name')->all() ?? [])` | resource, content type, page form; refused in a theme's settings and a row |
| `dehydrateStateUsing(?Closure $callback): static` | Filament's name: changes the value before it is written, given by name `$state` (the stored value, after the kind's own `toStorage()`: trimmed, empty → null), `$operation` and `$record`, returning the value to write: `->dehydrateStateUsing(fn (?string $state) => $state === null ? null : Str::lower($state))`. A `translatable()` field's is called per language | resource, content type, page form; refused in a theme's settings and a row |
| `rules(array\|Closure $rules): static` | Laravel rules checked after the field's own: `['max:5']`, `['alpha_dash']`, a rule object; may be called again to add more. A `Closure` returning the list is called when the form's rules are built (on each validation), told by name `$record` (null on create), `$operation` and `$context` (Filament's form): `->rules(fn (): array => [Password::default()])` reads the site's password policy at that moment | all |
| `searchable(): static` | the value is kept in the record's `search_index`, so the admin list's search finds the record by it. On every field but `Select`: a `Select`'s `searchable()` is its dropdown's search, and this meaning is `Select::searchableInList()` (decision 98) | resource (the model needs `Searchable`), content type; refused elsewhere and in a repeater's row |
| `shared(): static` | one value for every language of a record group: stored in `entries.shared` of every record of the group for a content type, in the column of every row of the group for a resource | content type; resource whose model is `Translatable` ([resources](resources.md), "Translations, publishing and trash"), never on a `Repeater` or a relationship `Select` to a `Translatable` model; refused elsewhere |
| `translatable(): static` | one value per content language (`locale => value`): one input per content language, `required()` in the default language only, the default language's value as the fallback | theme settings and page forms; refused in a resource and a content type, and on a field holding rows (`Repeater`, `MenuItems`: their row actions work on the one value at `data.<name>`) |
| `hintAction(Action $action): static`, `hintActions(array)` | Filament's name: an action (`Hata\Actions\Action`) drawn on the label's line, at its end (above the control when the label is hidden; before the language tabs of a `translatable()` field); a quiet link unless it chose its look ("Field actions") | resource, content type, page form, an action's form, a relation manager's form; refused in a theme's settings, a dashboard's filters, a pivot form and a row |
| `suffixAction(Action $action): static`, `suffixActions(array)` | Filament's name: an action drawn inside the input, at its end; an icon alone (`iconButton()`) when it has an icon and chose no look | `TextInput` only (text and number; another kind refuses it: use `hintAction()`); where `hintAction()` applies |
| `aside(): static` | the field goes to the side column of the form | resource, content type and page form; refused in a theme's settings and a repeater's row; inside a `Section` it is ignored (send the section aside) |

```php
TextInput::make('price')->numeric()->required()->shared()->label('hata_content.fields.price_eur');
Textarea::make('phones')->helperText('hata_content.hints.one_per_line');
TextInput::make('code')->rules(['alpha_dash'])->rules([new Uppercase]);   // both kept
Select::make('country')->options(Countries::all())->default('ua')->placeholder('hata_pages.company.choose_country');
DatePicker::make('starts_on')->default(fn () => today()->toDateString());
TextInput::make('vat')->disabled()->helperText('hata_pages.company.hints.vat');
TextInput::make('sku')->disabled(fn (?Model $record) => $record !== null);   // editable on create only
TextInput::make('email')->email()->dehydrateStateUsing(fn (?string $state) => $state === null ? null : Str::lower($state));
```

**Closures are called by their parameters' names**, as in Filament (`Field::evaluate()`): a closure of `required()`,
`dehydrated()`, `dehydrateStateUsing()`, `formatStateUsing()` and the `CheckboxList` methods asks for what it needs by name (`fn (string
$operation)`, `fn (?Model $record, array $state)`); a parameter of another name gets the value at its place in the
documented order (`fn ($value, $label)` for `disableOptionWhen()`), else its default. Each closure's parameters are
read once per request. `disabled()` and `default()` keep their positional form (`$record`, `$context`).

What Hata does **not** have (Filament's `prefix()` and the like) is listed under "Not yet in Hata";
`hidden()`/`visible()` are in Hata (a resource's, a content type's and a page's field), and so are `visibleJs()`/`hiddenJs()` (below).

**`visibleJs()` / `hiddenJs()`** (Filament 4's names; `Hata\Forms\Components\Concerns\HasJsVisibility`, on every field and
on `Section`): a JavaScript expression the browser evaluates, with `$get('name')` reading the form's current state
(`$wire.data`; a dotted path reads deeper, `$get('site_description.en')`). It is drawn as Alpine's `x-show` on the
field's wrapper (`data-test="field-<name>"`) or the section's card, so the field shows and hides as the user types,
with no request. The wrapper also carries `x-cloak`, so a component its condition hides never shows on the first paint
(one that shows appears when Alpine starts, as in Filament). A Livewire update keeps it right: Alpine removes
`x-cloak` from the new markup while it copies the old state onto it, before the morph compares them (checked in a
browser against Livewire 4's morph: a field shown by the user's choice stays shown after another field's update). On the server nothing changes: the field stays in the form, filled, validated and saved; a requirement
that depends on another field goes through the rules (`rules(['required_if:data.mail_mailer,smtp'])`), as in Filament.
Both on one component show it while `visibleJs` is true and `hiddenJs` false. The expression is the developer's code,
printed into the page as it is: never build it from what a user typed. A resource's, a content type's and a page's
form only (a theme setting and a repeater's row refuse it: `problemIn()`, `problemInRow()`); in a content type
`$get('phone')` reads the type's own field where the form keeps it (`data.fields.phone`, `StatePath`; [content](content.md),
"Layout of a type's fields"). Cost: none on the server; the
browser evaluates the expression when the state it reads changes.

```php
Select::make('mail_mailer')->options(['server' => '…', 'smtp' => '…']),
Section::make('SMTP')->visibleJs(<<<'JS'
    $get('mail_mailer') === 'smtp'
    JS)->schema([
    TextInput::make('mail_host')->rules(['required_if:data.mail_mailer,smtp']),
]),
```

**`afterStateUpdatedJs(?string $js)`** (Filament 5's name and semantics; `Hata\Forms\Components\Concerns\HasAfterStateUpdatedJs`,
on every field): JavaScript the browser runs each time the field's value changes, with no request to the server. It
gets `$state` (the new value), `$old` (the previous one), `$get('name')` (the form's state, a dotted path reads deeper)
and `$set('name', value)` (sets another field's value in the browser only, deferred: it goes to the server with the
next request, as a typed value does). It is drawn as an `x-init` on the field's wrapper that watches the field's state
path (`$wire.$watch('data.<name>', …)`); it runs inside the form's Alpine component (`adminForm`), so it may call that
component's methods. Not on the first fill, only on a change. Like `visibleJs()`, the code is the developer's, printed
into the page as it is (never built from what a user typed), and only a resource's, a content type's and a page's form
take it (a theme setting and a repeater's row refuse it: `problemIn()`, `problemInRow()`; a content type's `$get` and
`$set` read its own fields by their declared names); `null` or blank
removes it. For a server-side reaction use `live()` and `afterStateUpdated()` (below). Cost: none on the server.

```php
TextInput::make('name')->afterStateUpdatedJs(<<<'JS'
    $set('code', ($state ?? '').toUpperCase())
    JS),
```

A content type's title uses it to keep a new record's slug following the title (`followSlug($state)`,
[content](content.md), "The form").

**Server-side state hooks** (Filament 5's names and semantics; `Hata\Forms\Components\Concerns\HasStateHooks`, on every
field; a resource's, a content type's and a page's form only: a theme setting and a repeater's row refuse them,
`problemIn()`, `problemInRow()`; a content type's form is a resource form saved by `SaveRecord`, so they run there as on
a resource, `$get('phone')`/`$set('phone', …)` reading the type's own field at `fields.phone`, `StatePath`). Each closure is called by the names of its parameters: `$state`, `$get`, `$set`,
`$record` (the form's saved record, else null: a create form, a page form without one; a page's `getState()`
validates without a record, so there `beforeStateDehydrated()` gets null and `create`), `$operation` (`create`/`edit`),
`$context`, and `$old` for `afterStateUpdated()`; a parameter typed `Hata\Forms\Get` or `Hata\Forms\Set` gets it whatever its name. `$get('path')`
reads the form's state and `$set('path', $value)` writes it, by a dotted path from the form's root (`title.en`); `$set`
never calls another field's hook (Filament's default). Hata's form is flat, so a path is never relative to a container
(Filament's `../`). Nothing runs for a field that declares none.

- `afterStateHydrated(?Closure)`: after the form is filled (the first fill, the refill after a save, a page form's
  `fill()`), once the whole state is built, field by field in form order; a hidden field is skipped. Where Filament calls
  `$component->state(…)`, a Hata field sets its own value with `$set('<its name>', …)`. Unlike `formatStateUsing()` (one
  stored value to its form value) it sees and may change the whole state. On a new translation the values copied from the source are put
  over the filled state after it, so they win over a value the hook set.
- `beforeStateDehydrated(?Closure)`: after validation, before any field's value becomes its stored value (a page's
  `getState()`, a resource's `SaveRecord`), for each enabled field the state holds. What it sets is then stored through
  that field (`dehydrated()`, `dehydrateStateUsing()`, `toStorage()`) and is not validated again: it is the developer's
  value, not the request's. On a resource a field in a JSON column is a flat key here (`$get('specs.color')`, not
  `$get('specs')['color']`); a relationship `CheckboxList` is saved from the validated values, not from this state.
- `live(bool $onBlur = false, int|string|null $debounce = null)`: the browser sends a change of the field's value at
  once, 150 ms after the last change by default (`debounce: 500` or `'500ms'`, `'1s'`), or with `onBlur` when the focus
  leaves the field. The field views keep their `wire:model`: the field's wrapper watches its state path (Alpine) and
  calls `$wire.$commit()`; a value the server's response brought (a hook that set its own field) is not sent back, and a
  change undone within the pause sends nothing. Each change is one request that renders the page again: opt in only
  where the server must react.
- `afterStateUpdated(?Closure)`: runs on the server whenever Livewire updates the field's state, live or not (a
  deferred field's hook runs with the next request that carries its value), with `$state` (a `translatable()` field's
  whole map) and `$old`. Not for a hidden or disabled field, a read-only form, or a path no field declares; Livewire
  refuses its `updating*`/`updated*` hooks called from the browser. An update that Livewire sends for a parent path (the whole `data`,
  when every value changed) runs the hook of each field under it whose value changed; a field's hook runs once per
  request, with `$old` as it was before the request's first update of it (two languages or two rows changed at once).
  The server's own assignment (`$this->data = …`, `fill()`) runs none.

```php
TextInput::make('title')->live(onBlur: true)->afterStateUpdated(function (?string $state, Set $set): void {
    $set('code', Str::slug($state ?? ''));
}),
TextInput::make('price')->beforeStateDehydrated(fn (Set $set, $state) => $set('price', round((float) $state, 2))),
```

Cost: none for a field without hooks; one closure call per declared hook; a `live()` field one request per change.

### SeoPreview

`Hata\Forms\Components\SeoPreview::make()` (a `Placeholder`, key `seo_preview`) draws the search result preview
(`data-test="seo-preview"`): the address as a search engine shows it (host › path, from the Address card's prefix and
slug), the title and the description, read from the form's state in the browser as the editor types, with no request.
The title is the `title()` field's value (default `seo_title`), else the fallback field's (`title`) and " - " and the
site name in the record's language; the description is the `description()` field's (default `seo_description`), else
the fallback field's (`excerpt`), else a hint. Any resource's or page's form may use it; a content type's SEO section
does. `->title('meta_title', 'name')`, `->description('meta_description', 'summary')` name other fields (null: no
fallback). Cost: the site name, in memory.

### Labels

| Place | Label without `label()` |
|---|---|
| Resource | `hata_resources.<key>.fields.<name>` in the site's `lang/<locale>/hata_resources.php`; a relationship field by its relation (`category`, not `category_id`); a relationship `Repeater`'s row field `hata_resources.<key>.rows.<relation>.<name>` |
| Content type | the site's `hata_content.fields.<name>` when the line exists, else Hata's `hata::content.fields.<name>` (`Field::labelText()`) |
| Page | `hata_pages.<key>.fields.<name>` in the site's `lang/<locale>/hata_pages.php`; a `Placeholder`'s heading only when that line exists |
| Theme setting | a `theme::group.key` label is read from the theme's own lang files; without a label, the site's `hata_content.fields.<name>` or Hata's `hata::content.fields.<name>` when one exists, else the name in words (`footer_text` → "Footer text") |

A package's resource or page reads the same lines from its own files (`hata-shop::resources.<key>.…`,
`hata-shop::pages.<key>.…`) once it returns its namespace from `translationPrefix()` ([resources](resources.md), "Labels").

Labels go through `VendorTranslations::label()`, which falls back to the text itself, so `label('Price')` also works.

**A list's items** are named under the list's own label key in its place (`Form::labelKeyFor()`: the key above, e.g.
`hata_resources.<key>.fields.<name>`, or the field's `label()`):

| What | Key under the list's key `K` |
|---|---|
| a `Builder`'s block kind (picker and header) | `K.blocks.<block>.label` (a `Block::label()` first) |
| a block's field | `K.blocks.<block>.fields.<name>` |
| a row's field (a `Repeater`, and a block's repeater, whose `K` is its own key above) | `K.fields.<name>` |

With items under it, `K` is a group and the list's own label is its `label` line (`VendorTranslations::fieldLabel()`
reads either shape):

```php
// lang/en/hata_content.php
'fields' => [
    'content' => [
        'label' => 'Page sections',
        'blocks' => [
            'hero' => ['label' => 'Hero', 'fields' => ['title' => 'Heading']],
            'faq' => ['label' => 'Questions', 'fields' => ['items' => ['label' => 'Questions', 'fields' => ['question' => 'Question']]]],
        ],
    ],
],
```

A field without its line under `K` takes its own label where the site or Hata has one (`hata_content.fields.<name>`),
else the headline of its name (`hero_banner` → "Hero Banner"); a block kind without one, the headline of its name.
Validation messages name an item's field the same way (`Form::attributeLabels($state)`).

`label(false)` draws no visible label: the field's own label (the one it would have without `label()`) goes to screen readers only (`aria-label`). For a field alone in a section that already names it (the users' roles, the roles' permissions). Validation messages keep naming the field by that label.

### Field actions

`suffixAction()` and `hintAction()` put an action on a field (Filament's names; v0.30.0). It is a full
`Hata\Actions\Action` run by the component's action runner ([admin-extensions](admin-extensions.md), "Actions"): a
confirmation, a form and a modal work as anywhere; without a modal it runs in the one request of its click. Its context
is `['placement' => 'field', 'form' => 'data'|'mountedActionsData.<n>', 'path' => <the field's name>]`: `form` is the
bound form the field is in, the page's own or a mounted action's (a field action inside an action's modal mounts on
top of it and leaves it open with its data). Its closures get, besides the action's own (`$record` is the form's record,
null on a create page and a page form; `$livewire`, `$data`, `$arguments`, `$user`), `$get` and `$set` over that
form's state (`Hata\Forms\Get`/`Set`, as a state hook's), `$state` (the field's value) and `$component` (the field, also
by its class):

```php
TextInput::make('slug')
    ->suffixAction(Action::make('generate')->icon('sparkles')->tooltip('hata_resources.posts.actions.generate')
        ->action(fn (Get $get, Set $set) => $set('slug', Str::slug($get('title')))))
    ->hintAction(Action::make('preview')->url(fn (?Model $record) => $record?->url(), shouldOpenInNewTab: true));
```

A field action changes the form's state only (nothing is saved before Save); the page's record and lists are not read
again after it, and what its closure returns is never a toast's title (a toast comes from `successNotificationTitle()`).
The runner finds the field again on every call, at the form's current state: a path that names no field of that form
(or another field's action), a hidden field, a read-only one (a read-only form, a `disabled()` field), or a context
naming a record or a table is a 404; an action `hidden()` or not authorized for the form's record a 403; nothing
changes.

## Fields

### TextInput

One line of text, or a number. Without `numeric()` a stored number (an integer column) is shown as text and saved as
it was, in a `Textarea` too.

| Method | Meaning |
|---|---|
| `email()` | Laravel's `email` rule; the input is `type="email"` |
| `url()` | a web address: `http://` or `https://` with a host that passes the links' allowlist (`MenuLink::isAllowedUrl()`), so a view may print it in an `href`; message `content.form.web_url_invalid`; the input is `type="url"` |
| `maxLength(int $length)` | the most characters a text may have, instead of 255 (Filament's name); the column must have the room. A number has no length |
| `numeric()` | a number: the `numeric` rule, stored as an int or a float, drawn as a number input |
| `integer()` | a whole number: `numeric()` with the `integer` rule |
| `unique()` | resource only (refused elsewhere): no other record of the model may hold the value as it would be stored (the input through `toStorage()` and `dehydrateStateUsing()`: a lowercased e-mail is checked lowercased, so `A@x.com` against a stored `a@x.com` is a validation error, never a database error), the record itself excepted, within the resource's `scopeFor()`; one query when the value is not empty |
| `password(bool $condition = true)` | a masked input (`type="password"`, `autocomplete="new-password"` unless `autocomplete()` says otherwise, and then with the site's `passwordrules` hint from `Password::defaults()`) that never shows the stored value: the form starts empty (`toForm()` gives `''`), so a saved password never reaches the page. Stored as typed (not trimmed, as Laravel's `TrimStrings` leaves passwords), empty → null, and written only when typed: `password()` sets `dehydrated(fn ($state) => filled($state))` unless a `dehydrated()` of a condition of its own came before, and a `dehydrated()` after it replaces that, so an empty input on edit never wipes the stored one. A resource's, a page's and an action's form only; an empty one has no key in the action's `$data`, so the action merges it over what is stored |
| `autocomplete(?string $value)` | the browser's autofill hint (`'name'`, `'email'`, `'current-password'`, `'off'`); null (the default) leaves a password input at `new-password` and any other without one. Only drawn, so it applies everywhere; a `confirmed()` password's second input stays `new-password` |
| `revealable(bool $condition = true)` | a button in a password input that shows and hides what was typed (Flux's `viewable`) |
| `confirmed(bool $condition = true)` | the value is typed twice: a second input "<label> again" (`hata::forms.confirmation`) binds `data.<name>_confirmation`, which the form starts empty and never stores; Laravel's `confirmed` rule, its error under the first input. Resource and page form only, not with `translatable()` |

- **Stores** text trimmed, an empty value as null; a number as an int or a float, null when empty; a password as typed.
- **Validates** `string|max:255` (or its `maxLength()`; plus `email` or the URL rule, and `confirmed`), or `numeric` (plus `integer`).
- **Everywhere**: resource, content type, a repeater's row, a relationship `Repeater`'s row, theme setting
  (`password()`: a resource, a page and an action's form only; `confirmed()`: a resource and a page form only; never in a row).
- **A password** that may stay as it is on edit: required on create only, written only when typed (`password()`'s
  own default), hashed by the model's `hashed` cast (or by `dehydrateStateUsing()`):

```php
TextInput::make('password')
    ->password()
    ->revealable()
    ->confirmed()
    ->required(fn (string $operation) => $operation === 'create')
    ->rules(fn (): array => [Password::default()]);
```

  The rules go in a closure so `Password::default()` is read when the form validates, after the site's
  `AppServiceProvider` has set `Password::defaults()`: an array would capture the policy when the resource registers
  (Hata's providers boot first), and the site's would never apply.
- A resource's record title (headers, confirmations, toasts) is the value of its form's first `TextInput` that is not
  `numeric()` (`Resource::getRecordTitle()`).

```php
TextInput::make('title')->required();
TextInput::make('email')->email()->unique();
TextInput::make('stock')->integer()->rules(['min:0']);
```

### Textarea

Several lines of plain text.

- **Stores** the text trimmed, null when empty. **Validates** `string|max:5000`, or its `maxLength(int $length)`.
- **`rows(int $rows)`**: the lines the input shows, 3 by default (both Filament's names).
- **Everywhere** (as `TextInput`). A view prints it escaped; `displayFields()` marks it `multiline` (print with
  `white-space: pre-line`).
- **`recommendedLength(?int $length)`** (Hata's own; Filament has no such method, its limits are `maxLength()` and
  rules): "N / <length>" under the field, amber past the length, counted by Alpine from the field's state as one
  types (characters, not bytes; no request). A recommendation, not a rule: a hard limit goes through `rules()`.

```php
Textarea::make('address');
Textarea::make('site_description')->recommendedLength(160)->rules(['max:300']);
```

### Select

A choice among fixed options.

| Method | Meaning |
|---|---|
| `options(array $options)` | `value => label`; a label is a translation key or a plain string; an integer key (a record's id) is compared as its digits, and a stored int fills the field as that string |
| `disableOptionWhen(Closure $callback, ?string $message = null)` | draws the options the closure says yes to disabled (told by name `$value`, a string, `$label`, `$record`, `$context`, `$operation`, as `CheckboxList`'s); the form refuses a disabled option with "This option is not available." (`hata::forms.option_unavailable`), or the translation key `$message` (Hata's own argument), unless it is the value the form started with (the saved record's, a page form's `fill()`, kept in the locked `formStored`), so a value set earlier stays savable. Not with `relationship()` (a `LogicException`) nor `translatable()` |
| `selectablePlaceholder(bool $condition = true)` | `false` leaves the empty choice out: for a required select with a `default()`, where it could only be refused |
| `getSearchResultsUsing(Closure $callback)` | the dropdown searches on the server (Filament's name; `searchFormSelect(name, search, form)` with the form's state root, the page's `data` or a mounted action's): the closure gets by name `$search` (the typed text, trimmed, at most 100 characters), `$record`, `$context`, `$operation` and returns `value => label`; the first `Select::SEARCH_RESULTS_LIMIT` (50) are shown. Needs `getOptionLabelUsing()`; not with `disableOptionWhen()`, `translatable()` or `relationship()` (below) |
| `getOptionLabelUsing(Closure $callback)` | the label of a value `options()` does not hold (Filament's name): told by name `$value` (a string), `$record`, `$context`, `$operation`; null means the value may not be chosen, and the form refuses it (`validation.in`; when validating, `$record` and `$context` are null) |
| `searchable(bool $condition = true)` | a search field in the dropdown that filters the options as one types; `false` keeps the plain native select; unset, a select of more than 7 options gets one on its own (below) |
| `searchableInList()` | the value is kept in the record's search index, so the admin list's search finds the record by it (what `searchable()` means on other fields) |
| `relationship(string $name, string $titleAttribute = 'name')` | resource only: the record the model belongs to (below) |

- **Stores** the chosen value as a string, null for none ("None" is always the first option; `placeholder()` renames
  it). **Validates**
  `Rule::in()` of the option values. On a resource, an enum cast attribute is shown by its value.
- **Searched** in the list (`searchableInList()`) by its stored value, not its label.
- **Everywhere**; a relationship `Select` only in a resource's form.
- **The dropdown's search** (decision 98). A select of more than `Select::SEARCH_THRESHOLD` (7) options, the empty
  choice not counted, gets a search field on its own; `searchable()` forces it on a shorter one, `searchable(false)`
  keeps a long one native. Typing filters the options by their labels, ignoring case in any alphabet
  (`toLocaleLowerCase()`, so "укр" finds "Україна") and matching anywhere in the label; ↑/↓, Home, End, Enter and Esc
  work, the chosen option is checked, and "Nothing found" shows when nothing matches. It runs in the browser on the
  options already in the page: no request and no query. The native select stays underneath with its `wire:model`
  (the Blade wrapper `<x-hata::admin.searchable-select :searchable>` and the Alpine `searchableSelect`; the same
  wrapper serves Hata's own long selects: parent, author, language, time zone, list filters, link and block
  positions). A short select stays native, with the phone's own picker.
- **A search on the server** (`getSearchResultsUsing()` + `getOptionLabelUsing()`), for a choice among more records
  than a page should hold. The page draws only the chosen value's option, labelled by `getOptionLabelUsing()` (one
  lookup per render, and one when the form validates); the dropdown always has its search field and lists what the
  page answers: one Livewire call (`InteractsWithForm::searchFormSelect($name, $search)`, `#[Renderless]`, in
  `BrowserCalls::ACTIONS`) when it opens and after each pause in typing (250 ms), the last answer winning; "Searching…"
  shows while one is on its way. The call runs under the page's own guard (a Hata page's `GuardsPage`, a resource
  page's permission check) and answers nothing for a field that is no such select, is hidden or is read-only. A chosen
  result the select does not hold yet becomes its option in the browser, so `wire:model` takes its value. The value is
  valid when `options()` holds it or `getOptionLabelUsing()` names it, so the label closure is also the rule: return
  null for a value that may not be chosen, or a label (say "no longer available") to let a later check refuse it with
  its own message. A relationship `Select` keeps its own search dialog (`searchRelated()`, its own query and
  `BelongsToSelect::SEARCH_LIMIT`); it could move onto this one later, and is not converted here.

```php
Select::make('featured_page')
    ->getSearchResultsUsing(fn (string $search): array => Entry::query()->ofType('pages')->search($search)->orderBy('path')->limit(20)->pluck('title', 'id')->all())
    ->getOptionLabelUsing(fn (string $value): ?string => Entry::query()->ofType('pages')->whereKey((int) $value)->value('title'));
```

```php
Select::make('status')->options([
    'new' => 'hata_resources.requests.status.new',
    'done' => 'hata_resources.requests.status.done',
])->required();
```

#### A relationship `Select`

`Select::make('category_id')->relationship('category', 'name')` sets the model's `belongsTo` relation `category`.
The field is named by the relation's foreign key; `name` is the related attribute that names a record (`name` by
default). It returns the internal `Hata\Forms\Components\Relationships\BelongsToSelect`, carrying what was set on the
select before it (label, helper text, placeholder, default, disabled, the dropdown's search, rules, side column). Its `placeholder()` names the
empty choice ("None", or "Choose…" on a required one) in the select and on the dialog's button.

| Method | Meaning |
|---|---|
| `modifyQueryUsing(fn (Builder $query, ?Model $record) => …)` | narrows the records that may be chosen; `$record` is the record being edited, null on the create page; the resource's `scopeFor()` applies too |

- **Select or dialog.** Up to 200 related records (`BelongsToSelect::SELECT_LIMIT`): a native select ordered by the
  title attribute, searching in its dropdown as `searchable()` says (above). With more, a button opens a dialog that searches them (20 rows a search, `SEARCH_LIMIT`; the
  related model's `search` scope when it is `Searchable`, else a case-insensitive `LIKE` on the title attribute). Which
  of the two is decided once, when the page opens.
- **Stores** the related key (an int), null for none; nullable unless `required()`.
- **Validates** `integer` and that the key is one of the choices (`exists` through the same scopes); a record never
  belongs to itself.
- The create page takes no value from the query string. Opened from a relation manager (`?return=`), the field of the
  parent's foreign key is left out and the key set by `SaveRecord` as a fixed attribute (`FormContext::$fixed`: a field
  it names is hidden, so neither drawn, validated nor saved).

Details: [resources](resources.md), "A relationship `Select`".

### Radio

A choice of fixed options drawn as radio buttons (Filament's name). It **is a `Select`** underneath (`Radio extends
Select`): the same `options()` (labels are translation keys, translated as a select's; a theme's through its texts),
`disableOptionWhen()`, value rules (one of the options; a disabled one only when it is the value the form started with)
and storage (the option's value as a string), so every place that reads a select's value (a list column, the public
fields, a theme's stored settings, shared values) reads a radio's too. It has no empty choice and no dropdown:
`placeholder()` and `searchable()` mean nothing, `getSearchResultsUsing()` is refused.

| Method | Meaning |
|---|---|
| `inline(bool $condition = true)` | the options in a row instead of stacked (Filament's name) |
| `descriptions(array $descriptions)` | a line under an option: `value => translation key or text` (Filament's name) |
| `cards(bool $condition = true)` | the options as selectable cards: each card holds the option's swatches, label and description, the chosen one ringed in the accent colour; the native radio stays in it (hidden), so the arrow keys and Tab work as on any radio group |
| `columns(int\|array $columns)` | the cards' grid, as `Section::columns()` takes it (`['default' => 2, 'sm' => 3]`); none for one card per row |
| `swatches(array $swatches)` | **Hata's own, no Filament counterpart**: colour dots in an option's card, `value => ['#2563eb', 'oklch(0.6 0.2 250)', …]`; a hex colour or a CSS colour function only (anything else throws: the colours are printed into a `style` attribute) |

- **Stores** the option's value as a string, null when none is chosen. **Validates** `in` the options, and the disabled
  options as a `Select` does.
- **Everywhere** a `Select` applies: a resource's and a page's form, a content type, a theme's settings (a manifest
  declares it as any field) and a repeater's rows; `disableOptionWhen()` where a select's is allowed.
- Drawn as native radio inputs sharing one name in a `role="radiogroup"` labelled by the field's label (its
  `aria-label` with `label(false)`). No query.

```php
Radio::make('color_scheme')
    ->options(['blue' => 'theme::settings.blue', 'rose' => 'theme::settings.rose'])
    ->cards()
    ->columns(['default' => 2, 'sm' => 3])
    ->swatches(['blue' => ['#2563eb', '#eff6ff'], 'rose' => ['#e11d48', '#fff1f2']]);

Radio::make('media_format')
    ->options(['webp' => 'WebP', 'original' => 'Keep the original', 'avif' => 'AVIF'])
    ->descriptions(['avif' => 'not available yet'])
    ->disableOptionWhen(fn (string $value): bool => $value === 'avif');
```

### CheckboxList

Several of a list of options, one checkbox each (`Hata\Forms\Components\CheckboxList`, Filament's name).

| Method | Meaning |
|---|---|
| `options(array\|Closure $options)` | `value => label` (a translation key or plain text); a nested array is a group, as in Filament's `Select` (`group label => [value => label]`, the label a translation key or plain text), drawn as a framed block with its label; a `Closure` gives them when the form draws or validates, told by name `$record`, `$context`, `$operation` |
| `relationship(?string $name = null, string $titleAttribute = 'name', ?Closure $modifyQueryUsing = null)` | resource only: the related records of the model's `belongsToMany` relation (below) |
| `getOptionLabelFromRecordUsing(Closure $callback)` | a relationship field's label of each related record, `fn (Model $record) => …` (a translated role name); the records are then read as models, in the same one query |
| `disableOptionWhen(Closure $callback)` | disables the options the closure says yes to, told by name `$value` (a string), `$label`, `$record` (null on create), `$context` (the actor is `$context->actor`) and `$operation`; a disabled option is drawn disabled and keeps its stored state whatever the request sends (below) |
| `descriptions(array\|Closure $descriptions)` | a line under an option, `value => text` (a translation key or plain text), or a closure giving them (`$record`, `$context`, `$operation`): for one, why an option is disabled |
| `columns(int\|array $columns)` | a grid: a number of columns from the `lg` breakpoint up (Filament's), or per breakpoint (`['default' => 1, 'sm' => 2, 'xl' => 3]`, breakpoints `default`, `sm`, `md`, `lg`, `xl`, `2xl`, 1 to 12; anything else throws) |
| `emptyLabel(string $text)` | the text in place of the options when there are none (a translation key or plain text), where "nothing to choose from" says too little |
| `bulkToggleable(bool $condition = true)` | "Select all" and "Clear all" (`hata::forms.checkbox_list.all`, `.none`) above the options (two or more), or above each group's: a request to `toggleCheckboxListOptions()` of the form's component (`InteractsWithActions`, with the form's state root: the page's `data` or a mounted action's `mountedActionsData.<n>`), which checks or unchecks only the options that are not disabled; a disabled option keeps its state |
| `saveRelationshipsUsing(Closure $callback)` | resource only. A relationship field: saves the relation itself instead of `sync()`, told by name `$record`, `$state` and `$context` (the form's `FormContext`, with the actor; below). A list of fixed options: makes it one saved after the record by the closure (`$state` the checked values as strings), never written to an attribute; its stored state comes from `formatStateUsing()` |

- **Form value** a list of the checked values as strings; **stores** that list (fixed options: in the column, JSON with
  an `array` cast, or the content type's `fields`). **Validates** `array` (`required` means at least one checked) and
  each value one of the options (`CheckboxList::optionRules()`: `validation.in`, keyed `data.<name>.<n>`, and the list
  no longer than the options, `validation.max.array`), the options read once with the form's record and context into a
  set looked up by key (one lookup per value).
- **A disabled option keeps its stored state** (`disableOptionWhen()`, `CheckboxList::keepDisabled()`), in a
  resource's and a page's form (a content type and a theme setting refuse `disableOptionWhen()`, as they refuse
  `disabled()`: they store their values directly, with no rule for keeping one):
  the save keeps what the request sent without the disabled options, plus the disabled options the stored state holds.
  The stored state is the saved record's (a resource: the attribute, or `formatStateUsing()`; a relationship: below),
  else, on a page form, what `fill()` last filled the form with (kept in the component's locked `formStored`, out of
  the browser's reach), else nothing: a new record never takes a disabled option. A forged request is ignored, not
  refused.
- **Drawn** as `flux:checkbox.group` with a `flux:checkbox` per option (Flux free), the field's label and helper
  text; a field with no options says "Nothing to choose from." (`hata::forms.checkbox_list.empty`).
- **Everywhere** with fixed options (searched by its values); a relationship field, or fixed options with
  `saveRelationshipsUsing()`, in a resource's form only, never `shared()`, `searchable()` or in a row.

#### A relationship `CheckboxList`

`CheckboxList::make('roles')->relationship()` sets the model's `belongsToMany` relation `roles` (the field's name, or
the first argument), each related record named by `name` (the second). `$modifyQueryUsing(Builder $query)` narrows the
records offered; they are ordered by the title attribute unless it orders them. The form checks once, the first time
its fields are read, that the relation is a `belongsToMany` of the model (an `InvalidArgumentException` naming it).

- **Fills** the edit form with the keys of the related records: from the relation when the record has it loaded (a
  resource whose query eager loads it pays nothing), else one query of the keys (`allRelatedIds()`); a new record none.
- **Saves** after the record, inside `SaveRecord`'s transaction, after the relationship `Repeater`s' rows and before the
  form cards (`$alsoSave`) and `afterCreate()`/`afterSave()`: `sync()` of the checked keys (ints for an integer key), or the
  `saveRelationshipsUsing()` closure with `$record`, `$state` (the keys) and `$context` (the form's `FormContext`, null outside a form). The record's loaded relation is dropped, so
  the form refills from the database. Never written to an attribute. A field the data does not hold, one that is
  `disabled()` or one whose `dehydrated()` says no is not written at all.
- **A disabled option keeps its stored state.** With `disableOptionWhen()`, the save reads the options (one query) and,
  only when some option is disabled, the stored keys (one more) and puts every disabled option back as it was stored: a disabled stored key stays
  checked, a disabled unstored one stays unchecked, whatever the request sends. A new record has nothing stored, so it
  never takes a disabled option.
- **A refusal.** A `ProtectedActionException` thrown from `saveRelationshipsUsing()` (or a hook) rolls the save back
  and shows on the form, under the field it names ([resources](resources.md), "The form").

```php
CheckboxList::make('tags')->relationship('tags', 'name')->columns(3)->bulkToggleable();

CheckboxList::make('departments')
    ->relationship(modifyQueryUsing: fn (Builder $query) => $query->orderBy('position'))
    ->getOptionLabelFromRecordUsing(fn (Department $record) => __('hata_resources.departments.names.'.$record->code))
    ->disableOptionWhen(fn (string $value, ?FormContext $context) => $value === '1' && ! $context?->actor?->can('departments.edit'))
    ->descriptions(['1' => 'hata_resources.employees.hints.board_only'])
    ->saveRelationshipsUsing(function (Employee $record, array $state): void {
        if (count($state) > 3) {
            throw ProtectedActionException::because('hata_resources.employees.too_many', field: 'departments');
        }

        $record->departments()->sync($state);
    });
```

### Toggle

Yes or no.

- **Stores** a bool. **Validates** `boolean` only: `required()` has no effect (a toggle is always true or false).
- **Everywhere**. Not searched.

```php
Toggle::make('featured')->aside();
```

### DatePicker

A calendar day.

- **Stores** `Y-m-d`; a malformed date gives null and its rule reports it. **Validates** `date_format:Y-m-d`.
- **Shows** the day of a stored value: a date object, or a string starting with a day (an uncast `datetime` column
  shows its day). On a resource, submitting the day the record already holds leaves the attribute as it is, so a
  stored time is not cut to midnight.
- **Everywhere**. There is no date-time or time field yet.

```php
DatePicker::make('starts_on')->required();
```

### ColorPicker

A colour as `#rrggbb`: the browser's colour picker and the hex text beside it, both bound to the same value. While
the value is empty or not a colour yet, the picker holds white under an empty swatch (a struck-through square), never
an empty value (a native colour input would show black and the browser would warn); its error is drawn once, under
the pair.

- **Stores** the value lowercase, null when empty. **Validates** `/^#[0-9a-fA-F]{6}$/` (`ColorPicker::PATTERN`),
  message `content.form.color_invalid`.
- **Everywhere**.

```php
ColorPicker::make('accent');
```

### Hidden

A value the form holds and gives back without drawing it (Filament's name, v0.51.0): what a repeater's row is about, set
by the page and told by the row's `itemLabel()`. The browser can still change it, as any value of a form, so
`rules()` say what it may be.

- **Stores** the text, number or boolean as it is, null when empty. **Validates** that it is no list.
- **Everywhere**, but not in the rows of a relationship `Repeater`.

```php
Repeater::make('filters')->itemLabel(fn (?array $state) => $labels[$state['filter'] ?? ''] ?? '')->schema([
    Hidden::make('filter')->rules([Rule::in(array_keys($labels))]),
    Toggle::make('on'),
]);
```

### Slider

A number on a range input (Filament 4's name), its current value beside the label following the thumb in the browser
(no request).

| Method | Meaning |
|---|---|
| `range(int\|float $minValue, int\|float $maxValue)` | the smallest and the largest value (Filament's name); 0 to 100 by default; a minimum not below the maximum throws |
| `step(int\|float $step)` | the step between two values, 1 by default (Filament's name); zero or less throws |
| `rangeLabels(?string $min, ?string $max)` | Hata's own: a word under each end (translation keys or text), e.g. "Smaller file" … "Better quality" |

- **Stores** an int (a float when the step or the minimum is a fraction), null when empty. **Validates** `numeric`,
  `integer` for a whole step, and `between:<min>,<max>`.
- **Everywhere**.

```php
Slider::make('quality')->range(50, 100)->rangeLabels('hata::site_settings.media.quality_smaller', 'hata::site_settings.media.quality_better');
```

### RichEditor

Formatted text in the same Tiptap editor as a record's body, kept to the same rules.

| Method | Meaning |
|---|---|
| `toolbarButtons(array $buttons)` | only these buttons; Hata's fixed toolbar layout (`EditorButtons::GROUPS`) decides where they go. Filament 4's nested groups (`[['bold', 'italic'], ['h2', 'h3']]`) are accepted and read as one list, one level deep |
| `disableToolbarButtons(array $buttons)` | every button the field has but these |
| `wordCount(bool $on = true)` | the word and character count under the editor, on by default |
| `allowedButtons()` / `hasWordCount()` | what the field has; the buttons in the order of `EditorButtons::ALL` |

An unknown button name, also inside a group, is an `InvalidArgumentException` at once, listing the valid names. In HTML
mode (`source`) the text is written to the form as typed and saved as such, cleaned the same way; going back to the
editor first lists the tags the field cannot hold.

**The buttons** (`Hata\Support\Content\EditorButtons::ALL`, every one by default; Filament's names): `bold`, `italic`,
`underline`, `strike`, `subscript`, `superscript`, `code`, `link`, `h2`, `h3`, `h4`, `alignStart`, `alignCenter`,
`alignEnd`, `alignJustify`, `bulletList`, `orderedList`, `blockquote`, `codeBlock`, `horizontalRule`, `table`,
`attachFiles`, `details`, and the tools `clearFormatting`, `undo`, `redo`, and Hata's own `video`, `source` (HTML mode)
and `fullscreen`.

- **Stores** HTML cleaned by `BodySanitizer` with a sanitizer built for the field's own buttons, so the markup of a
  button the field lacks (a table pasted or typed in HTML mode) is stripped on save; null for an empty document.
  Being cleaned on save, it may be printed unescaped; Hata prints it through `BodyRenderer`.
- **Validates** `string` and at most `RichEditor::MAX_BYTES` (1 000 000 bytes) as sent (`content.entry.body_too_long`).
- **Media**: its images are recorded as usages of the media library; deleting a file removes its images.
- **Searched** by its text without the markup.
- **Places**: resource, content type, theme setting, and a repeater's row (below, "Repeater": the editor of a row is
  made anew when its row changes place).
- A content type's **body** is a `RichEditor` too: the type trims it in `bodyEditor()`.

```php
RichEditor::make('notes')->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList']])->wordCount(false);

public function bodyEditor(RichEditor $editor): RichEditor
{
    return $editor->disableToolbarButtons(['table', 'video']);
}
```

The editor itself (the toolbar, images, embeds, HTML mode, the keys): [content](content.md), "Editor"; what the
markup may hold: [content](content.md), "Body".

### MediaFile

One file of the media library, chosen with the picker (which also uploads).

| Method | Meaning |
|---|---|
| `accept(string $accept)` | the kind of file: `image`, `document` or `any` (the default) |
| `extensions(?array $extensions)` | narrows the kind to these extensions (`['png', 'jpg', 'jpeg', 'webp']`): the picker offers only those and the rule refuses another |

- **Stores** the media id (an int), null when none. **Validates** with `Hata\Rules\MediaSelection`: an existing file
  of the accepted kind (the browser can send any id).
- **Media**: its usage is recorded; deleting the file empties the field.
- **Everywhere**, a repeater's row included. On a resource the column is an integer; for the library to name and link
  the record, the model implements `UsesMedia` and uses `UsesMediaAsResource` ([resources](resources.md), "The form").
- **Public page**: named in a resource's `PublicAddress::fields()`, its image is a `fields` row of the kind `image`
  (the `Media`) and joins `pictures` ([resources](resources.md), "A record's page").

```php
MediaFile::make('photo_id')->accept('image');
MediaFile::make('price_list')->accept('document');
```

### Gallery

Several images of the media library, in the order they were picked.

- **Stores** a list of media ids (ints, each once). **Validates** `array`, at most 100 items, each an existing image
  (`MediaSelection('image', multiple: true)`).
- **Media**: usages recorded; a deleted file is taken out of the list.
- **Everywhere**. On a resource the column is JSON with an `array` cast.
- **Public page**: named in a resource's `PublicAddress::fields()`, a `fields` row of the kind `gallery` (its `Media`
  images in order), also in `galleries` and `pictures`, read in the page's one pictures query ([resources](resources.md),
  "A record's page").

```php
Gallery::make('gallery');
```

### Link

One link (`Hata\Blocks\MenuLink`): a record (by its group of translations, so the public side follows the visitor's
language), the home page, a type's list, a URL, or a record of a resource with public pages (`record`: by the
resource's key and the record's, never an address).

- **Stores** `array{kind: 'entry'|'home'|'list'|'url'|'record', group?: int, type?: string, url?: string, resource?:
  string, record?: int|string}` holding only the keys its kind needs, or null when none is chosen.
- **Validates** (`Link::linkRules()`, shared with `MenuItems`): the kind (`required()` asks for one); a record of an
  active routable type, a type with a list, a URL passing `MenuLink::isAllowedUrl()` (`http(s)://` with a host,
  `mailto:`, `tel:`, a site path; never `javascript:`, `data:` or `//host`), at most 2048 characters, or a resource
  with public pages (`Link::linkableResources()`; else `content.form.link.resource_invalid`) and one of its records,
  live or in the trash (`getEloquentQuery()`; else `content.form.link.record_invalid`).
- **Places**: content and block types, a repeater's row (a slide's link); may be `shared()`. Not in a resource or a
  theme setting.
- **A resource's record** (`record`): the kind "A data record" is offered while the user may `view` a resource with public pages
  (`Link::viewableResources()`); the
  record picker then lists the live records with an address of the resource chosen in it (a select when there are
  several, only those the user may `view`), in the form's language for a translatable one. The public side resolves
  the address on each render through the resource's `getPublicUrl($record, $locale)` in the visitor's language,
  following a translatable record's group to its translation there, so a renamed slug, a moved record or a new
  language prefix never breaks the link ([blocks](blocks.md), "Menus and links").

```php
Link::make('cta')->required();
```

The link editor, the record picker and every rule: [content](content.md), "Fields" → "Link".

### MenuItems

A tree of menu items, at most `maxDepth()` levels (three unless set, `MenuItems::DEFAULT_MAX_DEPTH`), each an optional
label and a link.

| Method | Meaning |
|---|---|
| `maxItems(int $max)` | the most items on all levels together (200 unless set) |
| `maxDepth(int\|Closure $depth)` | the deepest level, 1 being the top: 1 is a flat list; 3 unless set; no upper limit. Less than 1 throws `InvalidArgumentException` naming the field. A `Closure` is called with nothing each time the depth is read (`getMaxDepth()`), so the editor, its actions and the save always agree; it must return an integer of 1 or more |

- **Stores** `list<array{id: string, label: ?string, link: array{…}, children: list<…>}>`; `id` is a short random
  string made on the server.
- **Validates** every level's items and links, the count (`content.form.menu.too_many`) and the depth
  (`content.form.menu.too_deep`, a plural line carrying the field's depth: "A menu has at most 5 levels."). The
  server checks the depth on every tree action (add, indent, drop) and on save; the browser's `maxDepth` only shapes
  the drag.
- **Places**: content and block types only (the shipped Menu block). Never shared, never in a repeater's row, never a
  resource field or a theme setting.

```php
MenuItems::make('items')->maxItems(100)->maxDepth(5);
MenuItems::make('footer')->maxDepth(1); // a flat list: no sub-items, no indent
```

The shipped Menu block (`MenuBlock`) is three levels deep; a site lists a subclass in its place in
`hata.content.types` whose `maxDepth(): int` returns another depth.

- **Deep trees in the editor.** A level is indented by `--sort-indent`, set on the list (a size container):
  `clamp(0.75rem, (100cqi - 14rem) / (depth - 1), 1.75rem)`, so the step stays 1.75rem while the deepest row keeps
  about 14rem and shrinks down to 0.75rem in a narrow column or a deep tree. The drag measures the same step, so the
  pointer's shift per level is what is drawn, right to left too.

The tree editor (drag, keyboard menu) and its actions: [content](content.md), "Fields" → "Menu items"; menus on the
public side: [blocks](blocks.md), "Menus and links".

### Repeater

A list of rows, each holding the values of the same sub-fields (the slides of a slider, the questions and answers of
a FAQ). It stands on the row core `Hata\Forms\Components\RowsField`, which it shares with `Builder`.

| Method | Meaning |
|---|---|
| `schema(array $fields)` | the sub-fields of every row |
| `minItems(int $min)` | the fewest rows (none unless set; below 0 is an `InvalidArgumentException`) |
| `maxItems(int $max)` | the most rows (50 unless set; below 1 is an `InvalidArgumentException`) |
| `collapsible(bool $on = true)` | a row folds to its header; **on by default** (Filament: off), since a folded row mounts none of its inputs |
| `collapsed(bool $on = true)` | the rows start folded when the form opens (a new row opens) |
| `cloneable(bool $on = true)` | a row's menu offers Duplicate: a copy right after it |
| `addAction(Closure)`, `deleteAction(Closure)`, `cloneAction(Closure)`, `reorderAction(Closure)`, `collapseAction(Closure)` | Filament's names: change the list's row action of that name (`add`, `delete`, `clone`, `reorder`, `collapse`), each a `Hata\Actions\Action` run by the component's runner in the `field` placement, one request a click, as an owner's override map changes a built-in: `->addAction(fn (Action $action) => $action->label('hata_content.fields.slides.add'))`, `->deleteAction(fn (Action $action) => $action->requiresConfirmation())`, `->collapseAction(fn (Action $action) => $action->hidden())`. The views draw each as the runner shows it (its label and icon; a hidden one not at all, and a forged call to it is a 403). A `Builder` and a relationship `Repeater` (which has `add`, `delete` and `reorder`) take them too |
| `reorderable(bool $on = true)` | the rows change places (Filament's name): **on by default**, a drag by the row's handle and its up and down buttons; `false` draws neither and the page moves nothing ("Reordering rows" below) |
| `itemLabel(string\|Closure $label)` | the row's header: a text, or a closure given the row's state (`fn (?array $state): string`; a closure that gives no text, `''`, `false` or `null`, is passed over); without it "Row n" and the row's first non-empty `TextInput`/`Textarea` value ("Row 2 · Roofs"), else its first non-empty `RichEditor` value without its tags |
| `relationship(?string $name = null)` | resource only: the rows of a `hasMany` relation (below) |

- **Stores** `list<array<string, mixed>>`, each row's values through its sub-fields' `toStorage()` (a `RichEditor`'s
  HTML cleaned for that field's buttons, as on its own). The form gives each row a `_key` (`RowsField::ROW_KEY`) that
  is never stored; a stored item that is not an array is dropped when the form opens.
- **Validates** `array|list|min:<minItems>|max:<maxItems>` (`required()` asks for one row), each row an array, and
  each sub-field's rules in every row, so an error shows under that row's input (`fields.slides.1.title`).
- **Sub-fields** may not be shared, translatable, named `_key`, declared twice, or a field that cannot sit in a row
  (`Field::canSitIn(RowPlace::Row)` false: another `Repeater`, `MenuItems`, `Placeholder`, a relationship field), nor
  use `aside()`, `disabled()`, `unique()` (a relationship `Repeater`'s rows may) or the search index (`searchable()`, a `Select`'s `searchableInList()`: a
  row's fields are not searched; a `Select`'s own `searchable()`, its dropdown's search, is fine): `schema()` throws
  (`Field::problemInRow()`; a relationship `Repeater` is refused when its resource registers). A `RichEditor` may sit
  in a row.
- **Places**: content and block types (never shared: rows belong to each translation, and a new translation gets a
  copy), a Hata page's form and a resource (a JSON column with an `array` cast; no `Link` sub-field in either). Not a
  theme setting. A plain `Repeater` may also be a field of a `Builder`'s block (`canSitIn(RowPlace::Block)`), one level
  only.
- **Folding**: a folded row draws only its header, so its editors and pickers are not mounted; which rows are folded is
  kept in the page's state by row key (`foldedRows`), never stored. `collapsed()` folds every row when the form opens;
  a new or duplicated row opens; a save that fails opens the rows holding its errors, and a row holding an error is
  marked in its header. A save that stays on the page keeps every row's key and fold, so open editors stay mounted;
  a new translation's copy starts folded as the source's form does. A read-only form (and a disabled list) folds and
  unfolds as an editable one, with the same rows folded at first; its other row actions are refused. A row action is
  drawn as any action (its label, icon, colour and tooltip; disabled when `disabled()`): Add, Duplicate and Remove
  through `<x-hata::actions.button>` with the item as its argument, a disabled `reorder` as disabled arrows and no
  drag, a disabled `collapse` as a disabled fold chevron. A header action's `refreshFormData([...])` reads the named
  fields again without touching the rows' folds or their stored blocks of an unknown kind.
- **Media** in rows (pickers and the images of a row's rich text) is recorded and cleaned like the sub-field's own.
  The form mounts the editors' image picker for a repeater with rich text (`Form::richTextNames()`); the leave-page
  warning compares a row's editor with the rest of the state and leaves out only the form's own editors
  (`Form::editorNames()`). `searchable()` puts the rows' text (`RowsField::searchText()`) into the record's search
  index.

```php
Repeater::make('faq')->schema([
    TextInput::make('question')->required(),
    RichEditor::make('answer')->toolbarButtons(['bold', 'italic', 'link']),
])->maxItems(20)->collapsed()->cloneable();
```

The rows' editor (add, drag or move, fold, duplicate, remove) and its actions: [content](content.md), "Fields" → "Repeater".

**In an action's dialog** (v0.46.0, decision 140) a `Repeater` works as on a page: the same editor, `minItems()`,
`maxItems()`, `collapsed()`, an error on its row, which opens. Its row actions name the dialog's form
(`['placement' => 'field', 'form' => 'mountedActionsData.<n>', 'path' => <list>]`), on any component with actions (a
list, a table widget too); a form that is no mounted action's, an unknown or hidden list and an unknown item are a 404.
The action's closure gets the rows as a list in `$data`, without their keys. A relationship `Repeater` is refused there
(a resource's form page saves it), and so is a `Builder`.

### Builder

A list of blocks, each of a kind declared in code with its own fields (Filament's `Builder`): the parts of a landing
page in the order the editor chooses. On the row core with `Repeater`.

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
    Block::make('text')->schema([RichEditor::make('text')]),
    Block::make('faq')->schema([
        TextInput::make('heading'),
        Repeater::make('items')->schema([TextInput::make('question'), RichEditor::make('answer')])->maxItems(20),
    ]),
])->minItems(1)->maxItems(30)->collapsed()->cloneable()->searchable();
```

| `Builder` method | Meaning |
|---|---|
| `blocks(array $blocks)` | the kinds (`Builder\Block`); names unique |
| `minItems(int)`, `maxItems(int)` | the number of blocks (none at least, 50 at most unless set; `required()` asks for one) |
| `collapsible(bool = true)` | blocks fold; **on by default** (Filament: off), a folded block mounts no input |
| `collapsed(bool = true)` | the blocks start folded when the form opens (a new block opens) |
| `cloneable(bool = true)` | a block's menu offers Duplicate |
| `reorderable(bool = true)` | the blocks change places: on by default, by a drag or up and down ("Reordering rows" below) |
| `addActionLabel(string $label)` | the Add button's text (a key or a text; "Add a block" by default) |
| `searchable()` | the blocks' text (`TextInput`, `Textarea`, `RichEditor` values, their rows' too) goes into the record's search index |

| `Block` method | Meaning |
|---|---|
| `make(string $name)` | the kind's name, stored as `type` and naming its theme view: `[a-z0-9][a-z0-9_-]*` |
| `schema(array $fields)` | its fields (below) |
| `label(string\|Closure $label)` | the kind's name in the picker and the header; a closure gets `?array $state` (a closure that gives no text, `''`, `false` or `null`, is passed over) |
| `icon(string $icon)` | a Heroicon name for the picker and the header |
| `maxItems(int $max)` | the most blocks of the kind in one field (1 or more; less is an `InvalidArgumentException`) |

- **Stores** `list<array{type: string, data: array}>` (Filament's shape), each block's values through its kind's
  fields' `toStorage()` (rich text cleaned for that field's buttons). The form gives every block and every row of a
  block's repeater a `_key`, never stored.
- **A block's fields**: what a row holds (rich text included), plus plain `Repeater`s, whose rows hold what a row holds
  and no list of their own. Never a `Builder` (no builder in a builder), `MenuItems`, `Placeholder`, a relationship
  field, `shared()` or `translatable()`, nor what `Field::problemInRow()` names. A field may be named `type` (the
  values sit under `data`); `_key` is reserved.
- **A block of an unknown kind** (its kind removed or renamed in code) is kept: the form carries it as stored, Save
  writes it back untouched, it counts toward `maxItems()`, may be moved and removed (not duplicated), is drawn as a
  muted "Unknown block (<type>)" card, and is not validated, searched or walked for media or links. Only a block that
  came from storage is kept, and only as it was stored: `Form::fill()` (and a resource's edit or copy form) records
  the form's unknown items by their `_key` on the server (`HasRows::$keptRows`, `#[Locked]`, from
  `Form::keptRowsOf()`), and every save (`getState()`, a resource's and the profile's Save) first passes the state
  through `Form::withKeptRows()`: an unknown item whose key is recorded is written back from the server's copy (its
  `type` and `data` as stored, whatever the browser sent, in the place the editor moved it to), and any other item
  of an unknown kind (one the browser made up) is dropped. A page form has no record: what it filled the form with
  is its stored value. An item that is
  not an array or has no `type` is no block and is dropped when the form opens; a block whose `data` is not an array
  opens with empty values.
- **Validates** `array|list|min|max`, a rule that fails when a kind exceeds its `Block::maxItems()`
  (`hata::content.form.builder.too_many_of`, naming the kind by its label under the field's label key, `Builder::labelledUnder()`), and per block, by its kind, its `type` and each field's rules at
  `<attribute>.<index>.data.<name>` (a block's repeater's rows at `….data.<repeater>.<row>.<name>`): one
  `Rule::forEach()` on `<attribute>.*`, whose rules are built at the block's own path so a rule naming another value
  (a `Link`'s `exclude_unless`) names it in that block. Laravel compiles keyed nested rules only as an attribute's one
  rule, so `Field::rulesAt()` may give a `NestedRules` (`Form::rules()` keeps it as it is).
- **Places**: content types, block types, resources (a JSON column with an `array` cast) and Hata page forms; never
  shared, translatable or a theme setting. A `Link` in a block (or its rows) only in a content type's form. A new
  translation gets a copy of the blocks, its own.
- **Media and links** in blocks and their rows are recorded, cleaned (a deleted file empties that value only) and
  loaded as a row's are.
- **Search**: with `searchable()` (on a top-level `Builder` or `Repeater`; a sub-field may not declare it) the text of
  every block's and row's `TextInput`, `Textarea` and `RichEditor` values (`RowsField::searchText()`, rich text without
  its tags) goes into the record's search index: a content record's (`ContentType::searchableFields()`, rebuilt by
  `hata:content-reindex-search`), a `Searchable` resource model's (`ResourceForm::searchTexts()`, rebuilt by
  `hata:resources-reindex-search`). A block of an unknown kind is not searched.
- **The public side**: `@hataBuilder($record, 'content')` draws the blocks through the theme's views
  `builder/<field>/<type>.blade.php`, else `builder/<type>.blade.php` ([themes](themes.md), "Builder blocks in a
  theme").
- **The header** of a block: its icon, its kind's label and its first non-empty `TextInput`/`Textarea` value cut to a
  line ("Hero · Welcome"), else its first non-empty `RichEditor` value without its tags ("Text · Why us…"), or for a
  block with neither the rows of its list ("FAQ · 3 rows"; just "FAQ" when the list is empty).

The blocks' editor (picker, fold, drag or move, duplicate, remove, the nested rows): [content](content.md), "Fields" →
"Builder". Hata's own screens do not use it.

#### The row core

`RowsField` (abstract, a `Field`) holds what every list of a form shares. A subclass says which fields an item holds
(`fieldsOf(array $item): ?array`, null for an item of an unknown kind), where its values are (`dataOf()`,
`withData()`; a row is its own values, a block's are under `data`, `dataPathOf()`), what a new item is
(`emptyItem(?string $type)`), what may be added (`canAddItem()`), every field an item may hold (`schemaFields()`) and
the header (`itemHeader()`, given the list's label key) and where its items' labels are (`labelPathOf()`;
`subFieldLabel()`, `subFieldLabelKey()`, `attributeLabelsAt()`). On those it walks the values, one level into a list a sub-field holds: `toStorage()`,
`toForm()` (each item a new `_key`), `rulesAt()` (the list's rules and, for one set of fields, each sub-field's in
every item; a field with a set per kind overrides it), `holdsMedia()`/`mediaIds()`/`withoutMedia()`,
`pickerMediaIds()` (without rich text images) and `editorImageIds()` (only those), `holdsLinks()`/`links()`,
`searchText()`, `holdsRichText()`, `items()` (the value's array items, in order: anything else is skipped),
`cloneItem()`, `nestedKeys()` and `itemKeysAt()`. An item of an unknown kind is written back as it is stored and is
not validated, searched or walked for media or links; the form keeps only the ones it was filled with
(`Form::withKeptRows()`, above).

#### Reordering rows

Every list of a form drags the same way, on the shared drag core built from the menu editor's
([admin-extensions](admin-extensions.md), "Drag to reorder"; decision 114): a `Repeater`'s rows, a `Builder`'s
blocks and the rows of a list inside a block, a relationship `Repeater`'s rows. Filament's name: `reorderable()`, on by
default for all of them (`RowsField::$isReorderable`, `HasManyRepeater::$isReorderable`); Filament's
`reorderableWithDragAndDrop()` and `reorderableWithButtons()` are not split out: one switch draws both.

- **The handle.** Only a press on the row's handle (at the start of its header) starts a drag, so a row full of inputs and
  editors stays usable; the pointer has to travel 5 px first. The row is lifted out of the list, a copy of its header
  follows the pointer (its heading only, the same text as the folded header: "Row 2 · Roofs", "Hero · Welcome", or
  for a relationship row its first field's value; never a copy of its editors) and a dashed place of the row's height
  shows where it lands. Near the window's edge the page scrolls; Escape puts it back. Right to left works.
- **The keyboard and screen readers.** The focused handle moves its row too: Enter or Space takes the row up (what a
  screen reader's browse mode sends; the first arrow does too, and moves it), the arrows move a thin marked place where
  it would land, Enter or Space drops it there (the same action as a drag), Escape or leaving the handle puts it back; the focus returns to the row's handle once the list is drawn again. The handle says
  what it is (`aria-roledescription`, "movable item") and how (`aria-describedby`, the list's instructions), and the
  list's live region (`role="status"`) says each step: "Moving “Roofs”. Position 3 of 5.", "Moved to position 3 of
  5.", "Move cancelled." ([admin-extensions](admin-extensions.md), "Drag to reorder").
- **The move is the server's.** The browser never reorders the rows: the drop mounts the same action the up and down
  buttons mount, the list field's `reorder` row action (`mountAction('reorder', {item, position}, {placement: 'field',
  form: 'data', path})`; a plain list or a builder by the list's path, also inside a block: `content.2.items`; a
  relationship `Repeater` by its field's name), the rows between shifting by one. A drag of a `Repeater` or `Builder`
  sends the row's key (`_key`, the row's `data-id`) as `item`, so the row it names moves even when another action moved
  it since the list was drawn; a relationship `Repeater`'s rows are named by their index (a new row has no id). Until
  the server answers a drop, the list starts no new drag (`sortSent()`), and a drop on a list that Livewire redrew
  during the drag is dropped. Nothing is stored before Save.
- **Refused.** `reorderable(false)` draws no handle and no up and down buttons, and hides its `reorder` action: a
  forged call is a 403 (as Filament refuses the action); a read-only form, a disabled or hidden field, or an item the
  list does not hold is a 404; a place outside the list or the same place changes nothing. A list of a single row draws neither and loads
  no drag; it is keyed by whether it reorders, so adding a second row draws it anew, draggable. Each list decides for itself: a block's list may move while the
  builder does not, and the reverse.
- **Cost.** No query: the move is a change of the page's state. The script is a lazy chunk (`sortable-core.js`),
  imported by the first reorderable list on the page; a page without one never loads it.

#### A relationship `Repeater`: rows

`Repeater::make('specs')->relationship()->schema([...])` edits the rows of the model's `hasMany` relation `specs`
inside the parent's form (`relationship('specs')` names the relation when the field is named otherwise), saved with the
parent in one transaction. It returns the internal `Relationships\HasManyRepeater`, carrying what was set before it.

| Method | Meaning |
|---|---|
| `schema(array $fields)` | the row fields: `TextInput`, `Textarea`, `DatePicker`, `Toggle`, `Select` (not a relationship one) and `ColorPicker` (`HasManyRepeater::SUB_FIELDS`), and a site's own kind of field (a line of its own); none named `id` or like the order column. A `TextInput` may be `unique()` here (v0.41.0): checked over the related table ([resources](resources.md)) |
| `orderColumn(string $column = 'sort')` | the child's column that keeps the rows' order; a drag rewrites it |
| `reorderable(bool $condition = true)` | the rows change places by a drag or up and down (on by default); `false` draws neither and hides the `reorder` row action (a forged call is a 403) |
| `minItems(int $rows)` | the fewest rows (none unless set; may be given before `relationship()`; v0.42.0) |
| `maxItems(int $rows)` | the most rows (100 unless set, or the value given before `relationship()`) |
| `sharedByTranslations(bool $condition = true)` | after `relationship()`: the rows belong to the group of translations, one set for every language ([resources](resources.md), "Rows shared by the translations") |

Related records that have a form of their own (a resource) are listed under the parent by a relation manager, not by a
field ([resources](resources.md), "Relation managers"; `asList()` was removed in v0.28.0).

- **Validates** at most `maxItems` rows, each row's `id` a child of the record, and each row field's rules
  (`children.specs.*.value`).
- Removing a row deletes it with a query: the child model's events do not run.

Details: [resources](resources.md), "A relationship `Repeater`: rows" and "… a list".

### Terms

`Hata\Forms\Components\Terms::make($taxonomy)`, named `terms_<taxonomy>`: the terms of one taxonomy a content record is
filed under. Only a content type's form takes it (`ContentType::form()` adds one per taxonomy of the type; it is
hidden while the taxonomy is off). A tree taxonomy is a list of checkboxes indented by depth (at most
`Terms::OPTIONS_LIMIT`, 300, plus any chosen term beyond that); a flat one shows the chosen terms as chips with an input
that filters the existing ones as you type, and Enter on a name that matches none adds it as a new term (at most
`Terms::MAX_NEW`, 20), made on Save for a user with the taxonomy's `create`. State: `['ids' => list<string>, 'new' =>
list<string>]`; the ids must be live terms of the taxonomy in the record's language (`content.entry.terms_invalid`).
It is no attribute: `SaveRecord` syncs it through the `terms` relation after the record, inside the save's transaction,
as a relationship `CheckboxList`. A new translation and a language move map the terms to their translations in the
new language. One query for the options per taxonomy, in the form's language.

### Placeholder

Information among the fields, with no input and no value: a notice, a hint, figures about the record. (Decision 92
called it `Info`; decision 94 gave it Filament's name.)

| Method | Meaning |
|---|---|
| `content(string\|Htmlable\|Closure $content)` | a translation key or a plain string (escaped), an `HtmlString` (printed as it is), or a `Closure(?Model $record, ?FormContext $context)` returning either, called when the form draws |
| `blade(string $view)` | a Blade view drawn in its place, given `$record` (null on a create form) and `$context` (the form's `FormContext`). Not Filament's `view()`: every field's `view()` already names its input view |
| `label(string $key)` | its heading (on a resource's form also the site's `hata_resources.<key>.fields.<name>` line when it exists) |

- **Holds no value** (`holdsValue()` false): it is never validated, stored, searched, shared or copied to a
  translation. `required()`, `rules()`, `shared()`, `searchable()` and `translatable()` throw.
- One with neither `content()` nor `blade()` is refused when its type or resource registers.
- **Places**: resource (in a section too) and content type. Not in a row, not a theme setting.
- A closure or view should read what the record already holds: a query it makes runs on every render.

```php
Placeholder::make('stock_note')->content(fn (?Model $record) => $record === null
    ? 'hata_resources.equipment.hints.new'
    : new HtmlString(e("{$record->stock} in stock")));

Placeholder::make('history')->blade('admin.info.history');
```

Information in a card of its own beside the fields is an information card (`FormCard::info()`,
[admin-extensions](admin-extensions.md), "Form cards").

## Layout

### Resources

A resource's form has two columns. The main column draws the form cards of the area `top`, then the fields and
sections in the order `form()` lists them, then the cards of the area `main`. The side column, drawn only when it holds something, has the fields and sections sent there with
`aside()`, the cards of the area `side-top` (drawn first, right after the Publication card, as a block's Placement),
the cards of the area `side`, and Delete ([resources](resources.md), "The form"). A section sent `inModal()` (v0.32.0)
leaves both columns: `Form::layout()` puts it in a third bucket, `modal` (`Form::groups('modal')`,
`InteractsWithForm::formGroups('modal')`), and the page header opens it in a flyout ("A section in a dialog" below).

**`Section::make(string $labelKey)`** groups fields in a card with a heading (a translation key or a plain string).

| Method | Meaning |
|---|---|
| `schema(array $fields)` | the section's fields; anything that is not a `Field` (another section) throws |
| `description(?string $key)` | a line under the card's heading (Filament's name): a translation key or a plain string |
| `aside()` | the card goes to the side column |
| `columns(int\|array $columns)` | a grid of the fields (Filament's name): a number of columns from the `lg` breakpoint up, one below it (a phone stacks them), or a number per breakpoint (`['default' => 1, 'md' => 2]`, breakpoints `default`, `sm`, `md`, `lg`, `xl`, `2xl`, 1 to 12; anything else throws). Without it the fields stack as before |
| `collapsible(bool $on = true)` | the heading becomes a button (`aria-expanded`, a chevron) that folds the card in the browser (Alpine and its collapse plugin, no request; the fields stay in the page, so their values and the leave-page warning stay) (Filament's name) |
| `collapsed(bool $on = true)` | starts the card folded; makes it collapsible (Filament's name) |
| `icon(?string $icon)` | a Flux icon (micro) before the heading, and on the header button of an `inModal()` section (Filament's name; v0.32.0) |
| `inModal(bool $on = true)` | takes the card out of the form's flow: the page header offers it (a button before Save, labelled with its heading and icon) and opens it in a flyout drawn inside the form (v0.32.0, a page's v0.32.1; "A section in a dialog" below) |
| `inMenu(bool $on = true)` | where the page header offers an `inModal()` card: `inMenu()` always as an item of the header's "⋮" menu, `inMenu(false)` always as a button; not called, a button from `sm` up and an item of "⋮" on a phone. Calling it implies `inModal()` (v0.32.0) |
| `persistCollapsed(bool $on = true)` | keeps the open or folded state in `localStorage` under `hata.collapsed.<form target>.section.<heading key>@<place>` (the form's `FormContext::$target`: `resources.<key>`, `content.<type>`, `pages.<key>`, …, and the section's place in the form; `InteractsWithForm::collapseStoreKey()`); makes it collapsible (Filament's name). The key is per form, not per record or panel: an editor's preference, the same on every record of the form |

The kept state is applied before the page is painted by an inline script at the end of the layout
(`partials/collapsed-cards-script`), so it never flashes the server's default, and by Alpine when it starts. A
collapsible card opens when a validation error of one of its fields (`data.<name>`, nested keys too) appears: a small
marker keyed by the card's error keys and the component's count of failed validations (`InteractsWithForm::$formErrorRound`,
locked, bumped by Livewire's exception hook and where a page adds caught errors itself), drawn only then, sets it open;
the card keeps its `wire:key`, so once the error is fixed it stays as the user left it, and a save that fails again,
even with the same error, opens a card the user folded over it. The heading is an `h2` holding the button (the accordion pattern): the whole
heading row, a chevron at its end that follows `aria-expanded`, a "Collapse"/"Expand" tooltip and screen-reader text.
A section that does not fold is drawn by the same component, so `collapsible()` changes nothing but the fold. Every form on the shared core takes them
(resources, content types, Hata pages, theme settings, a relation manager's dialog); the card is drawn by
`<x-hata::admin.collapsible-card>` (heading, icon, description, an `aside` slot at the heading's end), which the
resource form's side cards and the form cards with a heading use too ([resources](resources.md), "The form"). No query,
no request; the state is the browser's alone.

A field in such a grid takes one column, or what its **`columnSpan(int|string|array $span)`** says (Filament's name):
a number from `lg` up, `'full'` for the whole row at every width, or a value per breakpoint (`['md' => 2, 'xl' => 1]`).
A resource's, a content type's and a page's field only (a theme setting and a repeater's row refuse it). The classes are
whole Tailwind names kept in Hata's build (`resources/css/app.css`), so any count from 1 to 12 works; no cost.

```php
Section::make('SMTP')->columns(6)->schema([
    TextInput::make('mail_host')->columnSpan(3),
    TextInput::make('mail_port')->columnSpan(1),
    Select::make('mail_scheme')->options([...])->columnSpan(2),
    TextInput::make('mail_username')->columnSpan(3),
    TextInput::make('mail_password')->password()->columnSpan(3),
]),
```

A section only arranges the form: its fields are the resource's fields as if they were listed one by one (names,
rules, values). A field's own `aside()` inside a section is ignored. A section that held only related lists is
dropped.

```php
Section::make('hata_resources.equipment.sections.details')->schema([
    TextInput::make('serial'),
    DatePicker::make('bought_on'),
]),
Section::make('hata_resources.equipment.sections.status')->schema([Toggle::make('active')])->aside(),
```

### Tabs

**`Tabs::make(?string $label = null)->tabs([Tab::make('Prices')->schema([...]), ...])`** (Filament's names) splits a
resource's or a Hata page's form into tabs. Like a section, tabs only arrange the form: their fields are the form's
fields as if they were listed one by one (names unique across the whole form, one `data` state, one `rules()`, one
Save). A `Tabs` sits in the form's top level (main column) or inside a `Tab`; a `Tab` holds fields, sections and further
`Tabs`. A section holds no tabs. A content type's `fields()` may hold them too ([content](content.md), "Layout of a
type's fields"); a `Tab` outside `Tabs` is refused when the type registers ("The content type [notes] holds fields,
sections and tabs only, not [Hata\Forms\Components\Tab].").

| `Tabs` method | Meaning |
|---|---|
| `tabs(array $tabs)` | the tabs; anything that is not a `Tab` throws ("The tabs [label] hold Tab components only."), and so do two tabs with the same `id()` ("The tabs [label] hold two tabs with the id [prices].") |
| `vertical(bool $condition = true)` | the bar as a list on the left (from `md` up; a scrolling row on a phone) |
| `activeTab(int $tab)` | the tab open on load, counted from 1 (default 1; below 1 throws; above the number of tabs drawn, the first opens) |
| `persistTabInQueryString(?string $key = null)` | keeps the open tab in the address, `?<key>=<tab id>` (key `tab` by default); two `Tabs` of one form (nested ones too) persisting under one key would overwrite each other in the address, so building the form throws ("A page form holds two tabs that keep the open tab under the query string key [tab] (the tabs [Outer] and [Inner]). Give one of them another key: …") |
| `contained(bool $condition = true)` | the tabs in a card of their own (the default) or bare |
| `aside()` | refused: the side column is too narrow for tabs |

| `Tab` method | Meaning |
|---|---|
| `make(string $label)` | a translation key or a plain string |
| `schema(array $components)` | fields, sections and `Tabs`; anything else, or a component sent `aside()`, throws |
| `icon(?string $icon)` | a Heroicon before the label |
| `badge(string\|int\|Closure\|null $badge)` | a badge after the label (a closure, e.g. a count, is read when the tab is drawn) |
| `badgeColor(string $color)` | one of Flux's badge colors (`zinc` by default; another throws) |
| `id(string $id)` | the tab's id in the address and in the tab paths; a slug (`seo-meta`), else it throws |

A tab's id (`Tabs::ids()`) is its `id()`, else the slug of its label, else its place counted from 1 when the slug is
empty or another tab already has it (an earlier one, or any one by its `id()`) (`Prices`, `Prices`, `—` → `prices`,
`2`, `3`). The slug is taken from the label as translated in the current interface language, so the same tab has
another id in another language; on a multilingual admin give each tab an explicit `id()` when the tabs use
`persistTabInQueryString()`, or a shared link opens the first tab for a user of another language. `Form::tabPaths()` maps each
field inside tabs to the ids of the tabs it sits in, outer to inner (`['price' => ['prices']]`); the admin uses it to
mark and open the tab of a field with an error. When the form does not keep a field (a resource's related list), it
is dropped from its tab, a tab left empty is dropped, and a `Tabs` left with no tab is dropped (as a section is); a kept
tab keeps its id. `Form::groups()` gives each `Tabs` as a group of its own (`container`, with all its fields in
`fields`); `Schema::groups()` does the same for a tab's components.

**Drawing.** `partials/admin/forms/fields` draws a `Tabs` group through its view, `partials/admin/forms/tabs`: the tab
bar and one panel per tab (`Tab::view()`, `partials/admin/forms/tab`), each drawing its fields, sections and further
tabs through `forms/fields` again. The bar is
`<x-hata::admin.tabs>`, the one tab bar of the admin (Flux free has no tabs): a scrolling row with an underline on the
current item (Flux's navbar look) or, `vertical()`, a side list from `md` up (Flux's navlist look) with the same row
below `md`. Its props: `items` (a list of `['id', 'label', 'icon'?, 'badge'?, 'badgeColor'?, 'href'?, 'current'?,
'errors'?]`; an item with `href` is a link with `wire:navigate`, one without a button that sets the caller's Alpine
state, `model`, `open` by default), `vertical`, `label` (the bar's aria-label; a form's `Tabs` label, else "Form
sections"), `sideWidth` (the side list's width class from `md` up, `md:w-52` by default; the user settings pass
`md:w-full` to fill their 220px column) and `name` (test ids: the bar `<name>s`, an item `<name>-<id>`; under a side list the row is `<name>s-row`,
its items without ids). `contained()` (the default) frames the bar and the panels in one card, the fields between
sections sharing the frame and a section inside drawn with a plain border; `contained(false)` draws the bar and the
panels bare, each section and group of fields in its own card as elsewhere. In the HTML: `data-test="form-tabs-<first
id>"` on a `Tabs`, `data-test="form-tab-<id>"` and `data-tab-errors="<n>"` on a bar item, `data-tab-panel="<id>"` on a
panel.

**Switching** is the Alpine component `formTabs({ ids, active, queryKey })` (`resources/js/form-tabs.js`), no request:
every panel is in the DOM (`x-show`, so `wire:model` keeps every value for the one Save). On the page's first render
the server opens the tab the address names (`?<queryKey>=<id>`, when the tabs persist it and the id is known), else
the active one, so nothing flashes before Alpine starts; in the browser a switch is written back with
`history.replaceState`. An unknown id opens the active tab. From then on the open tab is the browser's alone (Alpine
state on the tabs' root, which keeps its `wire:key` and config): on a Livewire update (a failed save, a repeater row
added, a media pick) the server draws no panel hidden and no item current, and the morph clones the Alpine state into
the new markup, so the open tab, and only it, stays shown and current. An update request's query string is not the
page's, so the server does not read it then.

**Errors.** After a failed save `Form::tabErrors(MessageBag)` counts the error keys of each tab's fields (a repeater
row's `data.rows.0.city` counts for `rows`), keyed by the tab path joined with `.` (`['y' => 1, 'y.z' => 1]`: a nested
tab's errors count into its outer tab). Each tab with errors shows a red mark with the count (read out as "1 error"),
and on `record-form-invalid` every `Tabs` opens its first marked tab (outer, then the nested ones inside it), before
`adminForm` scrolls to the first error it can see.

```php
Tabs::make()->tabs([
    Tab::make('hata_resources.products.tabs.main')->schema([TextInput::make('name'), RichEditor::make('description')]),
    Tab::make('hata_resources.products.tabs.prices')->icon('banknotes')->schema([
        Section::make('hata_resources.products.sections.retail')->schema([TextInput::make('price')->numeric()]),
    ]),
])->persistTabInQueryString(),
```

#### A section in a dialog (v0.32.0)

`Section::make(...)->inModal()` takes a card the editor rarely needs out of sight (the owner's reason for the side
cards in a dialog, decision 124). The page header offers it before Save, in the order `form()` lists the sections
(each flyout named `section-<n>`, `<n>` its place among the form's `inModal()` sections, shown or not, so a section
hidden for one record or user moves no other's name or `wire:key`),
after Hata's own side cards in a dialog ([resources](resources.md), "Side cards in a dialog"); the flyout is the same
Flux slide-over as theirs, wider (40rem), drawn **inside `<form id="record-form">`**, so its fields are form state:
the form's Save saves them (one save path, the same rules and hooks; Ctrl/Cmd+S too while it is open, as it is marked
`data-record-side`, which no other dialog is: a field's search dialog or a media picker open over the form blocks
it), the flyout's "Done" only closes it, and closing keeps what was typed. It works the same on a content type's form. A save refused with an error of its fields (`data.<name>`, or a relationship `Repeater`'s
`children.<name>`) opens the flyout again, and `scrollToError()` reaches the field in it. In the flyout the card never
folds (`collapsible()` is ignored there), and on a read-only form or a trashed record its fields are disabled as anywhere in the form; `aside()` with `inModal()` leaves the side column too. A collapsible section
holding a relationship `Repeater` now also opens on that repeater's error (`children.<name>`). Cost: none; opening
and closing are Alpine and Flux, no request, and the card is rendered as it was, only elsewhere.

```php
Section::make('hata_resources.equipment.sections.purchase')->icon('banknotes')->inModal()->schema([...]),
Section::make('hata_resources.equipment.sections.internal')->inMenu()->schema([...]),  // always an item of "⋮"
```

**On a Hata page** (v0.32.1) it works the same, inside `<form id="page-form">`: the shared page header
(`<x-hata::admin.page-header>`) itself offers the sections of the page's form, before the slot's actions, so a page
with a view of its own needs no call; a view without that header has nothing to open them from. Both forms read one
list, `InteractsWithForm::sectionDialogs()`, and share the partials `forms/section-dialog-buttons`,
`section-dialog-items` and `section-dialogs`.

**Refusals** (`InvalidArgumentException`, naming the section): only a resource's, a content type's or a page's form has
a header to open a dialog from, so `Form::make()` refuses an `inModal()` section in every other
place: theme settings, a relation manager's own form and its pivot form, an action's form, a
dashboard's filters form. `Tab::schema()` refuses one inside a tab (only a section at the top of the form opens in a
dialog). A related resource whose form has an `inModal()` section is edited on its own pages from a relation manager,
not in a slide-over (`RelationManagerMode::needsPages()`, [resources](resources.md), "Modes").

### Containers (the seam)

`Section`, `Tabs` and `Tab` are containers: they implement `Hata\Forms\Components\Contracts\Container`
(`children()`: the fields and containers held, a `Tabs`' its `Tab`s; `isAside()`; `view()`: the Blade view that draws
it; `withChildren(array)`: a copy holding some of its children, for narrowing and renaming). The form core reaches a
container only through that contract and the one walker, `Hata\Forms\Schema` (in memory, no query): `fields()` (every
field, nested ones too, in order), `containers()`, `groups()` (the cards of a column: each container one group
`['container' => …, 'fields' => …]`, the fields between containers one group with `container` null), `tabPaths()`,
`narrow()` (what a form keeps when it leaves fields out: a container left empty is dropped), `map()` (every field
replaced, the containers rebuilt around them) and `components()` (refuses what is neither a field nor a container, and
a `Tab` outside `Tabs`). `Form`, `Tab`, `SettingsPage`, `ContentType` and `ContentTypes` read a form's tree only through
it, so a later `Grid`, `Fieldset` or `Split` is a class and a view, with no change to the form core (a test-only grid,
`tests/fixtures/Forms/TestGrid.php`, proves it: it renders, validates, saves and honours a child's `visibleJs()`).

`partials/admin/forms/fields` draws each container group with `@include($container->view(), ['container' => …,
'index' => …])`; the view also sees what `forms/fields` holds (`$form`, `$record`, `$context`, `$keyPrefix`, `$path`,
`$bare`, `$card`, …). It draws a field with `partials/admin/forms/field` (`['field' => $field]`: the wrapper, its
`columnSpan()`, `visibleJs()` and `afterStateUpdatedJs()`, a `translatable()` field's language tabs; a `hidden()` field
is left out) and a list of components with `forms/fields` (`['groups' => Schema::groups($children)]`). The rules that
are rules, not structure, stay where they were: a `Section` holds fields only, `Tabs` are never `aside()`, a `Tab`
holds nothing sent `aside()`, a field's `aside()` inside a container is ignored.

### Pages

As resources: a Hata page's form has the main column with its fields and sections in the order `form()` lists them,
and the side column, drawn only when it holds something, with the fields and sections sent there with `aside()`
(a section sent `inModal()` opens from the page header, above). A
`Section` is a card with its heading; the fields between sections share a card. There are no form cards, related
lists or Delete. The header's Save and the sticky bar's submit the form ([hata-pages](hata-pages.md), "A page with a
form").

### Content types

A content type's form is a resource form built by `ContentType::form()` ([content](content.md), "Admin"): its fields
keep their declared order and are split into two sections. The fields that are not shared go into "Details" in the
main column (named `fields.<name>`, stored in the `fields` JSON column); the `shared()` ones go into "For all
languages" in the side column (`shared.<name>`). A section per taxonomy holds its `Terms` field. `aside()`, `Section` and `Tabs` are not used there; a type adds cards of its own
through `Hata::formCards()` ([admin-extensions](admin-extensions.md)).

### Theme settings

The shared form (`ThemeSettings::form()`, place `FormPlace::ThemeSettings`, drawn and saved through
`InteractsWithForm`): one card with the fields in order, or one vertical `Tabs` with a `Tab` per manifest tab, all
saved by one Save ([themes](themes.md), "The settings page"). A `translatable()` field is drawn once per content
language. Labels and `Select` option labels are the theme's (`labelsUsing()`, `optionLabelsUsing()`).

### A value per language

`translatable()` means the same wherever it applies (a theme's settings, a Hata page's form): the field's value is
the map `locale => value` over the site's content languages, and the form core (`Hata\Forms\Form`, the shared
`partials/admin/forms/fields`) does the rest. It draws one input per content language, the default one first, each
bound to `data.<name>.<locale>` and drawn in that language (`$locale`, a rich text editor's). With several languages
the inputs share one label and a row of language tabs beside it (the languages' own names, or, with more than three
languages, their address prefixes in capitals, UA, PL, EN, the name on hover; Alpine, no request), one
input shown at a time, each keeping "<label> · <language>" (`hata::forms.in_language`) as its accessible name; the
tab of a language whose value failed validation carries a red dot and the first such tab opens on the reload
(`data-test="field-<name>-languages"`, `field-<name>-tab-<locale>`, `field-<name>-tab-error-<locale>`), with the message under the
input (`fields/bare-error`: Flux draws none under a control without a label and a hint, `label(false)` included). With one
language it is the plain field with its plain label. `rules()` gives the field's rules per
language, `required` in the default language only (the others fall back to it), named "<label> (<language>)"
(`hata::forms.in_language_attribute`) in the messages. `stateFor()` gives every content language a value: the stored
map's; with nothing stored for the field (or a stored value that is not a map) the default language takes the field's
`default()` and the others stay empty, as they fall back to it; a language the stored map lacks (added since) stays
empty too, so a save never stores the default as that language's own value; `dehydrate()` keeps the map,
each language's value through `toStorage()` and a language the site does not have dropped. The media pickers' files,
the editors' images and `recordMediaUsages()` read every language's value. The languages are read once per request
(`ContentLocales`); a form without a `translatable()` field does no more than before. A field inside a `Tab` works the
same. A page narrows the languages of its form with `Form::languagesUsing(fn () => app(ContentLocales::class)->active())`
(overriding `makeForm()`; Site settings → General does, for the site's descriptions): the form then draws, validates,
fills and gives back those languages only, and a value of another language is the page's to keep.

## Validation

A field's rules are, in order: `required` or `nullable`, the kind's own rules, then those added with `rules()`
(`Field::validationRules()`); a field holding rows adds its rows' rules (`Field::rulesAt()`). A resource's form
collects them in `Hata\Forms\Form::rules()`, keyed `data.<name>` for every field that holds a value (a `Placeholder`
has none), and `Form::validateState()` validates a state with the fields' labels and gives its stored values. On top
of that a resource adds `unique()`'s rule, a relationship `Select`'s `exists` check and the rows' id checks
(`ResourceForm::rules()`).

| Place | Keys | Where errors show |
|---|---|---|
| Resource | `data.<name>`, rows `children.<relation>.*.<field>` | under each field, named by its label (`ResourceForm::attributeLabels()`); validated again by `SaveRecord` on the server (`ResourceForm` refuses `validateState()`, which would leave its rows out) |
| Page | `data.<name>`, rows `data.<name>.*.<field>`, blocks `data.<name>.<n>.data.<field>`, a `translatable()` field's `data.<name>.<locale>` | under each field, named by its label ("Slogan (English)" for one language of a `translatable()` field); the first error is scrolled into view (`record-form-invalid`); validated by `getState()` in the page's `save()` |
| Content type | the resource form's: `data.<column>`, `data.fields.<name>`, `data.shared.<name>`, rows `data.fields.<name>.<n>.<field>`, blocks `data.fields.<name>.<n>.data.<field>`, terms `data.terms_<taxonomy>` | under each field; the first error is scrolled into view (`record-form-invalid`); validated by `SaveRecord` |
| Theme settings | `data.<name>`, `data.<name>.<locale>` | under each field, the tabs holding one marked; a required translatable field is required in the default language only; validated by `getState()` in the page's `save()` |

Nothing is stored when any rule fails. A rule object or closure in `rules()` is checked like any Laravel rule:

```php
TextInput::make('vat')->rules([
    'size:10',
    function (string $attribute, mixed $value, Closure $fail): void {
        if (! str_starts_with((string) $value, 'UA')) {
            $fail('hata_resources.clients.vat_invalid')->translate();
        }
    },
]);
```

## Making a field of your own

A site or module may write its own field kind: a class extending `Field` with its own input view. It works in a
resource's and a content type's form, and in theme settings unless it says otherwise.

```php
namespace App\Hata\Fields;

use Hata\Forms\Components\Field;

class Rating extends Field
{
    protected function typeRules(): array
    {
        return ['integer', 'between:1,5'];
    }

    public function toStorage(mixed $formValue): mixed
    {
        return is_numeric($formValue) ? (int) $formValue : null;
    }

    public function toForm(mixed $stored): mixed
    {
        return is_int($stored) ? $stored : null;
    }

    public function view(): string
    {
        return 'admin.fields.rating';   // a name with a dot or a namespace is the site's or a module's view
    }
}
```

`view()` naming a view with a dot or a namespace (`admin.fields.rating`, `shop::fields.price`) draws that view; any
other name is one of Hata's partials under `hata::partials.admin.content.fields` (`viewName()`). The view gets
`$field`, `$model` (the Livewire property to bind with `wire:model`), `$readOnly`, `$images`, `$locale`, `$record`
(null on a create form) and `$context` (the form's `FormContext`); the shared form adds `$fieldLabel` and `$optionLabel`
(a closure for a `Select`'s option labels, null unless the form sets `optionLabelsUsing()`, as a theme's settings do). Print the label as `$fieldLabel ?? $field->labelText()` and the error
with `<flux:error :name="$model" />`.

What a field kind may override:

| Method | Default | Meaning |
|---|---|---|
| `typeRules(): array` (protected) | `[]` | the kind's own rules, between `required`/`nullable` and the added ones |
| `validationRules(): array` | as above | the whole rule list (`Toggle` overrides it to drop `required`) |
| `rulesAt(string $attribute): array` | `[$attribute => validationRules()]` | rules keyed by attribute, for a value holding rows |
| `toStorage(mixed $formValue): mixed` | as given | the value to store |
| `toForm(mixed $stored): mixed` | as stored | the value the form binds |
| `searchText(mixed $stored): string` | text and numbers as they are | what the value adds to the search index |
| `holdsValue(): bool` | true | false for a field only drawn (`Placeholder`) |
| `canBeShared(): bool` | true | false when the value belongs to each translation |
| `canSitIn(RowPlace $place): bool` | true | false when it may not be a sub-field of a list's items at the place (`Row`: a repeater's row; `Block`: a builder's block; `BlockRow`: a row of a repeater in a block) |
| `problemInRow(RowPlace $place = RowPlace::Row): ?string` | the row rules | what is wrong with it as a sub-field at the place, naming a row or a block |
| `usableInThemeSettings(): bool` | true | false when the settings page cannot edit it |
| `onlyInResources(): bool` | false | true for a field that reads a resource's model |
| `holdsMedia()`, `mediaIds($stored)`, `withoutMedia($stored, $id)` | none | for a value referring to media files: usages are recorded and a deleted file is taken out |
| `holdsLinks()`, `links($value)` | none | for a value holding links (`links()` returns its `MenuLink`s): the form mounts the record picker and loads the titles, the public side resolves them in one batch (a resource refuses such a field) |

Limits: the constructor is final (`make()` is the way in); the field cannot add Livewire actions to the page (row and
tree actions exist only for the lists, `RowsField`, and `MenuItems`), so its view works with `wire:model` and Alpine; a theme setting
of an unknown kind holding an array is read as "not stored" (`ThemeSettings` only knows the shapes of Hata's kinds),
so a kind storing an array should return false from `usableInThemeSettings()`.

## Not yet in Hata

The Filament form fields Hata does not have. "Planned" means the owner has approved them for a coming release; the
details are not fixed yet.

| Filament | Hata today |
|---|---|
| `TextInput` | `TextInput` (with `numeric()`/`integer()`, `email()`, `url()`) |
| `Textarea`, `Toggle`, `Select`, `DatePicker`, `ColorPicker`, `RichEditor`, `Repeater`, `Section` (with `description()`), `Placeholder` | the same names |
| `FileUpload` | `MediaFile` (one file) and `Gallery` (images): files are chosen from, or uploaded into, the media library; no upload straight into a column |
| `Select::multiple()` | planned |
| `Checkbox` | `Toggle`; planned |
| `CheckboxList` | the same name (fixed options, or `relationship()` on a `belongsToMany`) |
| `Radio` | the same name (a `Select` underneath; with Hata's `cards()`, `swatches()` and `optionPreview('view')`, a Blade view with the option's `$value` drawn at the top of each card) |
| `ToggleButtons` | `Radio::cards()` |
| `TagsInput` | planned (a content type files records under terms through a taxonomy) |
| `KeyValue` | a `Repeater` with two `TextInput`s; planned |
| `DateTimePicker`, `TimePicker` | planned; no date-time field today ([resources](resources.md), "Known limits") |
| `Hidden` | planned |
| `MarkdownEditor` | `RichEditor` (with its HTML mode) |
| `Builder`, `Builder\Block` | the same names (`collapsible()` on by default; `reorderable()` drags and moves with buttons; no `blockPreviews()`, `blockPickerColumns()`, `addBetweenAction()` or per-block `columns()`) |
| `Repeater::minItems()`, `maxItems()`, `collapsible()`, `collapsed()`, `cloneable()`, `itemLabel()` | the same names (`collapsible()` on by default); `reorderable()` (a drag and up and down together), no `reorderableWithDragAndDrop()`, `addActionLabel()` or `grid()` |
| `Hidden` | the same name |
| `Slider` | the same name (`range()`, `step()`; no `tooltips()` or `pips()`) |
| `CodeEditor` | not in Hata |
| `Tabs` | the same name (resources and Hata pages; not in a content type) |
| `Fieldset`, `Grid`, `Wizard` | `Section`, `Tabs` and `aside()` |
| `Select::relationship()` on `belongsToMany` (`multiple()`) | `CheckboxList::relationship()` |
| `TextInput::password()`, `revealable()`, `confirmed()`, `dehydrated()`, `dehydrateStateUsing()` | the same names |
| `hidden()`/`visible()` | the same names (a resource's and a page's field) |
| `visibleJs()`/`hiddenJs()` | the same names (a resource's and a page's field, and `Section`) |
| `Select::disableOptionWhen()` | the same name (with Hata's optional refusal message) |
| `Select::getSearchResultsUsing()`, `getOptionLabelUsing()` | the same names (a resource's and a page's field) |
| `Section::columns()`, `columnSpan()` | the same names (a resource's and a page's form) |
| `live()`, `afterStateUpdated()`, `afterStateHydrated()`, `beforeStateDehydrated()`, `Get`/`Set` | the same names (a resource's, a content type's and a page's field); `partiallyRenderAfterStateUpdated()`/`skipRenderAfterStateUpdated()` not in Hata |
| `prefix()`/`suffix()` | not in Hata; length and range limits go through `rules()` |
| `DatePicker::placeholder()` | not in Hata: the native date input shows no placeholder |

Hata's own, with no Filament counterpart: `MediaFile`, `Gallery`, `Link`, `MenuItems`, `shared()`, `translatable()`,
`aside()`, `Placeholder::blade()`, `Select::searchableInList()`,
`Textarea::recommendedLength()`, `Radio::cards()`/`swatches()`/`optionPreview()`, `Slider::rangeLabels()` and the automatic search of a long
`Select`.

## Cost per request

Declaring fields is code only: no query, no file read. What a form costs when it draws and saves:

- **Plain fields** (`TextInput`, `Textarea`, `Select` with options, `Radio`, `Slider`, `Toggle`, `DatePicker`, `ColorPicker`): none.
- **A repeater's rows, a builder's blocks**: code only; folding, adding, moving, duplicating or removing a row is one Livewire request,
  and a folded row draws no input (with `collapsed()`, a form of many rows with editors mounts none until one is
  opened). On the public side (`@hataBuilder`): no query for a record without the field or without blocks; else
  **one** for the files of all its blocks (none when no block holds one) and, only when a block holds a `Link`, one for
  the content records the links lead to and one per linked resource; never a query per block. `searchable()` adds
  nothing to the list's search (the text is in the record's one index column).
- **Media** (`MediaFile`, `Gallery`, media in a repeater's rows): every picker of the form reads its files through the
  request's `MediaLookup`, so all of them cost **one query** together (a slider's form opens in the same queries with
  one slide or five). The images inside `RichEditor` fields (a row's too) and the body: one query. On save, one query per media
  value that holds files (`MediaSelection`; in a repeater, per row) and the usages written (`MediaUsage::sync()`, as
  `SaveRecord` and a page's `recordMediaUsages()` run it: two queries per media field, the stale usages deleted and
  the kept ones read, and one insert per new file).
- **Links** (`Link`, `MenuItems`): the titles of every linked record: one query for the whole form's content records,
  and one per resource its `record` links name; on save the same, one query for every content link of the data and one
  per linked resource (`LinkTargets`). The record picker: one query per search while it is open.
- **A relationship `Select`**: one query per render (its choices; a dialog only the chosen record's name, none while
  empty), one per search in the dialog, one `exists` check on save.
- **A relationship `Repeater`**: one query for the rows when the form opens; on save one query for the children's
  ids the first time a row carries one, then the writes.
- **`unique()`**: one query on save (none for an empty value).
- **A `CheckboxList`** with fixed options: none (an options closure runs when the form draws and validates; with
  `disableOptionWhen()` the save reads the stored state from the record already loaded, or the page's kept fill);
  "Select all"/"Clear all" one request, reading the options once (one query for a relationship). A
  relationship one: one query per render (its options; with `getOptionLabelFromRecordUsing()` the records as models,
  still one), one for the edit form's stored keys (none when the record has the relation loaded), on save one for the
  options' validation, the `sync()`'s own (a read of the pivot, then one insert and one delete at most), and two more
  only with `disableOptionWhen()` (the options and the stored keys). Its closures (`disableOptionWhen()` per option,
  `descriptions()`) run once per render and save: keep them free of queries, or read once outside the closure.
- **`required()` / `dehydrated()` / `dehydrateStateUsing()` closures**: code; called when the rules are built and on
  save (each closure's parameters are read by reflection once per request).
- **`password()`, `confirmed()`**: none.
- **A `Select`'s dropdown search**: none (the options already in the page, filtered in the browser).
- **A `Select` that searches on the server**: one label lookup per render (`getOptionLabelUsing()`, for the chosen
  value only) and one when the form validates; one Livewire call per opening and per pause in typing, each running the
  search closure once (one query for a closure that reads records), no render.
- **`searchable()`** (a `Select`'s `searchableInList()`): nothing more on save (the index is written with the record) and one `LIKE` on one column in the
  list's search, whatever the number of searchable fields.
- **A `Placeholder`**: none, unless its closure or view makes one.
- **`default()`, `placeholder()`, `helperText()`, `disabled()`**: code only; a `default()` or `disabled()` closure runs
  each time the form fills or is checked (in the admin, a few times per request), so it should not query. A theme
  setting's `default()` closure also runs on the public side on every `theme('x')` read while nothing is stored, so a
  layout that reads the setting in a loop calls it each time: keep it a constant or cheap. A disabled media field's
  files are read with the pickers' (the same one query).
- **Refusals** (`problemIn()`): code only, when a resource or content type registers, a theme's manifest is read or a
  page's form is built.
- **`Tabs`**: code only; a form without tabs is laid out and drawn exactly as before. With tabs: no request to switch
  (Alpine), every tab's fields in the DOM, and the error counts read from the error bag while the form renders (code
  only).
- **A Hata page's form**: as a resource's for the fields above; building it is code only, and a page without a form
  pays nothing ([hata-pages](hata-pages.md), "Cost per request").
- **Theme settings** on a public page: none (`theme('x')` reads the settings already loaded, and a field's `default()`
  is code); a `RichEditor` setting costs one sanitizer pass per read.

## Known limits

- `hidden()`/`visible()` are decided when the form opens and saves, not as values change (they read the record and the operation, not the state; a field that shows with another one's value uses `visibleJs()`).
- `disabled()`, `disableOptionWhen()` and `hidden()`/`visible()` are for resources and page forms only, and not for a repeater's sub-fields.
- A theme setting with a `default()` that the user empties goes back to its default (an empty value is not stored).
- One level of rows: a repeater holds no repeater (a `Builder`'s block may hold one, whose rows hold no list).
- Rows move within their own list: a drag never carries a row into another list (another block's, the builder's).
- No date-time or time field; no multiple `Select` yet (a `CheckboxList` holds several; see "Not yet in Hata").
- A content record's form keeps Flux's own "Select all" for a `CheckboxList` (no server toggle there), which may tick a
  disabled option in the browser. A `Select`'s dropdown search filters
  the options already in the page; a relationship `Select` with more than 200 records keeps its search dialog.
- A field kind of one's own cannot add Livewire actions to the form's page.

## Tests

`tests/Feature/Forms` (`HiddenTest`, `RadioTest`, `SliderTest`, `VisibleJsTest`, `FormLayoutTest` for `Section::description()`, `columns()` and `columnSpan()`, `SectionInModalTest` for `Section::icon()`, `inModal()`, `inMenu()`, the `modal` layout, the refusals, the flyout reopening on an error and modal form cards, `SelectServerSearchTest` for `getSearchResultsUsing()`, `SelectDisabledOptionsTest`, `FormTest`, `RepeaterFieldTest`, `RowsFieldWalksTest`, `RowActionsByPathTest`, `RichTextInRowsTest`, `BuilderFieldTest`, `BuilderRowActionsTest`, `BuilderMediaTest`, `MenuItemsFieldTest`, `PlaceholderFieldTest`, `RichEditorButtonsTest`,
`GalleryFieldTest`, `FieldMethodsTest` for `default()`, `placeholder()` and `disabled()`, `CheckboxListTest` (fixed
options on a page, the relationship field on the fixture `Machine::tags()`: save, sync, the disabled-option guard, the
query count, `saveRelationshipsUsing()` and its refusal, forged requests against disabled options on a page form and
a resource's form, option groups and the bulk toggle, the size rule), `PasswordAndDehydrationTest` (`password()`, `confirmed()`,
`required()` per operation and as the views draw it, `dehydrated()` and `password()`'s default, `dehydrateStateUsing()`,
`unique()` on the stored form, a hook's `ProtectedActionException` on the form), `FieldPlacesTest` for the
refusals, `HelperTextTest` for the hint of every kind, `SearchableSelectTest` for the dropdown's search and
`searchableInList()`), the field kinds of a resource in `tests/Feature/Resources` (`ResourceFormCoreTest`: the resource
form on the shared core; `BuilderInResourceTest`: a builder in a JSON column, its labels), a page's form in `tests/Feature/Pages/PageFormTest.php` and `BuilderInPageTest.php` (fixtures
`tests/fixtures/Pages/CompanyPage.php` and `OwnViewFormPage.php`), of a content type in `tests/Feature/Content` (`BuilderInContentTypeTest`, fixture `LandingType`; `BuilderSearchTest`:
a searchable builder or repeater of a content type and of a resource), a builder's blocks on the public side in
`tests/Feature/PublicSite/BuilderPublicTest.php` (fixture views in `tests/fixtures/themes/blocks/builder`), of
theme settings in `tests/Feature/Themes` (`ThemeSettingsTest`: defaults and labels).
