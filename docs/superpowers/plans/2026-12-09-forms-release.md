# Forms Release Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let a Hata page declare a form (Filament's `fill()`/`getState()`/`data` shape) drawn and behaving exactly like a resource's form, by moving the form logic into one shared core that the resource form runs on too; add searchable selects, `default()`/`placeholder()`/`disabled()`, `helperText()` for every field kind, refusals of methods that do not apply, and the theme label fix.

**Architecture:** `Hata\Forms\Form` describes a form (components, place, labels, rules, form ↔ stored values, media) and, bound to a Livewire component, fills and reads its `data`; `Hata\Forms\Concerns\InteractsWithForm` is the Livewire side (`$this->form` through `__get`, media lookup, editor images, repeater rows, leave/⌘S plumbing). `ResourceForm extends Form` keeps what needs a model; `ResourceFormPage` and `Hata\Pages\Page` use the concern; the resource form view is split into shared partials. `Field::problemIn(FormPlace)` decides refusals in one place. Searchable selects enhance the native `<select>` with an Alpine popover.

**Tech Stack:** PHP 8.4, Laravel 13, Livewire 4 (SFC), Flux 2.21 free, Alpine, Tailwind 4 via vite-plus, Pest 5 on Testbench, Larastan level 7.

**Spec:** docs/superpowers/specs/2026-12-09-forms-release-design.md

## Global Constraints

