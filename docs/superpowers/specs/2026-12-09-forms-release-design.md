# Forms release: design

Approved by the owner on 2026-12-09: forms on Hata pages over one shared form core, searchable selects, the fixes
found while writing `docs/specs/forms.md`, and three field methods (`default()`, `placeholder()`, `disabled()`). The
searchable-selects design written earlier the same day (approved "Так, згоден") is merged into this document
(section 7); its separate file is removed so the release has one design.

Release: **v0.11.0** (minor: `Select::searchable()` changes meaning, and some methods that were silently ignored now
refuse).

## 1. Intent

A site developer often needs an admin screen that edits something that is not a model's record: the company's
details, a module's options, the settings of an integration. Today a Hata page (`Hata\Pages\Page`) has no form; the
developer draws inputs by hand, and the screen looks and behaves unlike the rest of the admin (no cards, no ⌘S, no
leave warning, no media picker, no cleaned rich text). Filament answers this with `InteractsWithForms` on a page.
Hata should answer it the same way, with Hata's own fields, drawn in the admin's card look, behaving exactly like a
resource's form, because it *is* the resource's form logic.

The rule for every part (the owner's standing rule, 2026-12-09, with the addendum): "Take Filament's best solutions;
Filament is the starting point, not a ceiling." Every part below has a line **What Filament does**, ending in one of:

- **copy**: the same names, behaviour and edge cases;
- **deviate**: forced by performance first (no per-keystroke round trips unless opted in), Flux free only, or an
  existing Hata decision (named);
- **better**: Hata does something else, with the concrete gain for the site developer or the editor.

Where my knowledge of Filament 4 is not certain, the line says so instead of guessing.

## 2. Goals, non-goals, anti-goals

**Goals**

1. A Hata page declares `form(): array` with Hata's fields and `Section`s; Hata draws it in the admin's card look
   (main column, `aside()` side column, sections as cards), with Save in the header and in the sticky bar, ⌘S/Ctrl+S,
   the unsaved mark, the leave-without-saving dialog with "Save and go", scroll to the first error, the media picker
   and the rich editor: the same behaviour as a resource's form.
2. Filament's API shape: `$this->form->fill([...])`, `$this->form->getState()`, state under `data`. The site writes
   its own `mount()` and `save()`.
3. One form core, `Hata\Forms\Form` with the Livewire concern `Hata\Forms\Concerns\InteractsWithForm`, used by the
   resource form and the page form, so one behaviour lives in one place and the next release (actions with a modal
   form) reuses it.
4. Searchable selects (section 7).
5. Fixes: `helperText()` drawn for every field kind; the theme settings label reads the site's `hata_content.fields.*`;
   methods that do not apply where a field is declared refuse with a clear error, where Hata refuses mistakes today.
6. `default()`, `placeholder()`, `disabled()`, with Filament's names and meanings.
7. A demo page in `hata-demo` that shows a page form with every new piece.

**Non-goals (this release)**

- Several forms on one page (Filament's `getForms()`); the state path is always `data`.
- Relationship fields, `unique()`, `Link`/`MenuItems` and form cards (`Hata::formCards()`) on a page form.
- Moving the content type form (`EntryFormPage`) or the theme settings page onto the core (section 4.4).
- `hidden()`/`visible()`, `live()`, `columnSpan()`, `prefix()`/`suffix()`, `Select::multiple()`, a date-time field.
- A whole-form read-only mode for pages (a page has one permission, `view`); `disabled()` per field covers it.
- A `--form` option for `hata:page`.

**Anti-goals**

- No Livewire request per keystroke or per change: every field stays on deferred `wire:model` (performance first).
- No second copy of form logic: a page form that drifts from the resource form is the failure this release prevents.
- No Flux Pro (`flux:select variant="listbox"`, `flux:autocomplete`).
- No query added to a page or a form that does not use the new features.
- Not reading a page's `form()` when the page registers (it may query the database for options; registration runs on
  every admin request).

## 3. Approaches

**A. Shared core, resource form on it (approved).** Extract the field-list logic of `ResourceForm` and the Livewire
side of `ResourceFormPage` (state, layout, rules, labels, form ↔ stored values, media, rich text images, repeater rows,
leave/⌘S plumbing) into `Hata\Forms\Form` and `Hata\Forms\Concerns\InteractsWithForm`. `ResourceForm` becomes a
subclass that adds what only a model has (relationship fields, `unique()`, the search index, related lists, rows of a
`hasMany`). `ResourceFormPage` and `Page` both use the concern. The resource form's views are split into shared
partials that the page form draws too.

**B. A page form as a copy of the resource form's code (rejected).** Fastest to write, but two copies of rules,
media handling and the browser behaviour; the first fix to one would miss the other, and the next release (modal
forms) would make a third copy.

**C. Pages build a hidden "virtual resource" (rejected).** A page form would pretend to be a resource with a fake
model: it inherits the model-only behaviour (search index, `unique()`, `SaveRecord`'s `forceFill`) that a page must
not have, and every refusal would be a special case inside the resource code.

**D. Livewire's own `Livewire\Form` objects (rejected).** Livewire form objects hold typed public properties per
field; Hata's fields are declared at runtime from a list, so they would need a dynamic array anyway, and Livewire forms
have no notion of Hata's labels, media or rich text.

## 4. The core

### 4.1 `Hata\Forms\Form`

One object describes a form: its components (fields and `Section`s), its place (`FormPlace`), its label convention,
and, once bound to a Livewire component, its state under `data`.

What it does (all code, no query unless stated):

- **Components.** `fields()` (sections flattened, in order), `valueFields()` (fields that hold a value in `data`),
  `field($name)`, `layout()` (`main`/`side`), `groups($column)` (the cards of a column: each section a card with its
  heading, loose fields between sections share one; today's `ResourceFormPage::formGroups()`), `richTextNames()`.
- **Labels.** `labelFor(Field)`, `headingFor(Placeholder)`, `attributeLabels()`, through the place's convention given
  with `labelsUsing()` (resource: `hata_resources.<key>.fields.<name>`; page: `hata_pages.<key>.fields.<name>`).
- **Rules.** `rules(?Model $record)`: each value field's `rulesAt('data.<name>')`; a `disabled()` field has none.
- **Values.** `stateFor(array|Model|null $stored)`: the form state from stored values (a model's attributes read
  through the cast-aware `storedValue()` that `ResourceForm` has today; a key missing from an array, or no stored
  values at all, takes the field's `default()`). `dehydrate(array $state)`: the stored values through each field's
  `toStorage()` (rich text cleaned by `BodySanitizer` with the field's buttons, numbers cast, empty → null), without
  `disabled()` fields. `validateState(array $state, ?Model $record)`: validate then dehydrate, throwing a
  `ValidationException` keyed `data.<name>`.
- **Media.** `mediaIds(array $state)` (pickers, for `MediaLookup`), `editorImageIds(array $state)` (images in rich
  text), and `recordMediaUsages(Model&UsesMedia $owner, array $stored)` (opt-in, for a page that stores into a model).
- **Place checks.** A page's form is checked when it is built (`Form::make(..., FormPlace::Page)` asks every field
  `Field::problemIn(FormPlace::Page)`, section 8.3, and throws `InvalidArgumentException` naming the field and the
  method); the other places check in their own registries, as they do today.
- **Bound to Livewire** (`livewire($component)` returns a bound copy): `fill(array|Model|null $state = null)`,
  `getState()`, and `toHtml()` (so `{{ $this->form }}` draws the form).

### 4.2 `Hata\Forms\Concerns\InteractsWithForm`

The Livewire side, used by `ResourceFormPage` and `Page`:

- `public array $data = []`, `public bool $finished = false`.
- `$this->form` through the component's `__get` (Filament's own technique, since the method name `form()` is taken by
  the declaration): built once per request from `makeForm()`, bound to the component.
- Trait hooks: `mountInteractsWithForm()` fills the defaults when nothing filled the form;
  `renderingInteractsWithForm()` registers the pickers' files with the request's `MediaLookup` (one query for all);
  `dehydrateInteractsWithForm()` tells the browser the form was saved (below).
- Computed `editorImages` and `readOnlyMedia`; `formGroups()`, `richTextNames()`, `formLocale()`,
  `fieldReadOnly(Field)` (the form's read-only state or the field's `disabled()`).
- The repeater row actions (`HasRepeaterRows`, rows at `data.<name>`).
- `saveAndGo(string $url)`: calls the page's `save()`, then, when no error was added, goes to the page the user was
  leaving for (an address of this site only, else the page itself).

### 4.3 What stays resource-specific

`ResourceForm extends Form`, built once per resource (`for()`, the `WeakMap` stays): `declared()`, relationship
`Select` checks (`bind()`), `BelongsToSelect` choices and `exists`, `HasManyRepeater` rows (`children`,
`fillChildren()`, `childRule()`), related lists (`asList()`), `unique()`, the search index (`searchTexts()`), row
labels, `Resource::getRecordTitle()`. `ResourceFormPage` keeps: record loading and authorization, `SaveRecord`
(validation of `data` + `children` on the server, `forceFill`, transaction, media usages, form cards), Delete, form
cards (`HasFormExtensions`), related lists, the create → edit redirect, the resource's toasts. `ResourceForm::fill()`
becomes `stateFor()` from the base (five calls in three test files are renamed), and `plain()` becomes the overridden `valueFields()`.

### 4.4 Theme settings and content types stay on their own pages (my call)

- **Theme settings** hold a value per content language (`values.<name>.<locale>`), save only the open tab merged into
  a stored row, read `theme::` labels as data from a theme that may not be in use, and require a translatable value
  in the default language only. Moving the page onto the core would add four options to it for one user. It gains
  everything in this release through the shared field views and `Field`: `helperText()`, `placeholder()`,
  `default()`, searchable selects, the refusals and the label fix. Revisit when page forms get tabs.
- **Content types** have their own `EntryForm` (`form.fields.*`), translations, shared fields and the trash. Out of
  scope; they get the field-level changes the same way.

**What Filament does:** one schema engine for every form (resources, pages, actions). **Deviate** for themes and
content (existing decisions 85 and 57/58 give them their own storage and per-language rules); the resource, page and
next release's modal forms share the core, which is the part where one engine pays off.

## 5. The API

### 5.1 A page with a form

```php
namespace App\Hata\Pages;

use App\Models\CompanyProfile;
use Flux\Flux;
use Hata\Forms\Components\{DatePicker, MediaFile, RichEditor, Section, Select, TextInput, Toggle};
use Hata\Pages\Page;

class CompanyProfilePage extends Page
{
    public function navigationIcon(): string
    {
        return 'building-office';
    }

    public function navigationGroup(): string
    {
        return 'administration';
    }

    public function form(): array
    {
        return [
            Section::make('hata_pages.company-profile.sections.company')->schema([
                TextInput::make('name')->required()->placeholder('Waiz LLC'),
                Select::make('legal_form')->options([
                    'llc' => 'hata_pages.company-profile.legal_forms.llc',
                    'sole' => 'hata_pages.company-profile.legal_forms.sole',
                    'jsc' => 'hata_pages.company-profile.legal_forms.jsc',
                ])->required(),
                Select::make('country')->options(CompanyProfile::COUNTRIES)->default('ua'),   // 30 options: searchable on its own
                TextInput::make('vat')->disabled()->helperText('hata_pages.company-profile.hints.vat'),
                DatePicker::make('founded_on'),
            ]),
            Section::make('hata_pages.company-profile.sections.contacts')->schema([
                TextInput::make('email')->email()->required(),
                TextInput::make('phone')->placeholder('+380 44 000 00 00'),
            ]),
            RichEditor::make('about')->toolbarButtons(['bold', 'italic', 'link', 'bulletList', 'h3']),
            Section::make('hata_pages.company-profile.sections.brand')->schema([
                MediaFile::make('logo_id')->accept('image'),
                Toggle::make('show_in_footer')->default(true),
            ])->aside(),
        ];
    }

    public function mount(): void
    {
        $this->form->fill(CompanyProfile::current());          // a Model or an array; null or nothing → defaults
    }

    public function save(): void
    {
        $profile = CompanyProfile::current();
        $state = $this->form->getState();                      // validated, cleaned, ready to store

        $profile->forceFill($state)->save();
        $this->form->recordMediaUsages($profile, $state);      // optional: the media library names the page

        Flux::toast(variant: 'success', text: __('hata::forms.saved'));
    }
}
```

The default view draws the header (the page's title, Save), the cards and the sticky Save bar. `save()` is required
once `form()` holds a field: a page with a form and no public `save()` is refused when its form is built
(`LogicException`: "The page [company-profile] declares a form but no save() method.").

**What Filament does:** a page with `public ?array $data = []`, `form(Schema $schema): Schema` returning
`$schema->components([...])->statePath('data')`, `mount() { $this->form->fill(); }`, `save() { $state =
$this->form->getState(); … }`, and (as I recall it) the page implementing `HasForms`/`HasSchemas` and using
`InteractsWithForms`/`InteractsWithSchemas`; I am not certain whether v4's panel `Page` already includes the schema
trait. **Copy** `fill()`, `getState()`, `data`, a site-written `mount()`/`save()`. **Deviate** on `form(): array`
instead of `form(Schema $schema): Schema` (Hata's convention for `Resource::form()`, decisions 89/94). **Better** on
the boilerplate: every Hata page already has the concern and `$data` (an empty array on a page without a form costs
nothing), and the form fills its own defaults when `mount()` does not, so a form with only defaults needs no `mount()`
and a forgotten `fill()` cannot leave the inputs unbound.

### 5.2 `fill()`

`fill(array|Model|null $state = null): static`, bound only.

- No argument or null: every value field takes its `default()` (its empty value without one).
- An array of stored values (`name => value`, what `getState()` returned): each field takes its value through
  `toForm()`; a key missing from the array takes the field's default; a key present with null stays empty.
- A model: each field reads `getAttribute(<name>)` (a cast date as `Y-m-d`, an enum as its value).

**What Filament does:** `fill()` with no state fills defaults; `fill($array)` fills the given state; defaults "are
only used when the form is loaded without existing data". I am not sure whether v4 fills a key missing from a partial
array from its default. **Copy** the first two; **better** for a missing key: it takes the default, so a settings page
saved before a field was added shows the field's default instead of an empty input, while a stored null stays null.
**Better** for a model: `fill($model)` reads each attribute through its cast, so dates and enums arrive in the shape
the field expects without the developer's `attributesToArray()` (which turns dates into ISO strings).

### 5.3 `getState()`

`getState(): array<string, mixed>`, bound only. Validates `data` with the form's rules (labels from the place's
convention), then returns `name => stored value`: `toStorage()` of each value field, rich text cleaned for the field's
buttons, `disabled()` fields and `Placeholder`s left out. Writes nothing. On failure it dispatches
`record-form-invalid` (the browser scrolls to the first error) and throws the `ValidationException`, which Livewire
puts on the fields (`data.<name>`) and which stops the page's `save()`.

**What Filament does:** `getState()` validates, runs the dehydration hooks, leaves out fields that are not dehydrated
(disabled ones by default) and throws a `ValidationException` keyed by the state path. **Copy.** Filament's
`getRawState()` and `dehydrateStateUsing()` are not added (left out).

### 5.4 `recordMediaUsages()`

`recordMediaUsages(Model&UsesMedia $owner, array $stored): void`: `MediaUsage::sync()` for each media field of the
form whose name is in `$stored`. The model implements `UsesMedia` so the media library names it, links to the page
and empties the column when a file is deleted. Optional: a page that stores in a settings row or elsewhere skips it,
and its files are then not recorded as used (as today for anything Hata does not know).

**What Filament does:** `FileUpload` stores paths and has no usage tracking. **Better:** an editor who deletes the
company's logo from the media library is told where it is used, and the page's value is emptied instead of pointing at
a missing file.

### 5.5 A page with a view of its own

A page that overrides `render()` draws the form with `{{ $this->form }}` (the `<form>` with its cards, the Save bar,
the leave dialog and the detached media picker), under its own header. The header's Save is the view's own
(`<flux:button type="submit" form="page-form">`, the form element's id is `page-form`).

**What Filament does:** `{{ $this->form }}` inside the page view's `<form wire:submit="save">` with the developer's own
Save button (v4 adds `content(Schema)` with an embedded form, which I have not used enough to rely on). **Copy**
`{{ $this->form }}`; **better** in that Hata's includes the submit wiring, ⌘S and the leave dialog, which a Filament
custom page view has to add by hand.

## 6. Rendering, saving, browser behaviour

### 6.1 Views

The resource form's markup (`resources/views/partials/admin/resources/form.blade.php`) is split:

- `partials/admin/forms/fields.blade.php`: the cards of one column (sections and loose fields), each field's view
  with `$field`, `$model` (`data.<name>`), `$readOnly` (`fieldReadOnly()`), `$images`, `$locale`, `$fieldLabel`,
  `$record`, `$context`. Used by the resource form and the page form.
- `partials/admin/forms/save-bar.blade.php`: the sticky bar (unsaved mark, ⌘S hint, Save).
- `partials/admin/forms/leave-modal.blade.php`: the leave dialog and the detached image picker for rich text.
- `partials/admin/forms/form.blade.php` (new): the whole page form, a `<form id="page-form" wire:submit="save">` with
  the Alpine `adminForm`, the two columns, the bar and the dialog; drawn by `Form::toHtml()` and by the default page
  view.

The resource form keeps its own outer markup (header with the back link, the read-only callout, form cards, related
lists, Delete) and includes the three shared partials. The default page view (`hata::partials.admin.page`) draws the
header (with Save when the page has a form), the form, then the table when `table()` has columns. Its width: `7xl`
with a side column, else `3xl`, unless `maxContentWidth()` says otherwise (as a resource's form).

Translations shared by both move from `hata::resources.form.*` to a new group `hata::forms` (`save`, `saved`,
`unsaved`, `shortcut`, `leave.title|body|submit|save`), in `en` and `uk`.

**What Filament does:** a page form is the same schema components as a resource form, with the page's own layout.
**Copy.** Hata's cards, sections, `aside()` side column and sticky bar are its existing look (decision 89 and the
"polished client-facing UI" rule).

### 6.2 Saving

- **Save** in the header and the sticky bar, and **⌘S/Ctrl+S** (not while a dialog is open), all submit the form.
- **Errors** show under each field (`<flux:error name="data.<name>">`), named by the field's label; the page scrolls
  to the first one and focuses it. Nothing is stored (the page's `save()` stops at `getState()`).
- **Toast**: the page's own (`Flux::toast()`, or `Hata\Support\Toast::success()` before a redirect); the generator
  and the docs show `__('hata::forms.saved')`.
- **Unsaved mark and dirty tracking**: the Alpine component compares `data` (rich text left out; an editor reports its
  own edits) with what it held when the page opened. After a request in which `getState()` passed and that ended with
  no error and no redirect, the concern dispatches `record-saved` and the mark clears; the page title is left alone
  (`title: null`).
- **Leave dialog**: a navigation inside the admin with unsaved changes opens the dialog (Leave / Cancel / Save and
  go); a reload or a closed tab gets the browser's own prompt. "Save and go" calls `saveAndGo($url)`.

The Alpine component `resourceForm` (resources/js/record-form.js) becomes `adminForm`, used by both forms; `onSaved`
sets the document title only when one is given.

**What Filament does:** EditRecord's Save has `mod+s`; the panel's `unsavedChangesAlerts()` shows the browser's
confirm on leaving; validation errors show under the fields; a custom page sends its own notification. **Copy** the
shortcut, the errors and the page-owned toast. **Better** for leaving: Hata's dialog offers "Save and go", so the
editor does not lose the change or come back to save it. **Better** for errors: scroll and focus to the first one, so
an error in a collapsed side column is not missed (Filament may do something similar; I am not sure).

### 6.3 Media and rich text in a page form

- `MediaFile`/`Gallery`: the same `<livewire:hata::media-picker>` (upload included); all pickers of the form read
  their files in one query (`MediaLookup`). `getState()` returns ids; `MediaSelection` checks them.
- `RichEditor`: the same editor with the field's buttons; images shown through `editorImages` (one query when there
  is any); the detached image picker is drawn when the form has a rich text field; saved HTML is cleaned for the
  field's buttons by `getState()`.
- A plain `Repeater` works (row actions from the concern). A `Placeholder` gets `$record = null` and a `FormContext`
  with the target `pages.<key>`.

**What Filament does:** `FileUpload` (direct upload to a disk) and `RichEditor` (Tiptap in v4, with its own content
rules). **Deviate**: Hata's media library and server-side cleaning on save are decisions 41/49 and 60.

## 7. Searchable selects (merged from the 2026-12-09 design)

### 7.1 Intent and constraints

Long admin selects should be filterable by typing: parent page, author, language, time zone, content and resource
select fields, a relationship `Select` in select mode, list filters, link targets. No server query and no extra
request; Flux free has no listbox and Flux Pro is not allowed.

### 7.2 Behaviour

- A select with **more than 7 options** (the empty "None" option not counted) gets a search field automatically.
  Typing filters the options: case-insensitive (`toLocaleLowerCase`, so Cyrillic works, as decision 20 asks of
  search), matching anywhere in the label. ↑/↓, Enter, Esc, Home and End work; the chosen option is checked; "Nothing
  found" shows when nothing matches.
- A select with 7 or fewer options stays a plain native select.
- The look matches Flux's inputs in light and dark mode and inside modals; on a phone the list keeps a usable height.

### 7.3 Approach (chosen): enhance the native select

A Blade wrapper `<x-hata::admin.searchable-select :searchable>` goes around an existing `<flux:select>`; the Alpine
component `searchableSelect` enhances it. The native `<select>` stays the single source of truth: the component reads
its options (value, text, disabled, selected), draws a button and a popover with a search field, and on a choice sets
`select.value` and dispatches `input` and `change` on it; a `MutationObserver` re-reads the options when Livewire
morphs them. Below the threshold it does nothing but count once. The native select is visually hidden but stays in the
form and is labelled by the trigger.

Rejected: **a new options-array component** (every one of the ~100 `flux:select` call sites rewritten, their
`wire:model`, change handlers and per-option attributes moved); **a `<datalist>` text input** (cannot show labels
apart from values; differs between browsers). Anti-goal: rewiring any call site's `wire:model`, `x-on:change` or
`data-*`: a change must behave exactly like the native select's (Livewire updates, the parent-change handler fires, the
language picker navigates).

### 7.4 API

- `Select::searchable(bool $condition = true): static`: the dropdown search; `true` forces it, `false` turns it off,
  unset means the automatic threshold. Kept on `BelongsToSelect` (select mode) through `from()`.
- The old meaning on a `Select` (its value kept in `search_index`) moves to `Select::searchableInList(): static`.
  Every other field keeps `searchable()` for the index.
- The wrapper takes `:searchable` (`true`, `false` or `null` = auto above 7).

### 7.5 Where it applies

Wrapped: the content and resource select field view (`partials/admin/content/fields/select`, hence theme settings and
page forms too), `BelongsToSelect` in select mode, the entry form's parent, author and language choosers, the time
zone, the list filters (`partials/admin/lists/filters`), the link editor's targets, the placement card's position and
type, the mail section's selects that can grow, the users list's role filter. Fixed two-to-four-option selects
(status and the like) are left alone. The builder may add any select found to grow.

**What Filament does:** `Select::searchable()` turns the select into a JavaScript select whose options are filtered on
the client (or searched on the server for a relationship, `getSearchResultsUsing()`); `native(false)` gives the
JavaScript select without search. **Copy** the name and the `true`/`false` meaning. **Better**: unset means "search
when the list is long", so an editor gets search exactly where it helps without the developer remembering each long
select, and short selects stay native (the phone's own picker). **Deviate**: no `native()` (the native select is always
underneath; Flux free) and no server-side search here (a relationship with more than 200 records keeps its search
dialog). The rename to `searchableInList()` is **deviate** for an existing Hata meaning (decision 84) that had taken
Filament's name.

### 7.6 Cost

The component is in `app.js` (a few KB at most). No query. Below the threshold no work beyond counting the options
once.

## 8. Fixes and the three methods

### 8.1 `helperText()` for every kind

Every field view draws the hint under its input: `TextInput` (text and number), `Textarea`, `Select` (and
`BelongsToSelect` in both modes), `Toggle`, `DatePicker`, `ColorPicker`, `RichEditor` (the `rich-text` component gets
a `description`), `MediaFile`, `Gallery`, `Repeater`, `Link`, `MenuItems`. Through Flux's `description:trailing` where
the Flux component takes it, else `<flux:description>` after the input.

**What Filament does:** `helperText()` on every field, drawn below the input. **Copy** (today's three kinds draw it
under the label: they move below the input with the rest, so every kind is alike).

### 8.2 Theme settings label

`ThemeSettingsPage::fieldLabel()` checks `Lang::has("hata_content.fields.<name>")` (the site's group since decision
91), not `content.fields.<name>`. A theme field relabelled in the site's `hata_content.php` shows that label.

### 8.3 Refusing what does not apply

Today some methods are accepted and silently ignored where a field is declared. They refuse instead, where Hata
refuses mistakes: when a resource or content type registers, when a theme's manifest is read (the theme is marked
broken with a one-line reason), when a page's form is built. One method decides, so the rule lives in one place:
`Field::problemIn(FormPlace $place): ?string` (a sentence, or null), overridden by a kind that adds its own (`TextInput`
for `unique()`). `FormPlace` is an enum: `Resource`, `ContentType`, `ThemeSettings`, `Page`.

| Method | Resource | Content type | Theme setting | Page form |
|---|---|---|---|---|
| `shared()` | refused | yes | refused | refused |
| `translatable()` | refused | refused (today) | yes | refused |
| `aside()` | yes | refused | refused | yes |
| `unique()` | yes | refused | refused | refused |
| `searchable()` (index) / `Select::searchableInList()` | yes (needs `Searchable`, today) | yes | refused | refused |
| `disabled()` | yes | refused | refused | yes |
| relationship `Select`/`Repeater` | yes | refused (today) | refused (today) | refused |
| `Link`, `MenuItems`, a `Repeater` with a `Link` | refused (today) | yes | refused (today) | refused |

The page form is checked when its form is built, on the page's own requests, not when the page registers (non-goal:
`form()` may read options from the database). The resource is checked in `Resources::register()`
(`ResourceRegistrationException::methodNotApplicable()`), the content type in `ContentTypes::register()`
(`InvalidArgumentException`), the theme in `ThemeRepository` (broken: `settings: the field "x" cannot use aside() (…)`).

**What Filament does:** every method applies everywhere a schema is used, so there is nothing to refuse. **Better**
for Hata's places, which store differently: a developer who writes `->shared()` on a resource field learns at once
that it means nothing there, instead of finding later that the value was not shared.

### 8.4 `default(mixed $state)`

The stored-shape value a field starts with (a `Closure` is called when the form fills): `Select::make('country')
->default('ua')`, `Toggle::make('active')->default(true)`, `DatePicker::make('starts_on')->default(fn () =>
today()->toDateString())`.

| Place | When it applies |
|---|---|
| Resource | the create page (and a repeater's new row) |
| Content type | a new record's form (not a new translation, which copies its source); a repeater's new row |
| Theme setting | the form while nothing is stored, **and** `theme('name')` on the public side while nothing is stored (stored value, else the field's default, else the call's own fallback) |
| Page form | `fill()` without a value for the field (section 5.2) |

**What Filament does:** `default()` applies when a form is filled without existing data (Create pages, repeater
items). **Copy** for resources, content types and pages. **Better** for theme settings: a freshly installed theme
renders with the values its author chose before anyone opens its settings, instead of every view writing the same
fallback twice.

### 8.5 `placeholder(string $key)`

A translation key or plain text shown inside an empty input. Defined on `TextInput` (text and number), `Textarea` and
`Select` (where it replaces the label of the empty "None" option, also in the searchable dropdown). On another kind
the method does not exist (a PHP error at once). Applies in every place.

**What Filament does:** `placeholder()` on the fields that have one (text inputs, textarea, select's empty option,
date pickers). **Copy**, except the date picker: Hata's is the native date input, which shows no placeholder
(deviate: the native control).

### 8.6 `disabled(bool|Closure $condition = true)`

The field is drawn disabled (a media field as its read-only list), is not validated, and its value is never taken from
the request: `getState()` leaves it out and `SaveRecord` keeps the record's stored value. A `Closure(?Model $record,
?FormContext $context): bool` decides per form (`->disabled(fn (?Model $record) => $record !== null)`: editable on
create only). Applies to resources and page forms; refused in content types and theme settings (section 8.3: the entry
writer copies fields between translations, and a theme setting has no record; each needs its own rule for "keep the
stored value", left for later).

**What Filament does:** `disabled(bool|Closure)`; a disabled field is not dehydrated (not saved) unless
`->dehydrated()`; the closure gets injected arguments (`$record`, `$operation`, …). **Copy** the meaning and the
not-saved rule. **Deviate** on the closure's arguments: positional `($record, $context)`, as `Placeholder::content()`
takes them (decision 92); `$context->creating` answers what Filament's `$operation` does. `dehydrated()` is not added.

## 9. Cost per request

- A page without a form: none (the concern's `$data` is an empty array; `form()` returns `[]`, read once per request
  of that page, code only).
- A page with a form: building the form is code only (field objects, place checks). Rendering: one query for all the
  pickers' files (`MediaLookup`), one for the images in rich text when there are any, nothing else; a `Select`'s
  options are whatever the page's `form()` reads (its own cost, named in the docs). Saving: `MediaSelection` one query
  per media value, nothing else from Hata; the page's own writes; `recordMediaUsages()` one query per media field.
- A resource form: unchanged (the refactor moves code; a test counts the queries of the create and edit pages before
  and after).
- Searchable selects: no query, no request.
- `default()`, `placeholder()`, `disabled()`, `helperText()`: code only. A theme setting's default on the public side:
  a lookup in the manifest already loaded.

## 10. Left to the builder

- The exact markup of the searchable popover, its icons and keyboard details beyond 7.2; growing the rollout list.
- How `toHtml()` renders the partial so that `$this` is the component inside it (Livewire binds `$this` for views
  rendered during the component's render; if `toHtml()` is called outside one, it throws a `LogicException`).
- The order of Livewire's `mount` trait hook against the page's own `mount()` (the auto-fill is skipped once `fill()`
  ran, so both orders work; a test proves it).
- Where exactly each flux component takes `description:trailing`.
- Whether `Form::groups()` returns arrays or small value objects (arrays today).

## 11. Decisions this release adds

- **96. Hata pages may declare a form, on one form core shared with resources** (`Hata\Forms\Form`,
  `InteractsWithForm`, `fill()`/`getState()`/`data`, default view, `save()` required, theme settings and content kept
  apart, the reasons above).
- **97. Field methods refuse where they do not apply; `default()`, `placeholder()`, `disabled()`** (the table in 8.3,
  where each method applies, theme defaults on the public side).
- **98. `Select::searchable()` is the dropdown search, automatic above seven options; the search index is
  `searchableInList()`** (supersedes the `Select` part of decision 84's naming).