- Names (Filament's, decision 94): `form(): array`, `$this->form->fill(array|Model|null $state = null)`, `$this->form->getState()`, state under `data`, `default()`, `placeholder()`, `disabled(bool|Closure $condition = true)`, `helperText()`, `Select::searchable(bool $condition = true)`; the index meaning on a Select is `searchableInList()`.
- No `wire:model.live`, no new per-change Livewire request; searchable selects make no request and no query.
- No query added to a page or form that does not use the new features; the resource create/edit pages keep their exact query counts (Task 1's characterization test).
- Flux free only; no `variant="listbox"`, no `flux:autocomplete`.
- A page's `form()` is never read when the page registers (only on the page's own requests).
- Every refusal names the field, the place and the fix, and is thrown where Hata refuses today: `Resources::register()` (`ResourceRegistrationException`), `ContentTypes::register()` (`InvalidArgumentException`), `ThemeRepository` (manifest marked broken, never thrown on a public request), the page's form build (`InvalidArgumentException`/`LogicException`).
- Translations: every new key in `resources/lang/en` and `resources/lang/uk` in the same commit; `TranslationParityTest` green.
- Specs updated in the same commit as the code they describe (forms.md, hata-pages.md, resources.md, themes.md, content.md as touched); a new decision goes into `docs/decisions.md` with its line in CLAUDE.md's index in the same commit (96, 97, 98; 95 is the last today).
- UI tasks (2, 3, 4): implement → `npm run build` → commit `dist/` with the change → republish the demo's assets (`cd /Users/vitalii/Herd/hata-demo && php artisan vendor:publish --tag=hata-assets --force`) → write and run the tests right away (the owner does not wait at a browser checkpoint) → commit → end the task's report with its "What to click" list for the owner.
- Tests: each task runs its own folders only (owner's rule); the full `composer test` once, in Task 5, before the release.
- The demo (`/Users/vitalii/Herd/hata-demo`) is a separate repository: its changes are committed there, separately, never in Hata's commit.
- No compatibility shims (no real site yet): renamed methods and moved keys are renamed everywhere, and the release notes name them.
- Commits end with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Do not push.

## Review Focus

1. Task 1 changes no behaviour of the resource form: same queries on create/edit (`ResourceFormCoreTest`), same `SaveRecord` paths, read-only, rows of `hasMany`, form cards, leave dialog; every existing test in `tests/Feature/Resources` and `tests/Feature/Forms` green with only the `fill()` → `stateFor()` rename.
2. A forged page-form request (a key not in `form()`, a `disabled()` field, a `Placeholder` name, another `data` shape) never reaches `getState()`'s result (`PageFormTest` "it ignores what the form does not declare").
3. Every Livewire call on a page with a form (`save`, `saveAndGo`, repeater row actions) passes `GuardsPage`; `saveAndGo()` never redirects off the site.
4. The searchable select keeps the native `<select>` as the source of truth: `wire:model`, `x-on:change` handlers and the language picker's navigation behave as before; nothing changes at 7 options or fewer.
5. The new refusals: each message is clear and actionable; a theme using a refused method is marked broken (never a 500 on a public page); the demo's own code still boots.

---

### Task 1: Shared form core; the resource form runs on it (refactor, behaviour unchanged)

**Files:**
- Create: `src/Forms/Form.php`, `src/Forms/FormPlace.php`, `src/Forms/Concerns/InteractsWithForm.php`, `resources/views/partials/admin/forms/fields.blade.php`, `resources/views/partials/admin/forms/save-bar.blade.php`, `resources/views/partials/admin/forms/leave-modal.blade.php`, `resources/lang/en/forms.php`, `resources/lang/uk/forms.php`
- Modify: `src/Resources/ResourceForm.php` (extends `Form`; `fill()` → inherited `stateFor()`; `plain()` → overridden `valueFields()`; `bind()` overrides the base's), `src/Livewire/Admin/ResourceFormPage.php` (uses `InteractsWithForm`; drops `form()` computed, `rendering()`, `editorImages`, `readOnlyMedia`, `formGroups()`, `richTextNames()`, `formLocale()`, `editableRepeater()`, `repeaterModel()`, `siteUrl()`, `$data`, `$finished`, `use HasRepeaterRows`), `src/Actions/Resources/SaveRecord.php` and the other `plain()` callers (`grep -rn "plain()" src`), `resources/views/partials/admin/resources/form.blade.php` (includes the three shared partials), `resources/lang/{en,uk}/resources.php` (moved keys removed where no longer used)
- Test: `tests/Feature/Forms/FormTest.php` (new), `tests/Feature/Resources/ResourceFormCoreTest.php` (new), rename `->fill(` → `->stateFor(` in `tests/Feature/Resources/SaveRecordTest.php` (lines 161, 194, 207), `tests/Feature/Resources/BelongsToFieldTest.php:320`, `tests/Feature/Forms/PlaceholderFieldTest.php:224`
- Docs: `docs/specs/resources.md` → "The form" (one paragraph: the form runs on `Hata\Forms\Form`; `stateFor()`), `docs/specs/forms.md` → "Validation" (rules from `Form::rules()`), CLAUDE.md "Package structure" (a "Forms core" bullet: `Hata\Forms\Form`, `InteractsWithForm`, `FormPlace`, the shared partials)

**Interfaces:**
- Produces:
  - `enum Hata\Forms\FormPlace: string { case Resource = 'resource'; case ContentType = 'content type'; case ThemeSettings = 'theme settings'; case Page = 'page'; }`
  - `class Hata\Forms\Form implements Illuminate\Contracts\Support\Htmlable` with:
    - `public const string STATE_PATH = 'data';`
    - `public function __construct(array $components, public readonly FormPlace $place)` (`@param list<Field|Section> $components`; throws `InvalidArgumentException` for an item that is neither)
    - `public static function make(array $components, FormPlace $place = FormPlace::Page): static`
    - `public function labelsUsing(Closure $label, ?Closure $heading = null): static` (`Closure(Field): string`, `Closure(Placeholder): ?string`; default: `$field->labelText()` and `$field->heading()`)
    - `public function components(): array` (`list<Field|Section>`), `public function fields(): array` (`list<Field>`), `public function valueFields(): array` (`list<Field>`: `holdsValue()`), `public function field(string $name): ?Field`
    - `public function layout(): array` (`array{main: list<Field|Section>, side: list<Field|Section>}`), `public function groups(string $column): array` (`list<array{section: Section|null, fields: list<Field>}>`), `public function richTextNames(): array` (`list<string>`)
    - `public function labelFor(Field $field): string`, `public function headingFor(Placeholder $field): ?string`
    - `public function rules(?Model $record = null): array` (`array<string, list<mixed>>`, keys `data.<name>`), `public function attributeLabels(): array` (`array<string, string>`)
    - `public function stateFor(array|Model|null $stored): array` (`array<string, mixed>`), `public function dehydrate(array $state, ?Model $record = null): array`, `public function validateState(array $state, ?Model $record = null): array` (throws `ValidationException`)
    - `public function mediaIds(array $state): array` (`list<int>`, pickers only, not rich text), `public function editorImageIds(array $state): array` (`list<int>`)
    - `public static function storedValue(mixed $value): mixed` (moved from `ResourceForm`: date → `Y-m-d`, backed enum → value)
    - `protected function bind(): void` (lays out `fields`/`layout` once; `ResourceForm` overrides and calls its relationship check and related-list removal)
    - `public function livewire(Component $component): static` (a bound clone), `public function getLivewire(): Component` (throws `LogicException` when unbound), `public function fill(array|Model|null $state = null): static` (sets `$component->data = $this->stateFor($state)`)
  - `trait Hata\Forms\Concerns\InteractsWithForm` (uses `HasRepeaterRows`) with: `public array $data = []`, `public bool $finished = false`, `abstract protected function makeForm(): Form`, `abstract protected function formContext(): FormContext` (same signature as `HasFormExtensions`'s), `protected function formReadOnly(): bool` (false), `public function __get($property): mixed` (`'form'` → the bound form built once per request, else `parent::__get()`), `public function renderingInteractsWithForm(): void`, `#[Computed] public function editorImages(): array`, `#[Computed] public function readOnlyMedia(): array`, `public function formGroups(string $column): array`, `public function richTextNames(): array`, `public function formLocale(): string`, `public function fieldReadOnly(Field $field): bool` (= `formReadOnly()` in this task), `protected function editableRepeater(string $name): ?Repeater`, `protected function repeaterModel(string $name): string` (`data.<name>`), `protected function localUrl(string $url): ?string` (today's `siteUrl()`)
  - `ResourceForm`: `class ResourceForm extends Form` (its constructor stays private); `public static function for(Resource $resource): self` unchanged; `public function valueFields(): array` (replaces `plain()`); keeps `declared()`, `inlineChildren()`, `relatedLists()`, `hasMany()`, `belongsTo()`, `rules()` (extends the parent's with unique/exists/children), `attributeLabels()`, `searchTexts()`, `fillChildren()`, `rowLabelFor()`, `labelFor()`, `headingFor()`.
  - Translations `hata::forms.save`, `.saved`, `.unsaved`, `.shortcut`, `.leave.title`, `.leave.body`, `.leave.submit`, `.leave.save` (texts moved from `hata::resources.form.*`).

- [ ] **Step 1: Characterize before touching code.** Write `tests/Feature/Resources/ResourceFormCoreTest.php`:
  - `it opens the create page in a fixed number of queries` and `it opens the edit page in a fixed number of queries` (the `MachineResource` fixture with a `MediaFile`, a `RichEditor` with an image, a relationship `Select` and a `hasMany` repeater; `DB::enableQueryLog()`, `Livewire::test('hata::admin.resources.edit', [...])`, `expect(count(DB::getQueryLog()))->toBe(N)`).
  - `it saves the same stored values as before` (a full save through the page: `assertSet('data', …)` after save, the model's attributes, `MediaUsage` rows).
  Run `vendor/bin/pest tests/Feature/Resources/ResourceFormCoreTest.php` on the unchanged code, read N from the failure, write it in, run again: PASS. Commit nothing yet.
- [ ] **Step 2: Write the failing core tests** `tests/Feature/Forms/FormTest.php`:
  - `it flattens sections into fields in their order` (`Form::make([TextInput::make('a'), Section::make('S')->schema([TextInput::make('b')]), TextInput::make('c')])->fields()` names `['a','b','c']`).
  - `it lays out the main and side columns` (`aside()` field and section in `layout()['side']`; `groups('main')` = `[{section:null, fields:[a]}, {section:S,…}, {section:null, fields:[c]}]`).
  - `it refuses a component that is not a field or a section` (`Form::make(['x'])` throws `InvalidArgumentException`).
  - `it keys rules by the state path` (`rules()` has `data.a` = `['required','string','max:255']` for a required `TextInput`).
  - `it leaves placeholders out of the values` (`valueFields()` without the `Placeholder`; no rule for it).
  - `it builds the state from an array, a model or nothing` (`stateFor(['a' => 'x'])['a'] === 'x'`; a model with a cast date gives `'2026-03-04'`; `stateFor(null)['a'] === ''`; a missing key gives the field's empty form value).
  - `it dehydrates through each field's storage` (`dehydrate(['n' => '5', 'body' => '<p>x</p><script>y</script>'])` → `['n' => 5, 'body' => '<p>x</p>']` for `TextInput::make('n')->integer()` and a `RichEditor`).
  - `it validates the state with labels` (`validateState(['a' => ''])` throws, errors keyed `data.a`, message names the label).
  - `it lists the media of pickers and of rich text separately` (`mediaIds()` from a `MediaFile` and a `Gallery`; `editorImageIds()` from `<img data-media-id="7">`).
  - `it fills a bound component and refuses when unbound` (an anonymous Livewire component using the concern; `fill()` sets `data`; `Form::make([...])->fill()` throws `LogicException`).
- [ ] **Step 3: Run** `vendor/bin/pest tests/Feature/Forms/FormTest.php`: FAIL (class not found).
- [ ] **Step 4: Implement.** Move the generic parts of `ResourceForm` (components, `bind()` layout, `rules()` per field, labels through the closure, `storedValue()`, `fill()` → `stateFor()`) into `Form`; `ResourceForm` calls `parent::__construct($resource->form(), FormPlace::Resource)` and `labelsUsing()` with its `hata_resources.<key>.fields.<name>` convention, overrides `bind()`/`valueFields()`/`rules()`. Move the Livewire parts of `ResourceFormPage` listed above into the concern; the page implements `makeForm()` (`ResourceForm::for($this->resource)`), `formReadOnly()` (`$this->readOnly()`) and keeps `saveAndGo()`. Its `@property-read ResourceForm $form` stays true: `__get('form')` returns the bound `ResourceForm`. Split `resources/views/partials/admin/resources/form.blade.php`: the per-column cards into `forms/fields`, the sticky bar into `forms/save-bar`, the leave modal and detached picker into `forms/leave-modal`; the shared partials use `hata::forms.*`. No JS or CSS change.
- [ ] **Step 5: Run** `vendor/bin/pest tests/Feature/Forms tests/Feature/Resources tests/Feature/Localization`: PASS (the characterization test unchanged). `npm run build` then `git status dist/`: no change expected (only Blade moved; if Tailwind's output changed, commit it). `vendor/bin/pint --dirty`, `composer types:check`: clean.
- [ ] **Step 6: Commit** "Move the form logic into Hata\Forms\Form and InteractsWithForm; the resource form runs on it unchanged".

**What to click (owner):** a resource's create and edit page in the demo (https://hata.test/admin/resources/equipment): Save, ⌘S, the unsaved mark, leaving with changes (the dialog, "Save and go"), an error under a field, the media picker, the rich editor's image; nothing should look or behave differently.

### Task 2: Forms on Hata pages, the demo page

**Files:**
- Modify: `src/Forms/Form.php` (`getState()`, `recordMediaUsages()`, `toHtml()`, `stateTaken()`), `src/Forms/Concerns/InteractsWithForm.php` (`mountInteractsWithForm()`, `dehydrateInteractsWithForm()`, the generic `saveAndGo()`), `src/Pages/Page.php` (uses the concern; `form()`, `makeForm()`, `formContext()`, `hasForm()`), `resources/views/partials/admin/page.blade.php`, `resources/js/record-form.js` (`resourceForm` → `adminForm`, `onSaved` with an optional title), `resources/js/app.js`, `resources/views/partials/admin/resources/form.blade.php` (`x-data="adminForm(…)"`), `src/Support/Pages/PageGenerator.php` only if its stub breaks (it should not)
- Create: `resources/views/partials/admin/forms/form.blade.php`, `tests/fixtures/Pages/CompanyPage.php`, `tests/fixtures/Pages/OwnViewFormPage.php`, `tests/fixtures/views/pages/own-view-form.blade.php`, `tests/Feature/Pages/PageFormTest.php`
- Modify (tests): `tests/TestCase.php:96` (`hata.pages` gets `CompanyPage::class` and `OwnViewFormPage::class`), `workbench/lang/{en,uk}/hata_pages.php` and `hata_permissions.php` (their labels)
- Docs: `docs/specs/hata-pages.md` (new section "A page with a form": the API, `fill()`, `getState()`, `recordMediaUsages()`, `{{ $this->form }}`, `save()` required, labels `hata_pages.<key>.fields.<name>`, what a page form accepts, cost; the Resource/Page table row "form()" updated), `docs/specs/forms.md` ("Where forms are used" gets the page row; "Reading the values" gets "Page: what `getState()` returns"; the sentence "Hata pages have no `form()`" removed; "Layout" gets "Pages: as resources"), `docs/decisions.md` decision **96** "Hata pages may declare a form, on one form core shared with resources" + CLAUDE.md index line 96 and the "Hata pages" bullet (`form()`, `fill()`/`getState()`)
- Demo (`/Users/vitalii/Herd/hata-demo`, its own commit): `database/migrations/2026_12_10_000001_create_company_profiles_table.php`, `app/Models/CompanyProfile.php`, `app/Hata/Pages/CompanyProfilePage.php`, `config/hata.php` → `pages`, `lang/{en,uk}/hata_pages.php`, `lang/{en,uk}/hata_permissions.php`

**Interfaces:**
- Consumes: Task 1's `Form`, `FormPlace`, `InteractsWithForm`, the three shared partials, `hata::forms.*`.
- Produces:
  - `Form::getState(): array` (`array<string, mixed>`; bound only; dispatches `record-form-invalid` and rethrows on failure; records `stateTaken`)
  - `Form::recordMediaUsages(Model&UsesMedia $owner, array $stored): void`
  - `Form::toHtml(): string` (renders `hata::partials.admin.forms.form`; `LogicException` when unbound)
  - `public static function Form::stateTaken(Component $component): bool` (a `WeakMap` set by `getState()`)
  - `InteractsWithForm::mountInteractsWithForm(): void` (fills defaults when `$this->data === []` after mount), `InteractsWithForm::dehydrateInteractsWithForm(): void` (dispatches `record-saved` with `title: null` when `Form::stateTaken($this)`, the error bag is empty and `$this->finished` is false), `InteractsWithForm::saveAndGo(string $url): void`
  - `Page::form(): array` (`list<Field|Section>`, default `[]`), `Page::hasForm(): bool`, `protected function Page::makeForm(): Form` (`FormPlace::Page`, labels `hata_pages.<key>.fields.<name>`; `LogicException` "The page [<key>] declares a form but no public save() method." when it has a field and no public `save()`), `protected function Page::formContext(): FormContext` (`new FormContext('pages.'.$this->key(), null, $user, false)`)
  - The form element `<form id="page-form" wire:submit="save">`; Alpine data `adminForm({readonly, leaveModal, editorModels})`.
  - Demo: `App\Models\CompanyProfile` (`implements Hata\Contracts\UsesMedia`; `public const array COUNTRIES` of about 30 `code => name`; `public static function current(): self` = first row or a new one), `App\Hata\Pages\CompanyProfilePage` (key `company-profile`).

- [ ] **Step 1: Implement** the core and page parts above. The default page view: when `hasForm()`, `{{ $this->form }}` wrapped so the header (title, Save `type="submit" form="page-form"`) sits above it, width `contentWidth($side ? '7xl' : '3xl')`; then the table when `table()` has columns. `getState()` = `validateState($component->data, null)` with the place's labels; `toHtml()` renders `forms/form` with `$form`, `$readOnly = false`, `$record = null`, `$context = formContext()`. Rename the Alpine component and its registration; `onSaved({ title })` sets `document.title` only when `title` is a string.
- [ ] **Step 2: Fixtures.** `CompanyPage` (key `company`): `TextInput::make('name')->required()`, `Select::make('legal_form')->options([...3])`, `TextInput::make('staff')->integer()`, `RichEditor::make('about')->toolbarButtons(['bold','link'])`, `Section::make('Brand')->schema([MediaFile::make('logo_id')->accept('image'), Gallery::make('photos')])->aside()`, `Repeater::make('offices')->schema([TextInput::make('city')])`, `Placeholder::make('note')->content('A note')`; `public ?array $stored = null`; `mount()` fills from `session('company')` when present; `save()` sets `$this->stored = $this->form->getState()` and toasts `hata::forms.saved`. `OwnViewFormPage` renders `tests/fixtures/views/pages/own-view-form.blade.php` holding `{{ $this->form }}`.
- [ ] **Step 3: Build** `npm run build`; republish the demo's assets (`cd /Users/vitalii/Herd/hata-demo && php artisan vendor:publish --tag=hata-assets --force`).
- [ ] **Step 4: Demo page.** Migration (`name`, `legal_form`, `country` (2), `vat`, `founded_on` date, `email`, `phone`, `about` text, `logo_id` unsigned big int, `show_in_footer` bool default true, nullable where sensible, timestamps); `CompanyProfile` (`forgetMedia()` nulls `logo_id` when it matches; `mediaUsageLabel()` "Company profile"; `mediaUsageUrl()` the page's route when the viewer may open it); `CompanyProfilePage` as in the design's 5.1 without `default()`, `placeholder()`, `disabled()` (Task 3 adds them); the lang lines; `php artisan migrate`, `php artisan hata:permissions-sync`. Open https://hata.test/admin/company-profile once to see it draws.
- [ ] **Step 5: Write the tests** `tests/Feature/Pages/PageFormTest.php`:
  - `it draws the form in cards with the side column and Save` (`Livewire::test(CompanyPage::class)` as a user with `company.view`: `assertSeeHtml('id="page-form"')`, `data-test="form-side"`, `data-test="field-logo_id"`, `data-test="save-bar"`, the label from `hata_pages.company.fields.name`).
  - `it fills the defaults when mount fills nothing` (`assertSet('data.name', '')`, `assertSet('data.offices', [])`).
  - `it fills stored values from an array and from a model` (session array → `data.name`; a fixture model → date as `Y-m-d`).
  - `it returns the validated and cleaned state` (`set('data.name','Acme')->set('data.staff','12')->set('data.about','<p>x</p><script>y</script>')->call('save')` → `assertSet('stored', [...])` with `staff` 12 and `about` `'<p>x</p>'`; no `note` key).
  - `it ignores what the form does not declare` (`set('data.forged','x')` → `stored` has no `forged`).
  - `it shows errors under the fields and stores nothing` (`call('save')` with an empty name → `assertHasErrors(['data.name' => 'required'])`, `assertSet('stored', null)`, `assertDispatched('record-form-invalid')`).
  - `it tells the browser the form was saved` (`assertDispatched('record-saved', title: null)`); `it does not when save added an error` (a fixture flag that makes `save()` call `addError()` after `getState()`).
  - `it saves and goes to a page of this site` (`call('saveAndGo', url('/admin'))` → `assertRedirect(url('/admin'))`); `it does not go off the site` (`'https://evil.test/x'` → redirect to the page itself); `it stays when the save fails`.
  - `it refuses a page with a form and no save method` (an inline `Page` subclass; `expect(fn () => Livewire::test(...))->toThrow(LogicException::class, 'no public save()')`).
  - `it records media usages for the owner` (`MediaUsingModel` fixture; `recordMediaUsages($owner, ['logo_id' => $media->id])` → a `MediaUsage` row).
  - `it reads all pickers in one query` (two pickers holding files: render query count equals the count with one).
  - `it draws the form in a page's own view` (`OwnViewFormPage`: `assertSeeHtml('id="page-form"')`).
  - `it guards every call` (a user without `company.view`: `call('save')` and `call('saveAndGo', '/')` → 403).
  - `it adds and moves repeater rows` (`call('addRepeaterRow','offices')` → one row).
- [ ] **Step 6: Run** `vendor/bin/pest tests/Feature/Pages tests/Feature/Forms tests/Feature/Resources tests/Feature/Localization`: PASS; pint; `composer types:check`.
- [ ] **Step 7: Commit** Hata (code, `dist/`, specs, decision 96, CLAUDE.md) "Let a Hata page declare a form"; commit the demo separately "Add a company profile page with a form".

**What to click (owner):** https://hata.test/admin/company-profile: fill it, Save (toast, the unsaved mark clears), ⌘S, leave with a change (dialog; "Save and go"), an empty name (error under it, scrolled to), pick a logo (picker, upload), rich text with an image, reload (values stay), the media library shows the logo used by "Company profile"; the equipment resource form still behaves as before.

### Task 3: `default()`, `placeholder()`, `disabled()`, `helperText()` for every kind, refusals, theme label

**Files:**
- Create: `src/Forms/Components/Concerns/HasPlaceholder.php`, `tests/Feature/Forms/FieldMethodsTest.php`, `tests/Feature/Forms/FieldPlacesTest.php`, `tests/Feature/Forms/HelperTextTest.php`
- Modify: `src/Forms/Components/Field.php` (`default()`, `getDefaultState()`, `disabled()`, `isDisabled()`, `problemIn()`), `src/Forms/Components/TextInput.php` (`HasPlaceholder`; `problemIn()` adds `unique()`), `Textarea.php`, `Select.php` (`HasPlaceholder`), `Repeater.php` (`emptyRow()` uses the sub-fields' defaults), `Relationships/BelongsToSelect.php` (`from()` carries placeholder, default, disabled), `src/Forms/Form.php` (`stateFor()` defaults; `rules()`/`dehydrate()` skip disabled; `Form::make()` throws on `problemIn(FormPlace::Page)`), `src/Forms/Concerns/InteractsWithForm.php` (`fieldReadOnly()` adds `isDisabled($record, $context)`; `readOnlyMedia` includes disabled media fields), `src/Resources/Resources.php` + `src/Exceptions/ResourceRegistrationException.php` (`methodNotApplicable()`), `src/Resources/ResourceForm.php` (rules skip disabled), `src/Actions/Resources/SaveRecord.php` (a disabled field keeps the stored value; a new record gets its default), `src/Support/Content/ContentTypes.php`, `src/Livewire/Forms/EntryForm.php:136` (a new record's fields from their defaults), `src/Themes/ThemeRepository.php` (`problemIn(FormPlace::ThemeSettings)` → broken), `src/Themes/ThemeSettings.php` (`get()` falls back to the field's default; the settings form fills defaults when nothing is stored), `src/Livewire/Admin/ThemeSettingsPage.php` (`fieldLabel()` checks `hata_content.fields.<name>`; mount fills defaults), field views `resources/views/partials/admin/content/fields/{text,textarea,number,select,toggle,date,color,rich-text,media-file,gallery,repeater,link,menu-items}.blade.php` and `resources/views/partials/admin/resources/fields/belongs-to.blade.php` (helper text below the input; placeholder; the select's empty option label), `resources/views/components/admin/rich-text.blade.php` (`description` prop), the theme settings view and `forms/fields` (pass `fieldReadOnly($field)`)
- Docs: `docs/specs/forms.md` (common API table: `default()`, `placeholder()`, `disabled()`, `helperText()` for all; a "Where each method applies" table = design 8.3; "Not yet in Hata" and "Known limits" rows removed), `docs/specs/themes.md` ("Theme settings": defaults on the public side, the label rule; "Broken themes": the new reasons), `docs/specs/resources.md` (disabled keeps the stored value; refusals), `docs/specs/content.md` ("Fields": defaults on a new record; the refused methods), `docs/decisions.md` decision **97** "Field methods refuse where they do not apply; default(), placeholder(), disabled()" + CLAUDE.md index line 97
- Demo (own commit): `CompanyProfilePage` gets `->default('ua')` on country, `->default(true)` on the toggle, `->placeholder()` on name and phone, `->disabled()->helperText()` on vat, its lang lines; `grep -rn "aside()\|shared()\|translatable()\|unique()" app/Hata themes` to fix any now-refused use

**Interfaces:**
- Consumes: Task 1/2's `Form`, `FormPlace`, `InteractsWithForm::fieldReadOnly()`.
- Produces:
  - `Field::default(mixed $state): static`, `Field::hasDefault(): bool`, `Field::getDefaultState(): mixed` (calls a `Closure`)
  - `Field::disabled(bool|Closure $condition = true): static`, `Field::isDisabled(?Model $record = null, ?FormContext $context = null): bool` (`Closure(?Model, ?FormContext): bool`)
  - `Field::problemIn(FormPlace $place): ?string` (the design's 8.3 table; `TextInput` adds `unique()`; `Select` adds `searchableInList()` in Task 4)
  - `trait HasPlaceholder { public ?string $placeholderKey = null; public function placeholder(string $key): static; public function getPlaceholder(): ?string; }` on `TextInput`, `Textarea`, `Select`
  - `ResourceRegistrationException::methodNotApplicable(Resource $resource, string $field, string $problem): self`
  - `ThemeSettings::get()` unchanged signature, new fallback order: stored → field default → null (so `theme('x', 'y')` gives `y` only when the field has no default)

- [ ] **Step 1: Implement** the API above and the views (helper text below the input through Flux's `description:trailing` where the component takes it, else `<flux:description>` after the input; a disabled field draws with `$readOnly`). Refusal messages, one sentence each, e.g. `The field [code] of the resource [machines] uses shared(): only a content type's field may (one value for every language). Remove shared().`
- [ ] **Step 2: Build** `npm run build`; republish the demo's assets. Update the demo page (Files) and run it once.
- [ ] **Step 3: Write the tests.**
  - `FieldMethodsTest`: `it fills a default on a create form` (resource create page `assertSet('data.size','m')` for `->default('m')`; edit page keeps the stored value); `it calls a closure default when the form fills`; `it fills a missing key from the default but keeps a stored null` (`stateFor(['a' => null])` vs `stateFor([])`); `it fills a new content record's field from its default` (content create page `form.fields.x`); `it gives a repeater's new row its sub-fields' defaults`; `it draws a placeholder` (`assertSeeHtml('placeholder="Waiz LLC"')` on text, textarea; the select's empty option text); `it draws a disabled field and keeps the stored value` (resource edit with `->disabled()`: input `disabled`, `set('data.code','x')->call('save')` → stored value unchanged, no validation error for it); `it decides disabled per record` (`->disabled(fn ($record) => $record !== null)`: enabled on create, disabled on edit); `it leaves a disabled field out of getState` (page form).
  - `FieldPlacesTest` (each refusal throws/marks broken with the field's name in the message): `it refuses shared on a resource field`, `it refuses translatable on a resource field`, `it refuses aside on a content type field`, `it refuses unique on a content type field`, `it refuses disabled on a content type field`, `it marks a theme broken for aside, unique, shared, searchable or disabled` (fixture manifests in `tests/fixtures/themes`), `it refuses shared, translatable, unique, searchable, a relationship field or a link field in a page form`, `it accepts every method where it applies` (one declaration per place, no exception).
  - `HelperTextTest`: `it draws the helper text for every field kind` (a dataset of every kind in a resource form: the hint text appears once in the field's `data-test="field-<name>"` element).
  - Themes (`tests/Feature/Themes`, add to the settings test file): `it labels a setting from the site's hata_content line` (`workbench/lang/en/hata_content.php` gets `fields.phone`, the page shows it); `it returns a setting's default while nothing is stored` (`theme('accent')` = the default; after saving, the stored value); `it shows a setting's default in the form`.
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/Forms tests/Feature/Resources tests/Feature/Content tests/Feature/Themes tests/Feature/Pages tests/Feature/Localization`: PASS; pint; `composer types:check`.
- [ ] **Step 5: Commit** Hata (code, `dist/`, specs, decision 97) "Add default(), placeholder() and disabled(); draw helperText() for every field; refuse methods where they do not apply; label theme settings from hata_content"; commit the demo separately.

**What to click (owner):** the company profile page (country starts at Ukraine on a fresh row, the toggle on, placeholders in name and phone, VAT greyed with its hint below); a hint under a select, a toggle, a media picker and the rich editor in a resource form; the equipment form still saves; a theme's settings page (labels, hints).

### Task 4: Searchable selects

**Files:**
- Create: `resources/views/components/admin/searchable-select.blade.php`, `resources/js/searchable-select.js`, `tests/Feature/Forms/SearchableSelectTest.php`
- Modify: `resources/js/app.js` (`Alpine.data('searchableSelect', …)`), `src/Forms/Components/Select.php` (`searchable()`, `searchableInList()`, `$searchableOptions`; `problemIn()` for `searchableInList()` as for `searchable()`), `src/Forms/Components/Relationships/BelongsToSelect.php` (`from()` carries it), `resources/lang/{en,uk}/forms.php` (`search`, `nothing_found`), the wrapped call sites: `resources/views/partials/admin/content/fields/select.blade.php`, `resources/views/partials/admin/resources/fields/belongs-to.blade.php` (select mode), `resources/views/partials/admin/content/entry-form.blade.php` (parent, author, language), `resources/views/partials/admin/lists/filters.blade.php`, `resources/views/partials/admin/content/fields/link-editor.blade.php`, `resources/views/partials/admin/content/placement-card.blade.php`, `resources/views/livewire/admin/settings/sections/{site,languages,mail}.blade.php` (time zone, languages, the selects that grow), `resources/views/livewire/admin/users/index.blade.php` (role filter), `resources/views/livewire/settings/language.blade.php`; the builder greps `flux:select` for others that grow
- Docs: `docs/specs/forms.md` (common API: `searchable()` is the index "on every field but `Select`", `Select::searchableInList()`; the Select section: `searchable()`, the threshold, the keys; "Not yet in Hata" row removed), `docs/specs/content.md` and `docs/specs/resources.md` (wherever a `Select`'s `searchable()` means the index), `docs/specs/package.md` → a new "What changed for v0.11.0" with "`Select::searchable()` now means the dropdown search; use `searchableInList()` for the list's search", `docs/decisions.md` decision **98** "`Select::searchable()` is the dropdown search, automatic above seven options; the search index is `searchableInList()`" + CLAUDE.md index line 98

**Interfaces:**
- Consumes: the field views of Task 3 (helper text and placeholder already in the select view; the placeholder is the empty option's label in the dropdown too).
- Produces: `Select::searchable(bool $condition = true): static` (sets `public ?bool $searchableOptions`), `Select::searchableInList(): static` (sets `Field::$isSearchable`); Blade `<x-hata::admin.searchable-select :searchable="bool|null">` wrapping one `<flux:select>`; Alpine `searchableSelect({ searchable: bool|null, threshold: 7, texts: {search, nothingFound} })`; rendered marker `data-searchable="auto|on|off"`.

- [ ] **Step 1: Implement** the component (reads the native select's options; trigger button styled like Flux's input, `aria-haspopup="listbox"`, `aria-expanded`; popover with a search input and a `role="listbox"` list; filter `label.toLocaleLowerCase().includes(term.toLocaleLowerCase())`; ↑/↓/Home/End/Enter/Esc; the chosen option checked; "Nothing found"; on a choice `select.value = v; select.dispatchEvent(new Event('input', {bubbles: true})); select.dispatchEvent(new Event('change', {bubbles: true}))`; a `MutationObserver` on the select re-reads options; below the threshold with `searchable` null, or `false`, nothing is drawn; the native select is visually hidden (not `display:none`), stays focusable through the trigger, and `disabled` follows it). Wrap the call sites.
- [ ] **Step 2: Build** `npm run build`; republish the demo's assets. Record `app.js`'s gzip size before/after in the commit message (target: under +3 KB).
- [ ] **Step 3: Write the tests** `SearchableSelectTest`:
  - `it enhances a select with more than seven options` (render the component with 8 options: `data-searchable="auto"` and `x-data="searchableSelect(`).
  - `it leaves a select of seven options native` (7 options: the wrapper still renders, `data-searchable="auto"`, and the Alpine config carries `threshold: 7`; the decision is client-side — assert the server output does not force `on`).
  - `it forces the search on and off` (`Select::make('x')->options([...2])->searchable()` → `data-searchable="on"`; `->searchable(false)` with 20 options → `off`).
  - `it keeps a select's value in the search index only with searchableInList` (content type: `Select::make('size')->searchable()` → `searchableFields()` excludes it; `->searchableInList()` includes it; a resource with `searchableInList()` on a model without `Searchable` is refused).
  - `it carries searchable onto a relationship select` (`Select::make('maker_id')->searchable(false)->relationship('maker')` → the field's `searchableOptions === false`).
  - `it keeps wire:model on the native select` (the rendered `<select` still holds `wire:model="data.size"`).
  - `it wraps the long selects of the admin` (the entry form's parent select and the list filters render `data-searchable`).
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/Forms tests/Feature/Resources tests/Feature/Content tests/Feature/Admin tests/Feature/Localization`: PASS; pint; `composer types:check`.
- [ ] **Step 5: Commit** "Searchable selects: Select::searchable() is the dropdown search, automatic above seven options; searchableInList() keeps a value in the search index".

**What to click (owner):** the company profile's country (type "укр" and "ukr", arrows, Enter, Esc, "Nothing found"), the legal form (3 options: native); a content record's parent and author; the content list's filters; the language picker in Settings → Language (it still navigates); the time zone in Settings → Site; a select inside a modal (the placement card); dark mode; a phone width (the list keeps a usable height).

### Task 5: Docs, website guide, release check

**Files:**
- Modify: `docs/specs/forms.md` (a final read: "A first example" also shows a page form; "Cost per request" gets the page form; "Tests" lists the new files), `docs/specs/hata-pages.md` (cost; tests), `docs/specs/package.md` ("What changed for v0.11.0": page forms, the three methods, refusals that may now stop a site's code, `fill()` → `stateFor()` on `ResourceForm`, `hata::resources.form.*` keys moved to `hata::forms.*`, the Alpine `resourceForm` → `adminForm`; "Extension API": a page form), `website/src/content/docs/data/forms.md` (a section "A form on a Hata page" with the company profile example, `default()`/`placeholder()`/`disabled()`, searchable selects), `website/src/content/docs/data/resources-and-pages.md` (link to it), `README.md` (only if it lists form features), CLAUDE.md (the "Hata pages" and "Forms core" bullets final; Flux section unchanged)
- Test: none new.

**Interfaces:**
- Consumes: everything above. Produces: the release state.

- [ ] **Step 1: Write** the docs above; check every method name and signature in the docs against the code (`grep -n "public function" src/Forms/Form.php src/Forms/Components/Field.php src/Forms/Components/Select.php`).
- [ ] **Step 2: Build the website** `cd website && npm run build`: passes; `/data/forms` and `/reference/forms` exist.
- [ ] **Step 3: Run the full suite** `composer test` (pint --test, phpstan, pest; SQLite), then the suite on MySQL and PostgreSQL one at a time as CI does: all green. The `dist/` freshness: `npm run build && git status dist/` clean.
- [ ] **Step 4: Commit** "Document the forms release: page forms, field methods, searchable selects".
- [ ] **Step 5: Report** to the owner: the branch `forms-release` ready to merge; after the merge and push, tag `v0.11.0` (memory: I create and push the tag myself after merged, pushed work).

---

## Self-review

- **Coverage:** design 4.1–4.3 → Task 1 (definition, concern, ResourceForm split) and Task 2 (bound `getState()`, `toHtml()`, `recordMediaUsages()`); 4.4 → Task 3 (theme and content get the field-level changes only); 5 → Task 2; 6.1–6.3 → Tasks 1–2; 7 → Task 4; 8.1–8.6 → Task 3; 9 → Task 1's query test, Task 2's picker query test, Task 4's size check; 11 → decisions 96/97/98 in Tasks 2/3/4; the demo → Tasks 2–4.
- **Types across tasks:** `Form::stateFor(array|Model|null): array` (T1) is what `fill()` (T1) and the default fill (T2, T3) use; `fieldReadOnly(Field): bool` (T1) gains `isDisabled()` (T3); `problemIn(FormPlace): ?string` (T3) is called by `Form::make()` for `FormPlace::Page` (T3, after T2's page forms exist) and extended by `Select` (T4); `searchableOptions` (T4) is carried by `BelongsToSelect::from()` like the T3 properties.
- **Order:** T2's demo omits the T3 methods and T4's automatic search, then gains them; no task uses an interface a later task produces.
