<?php

namespace Hata\Forms;

use BackedEnum;
use Closure;
use DateTimeInterface;
use Hata\Contracts\UsesMedia;
use Hata\Forms\Components\Builder;
use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\Contracts\Container;
use Hata\Forms\Components\DatePicker;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\RowsField;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Tabs;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Concerns\InteractsWithForm;
use Hata\Models\MediaUsage;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Content\BodySanitizer;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Localization\Language;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Illuminate\Validation\NestedRules;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Component;
use LogicException;
use WeakMap;

/**
 * A form: its components (fields and containers: `Section`s, `Tabs` whose tabs hold fields, sections and further tabs,
 * any `Container`; walked by `Schema`) and its place, the cards of its two columns, the validation rules
 * of its values keyed by their place in the component's state (`data.<name>`), the labels, the form state from
 * stored values (`stateFor()`) and back (`dehydrate()`), and the media its values refer to. All of it is code; none
 * of it runs a query.
 *
 * Bound to a Livewire component (`livewire()`), it fills the component's `data` (`fill()`), gives its validated stored
 * values (`getState()`) and draws itself (`toHtml()`, `{{ $this->form }}` in a Hata page's view); the component side
 * is `Hata\Forms\Concerns\InteractsWithForm`. `Hata\Resources\ResourceForm` extends it with what needs a model.
 */
class Form implements Htmlable
{
    /**
     * The component property that holds a form's state by default.
     */
    public const string STATE_PATH = 'data';

    /**
     * The component property that holds this form's state (`statePath()`): `data`, or a second form's own (a
     * dashboard's filters form keeps its state in `filters`).
     */
    private string $statePath = self::STATE_PATH;

    /**
     * @var list<Field|Container>
     */
    private array $components = [];

    /**
     * Every field, in order, those of the sections and tabs in their place; laid out by `bind()`.
     *
     * @var list<Field>|null
     */
    protected ?array $fields = null;

    /**
     * @var array{main: list<Field|Container>, side: list<Field|Container>, modal: list<Field|Container>}|null
     */
    protected ?array $layout = null;

    /**
     * @var (Closure(Field): string)|null
     */
    private ?Closure $label = null;

    /**
     * @var (Closure(Placeholder): ?string)|null
     */
    private ?Closure $heading = null;

    /**
     * @var (Closure(Field): string)|null
     */
    private ?Closure $labelKey = null;

    /**
     * @var (Closure(string): string)|null
     */
    private ?Closure $optionLabel = null;

    /**
     * @var (Closure(): list<Language>)|null
     */
    private ?Closure $languages = null;

    private ?Component $livewire = null;

    /**
     * What the bound form's `Placeholder` views are told about it, read when the form is drawn.
     *
     * @var (Closure(): ?FormContext)|null
     */
    private ?Closure $context = null;

    /**
     * The components in whose request `getState()` passed, so the form can tell the browser it was saved.
     *
     * @var WeakMap<Component, true>|null
     */
    private static ?WeakMap $taken = null;

    /**
     * @param  array<mixed>  $components  fields, sections, tabs and other containers
     *
     * @throws InvalidArgumentException when an item is none of those (a `Tab` sits only in `Tabs`)
     */
    public function __construct(array $components, public readonly FormPlace $place)
    {
        $this->components = Schema::components($components, 'A '.$place->value.' form');

        self::ensureOneTabsPerQueryKey($this->components, $place);
    }

    /**
     * Two `Tabs` keeping their open tab under one query string key would overwrite each other in the address.
     *
     * @param  list<Field|Container>  $components
     *
     * @throws InvalidArgumentException when two `Tabs` of the form (nested ones too) persist under one key
     */
    private static function ensureOneTabsPerQueryKey(array $components, FormPlace $place): void
    {
        $taken = [];

        foreach (Schema::containers($components) as $component) {
            if (! $component instanceof Tabs || $component->queryKey === null) {
                continue;
            }

            if (isset($taken[$component->queryKey])) {
                throw new InvalidArgumentException("A {$place->value} form holds two tabs that keep the open tab under the query string key [{$component->queryKey}] (the tabs [{$taken[$component->queryKey]->displayName()}] and [{$component->displayName()}]). Give one of them another key: persistTabInQueryString('…').");
            }

            $taken[$component->queryKey] = $component;
        }
    }

    /**
     * A form of the components, by default a Hata page's (a subclass builds its own: `ResourceForm::for()`). Refuses
     * a field declared with what the place does not apply (`Field::problemIn()`), naming it as a field of `$owner`
     * (`the page [company-profile]`; by default `a <place> form`).
     *
     * @param  array<mixed>  $components  fields, sections and tabs
     *
     * @throws InvalidArgumentException when an item is none of those, or a field (in a tab too) does not apply here
     */
    public static function make(array $components, FormPlace $place = FormPlace::Page, ?string $owner = null): self
    {
        $form = new self($components, $place);

        foreach ($form->declaredFields() as $field) {
            $problem = $field->problemIn($place);

            if ($problem !== null) {
                throw new InvalidArgumentException("The field [{$field->name}] of ".($owner ?? "a {$place->value} form")." {$problem}");
            }
        }

        foreach (Schema::containers($form->components) as $section) {
            // only a record's form page and a page have a header to open a dialog from (<x-hata::admin.page-header>)
            if ($section instanceof Section && $section->isInModal() && ! in_array($place, [FormPlace::Resource, FormPlace::ContentType, FormPlace::Page], true)) {
                throw new InvalidArgumentException("The section [{$section->labelKey}] of ".($owner ?? "a {$place->value} form").' uses inModal(): only a resource\'s, a content type\'s or a page\'s section opens in a dialog from the page header. Remove inModal().');
            }
        }

        if ($place === FormPlace::ThemeSettings) {
            foreach (Schema::containers($form->components) as $section) {
                // as `Field::problemIn()` refuses them on a field: a theme's settings draw every field, one under another
                if ($section instanceof Section && ($section->declaresJsVisibility() || $section->columns !== [])) {
                    throw new InvalidArgumentException("The section [{$section->labelKey}] of ".($owner ?? "a {$place->value} form").' uses visibleJs(), hiddenJs() or columns(): only a resource\'s, a content type\'s or a page\'s section may. Remove them.');
                }
            }
        }

        return $form;
    }

    /**
     * How the fields' labels and the `Placeholder`s' headings are read; by default each field's own `labelText()`
     * and `heading()`. `$labelKey` gives the translation key a field's label is read from, under which a list's items
     * are named (`labelKeyFor()`); by default the field's own (`Field::ownLabelKey()`).
     *
     * @param  Closure(Field): string  $label
     * @param  (Closure(Placeholder): ?string)|null  $heading
     * @param  (Closure(Field): string)|null  $labelKey
     */
    public function labelsUsing(Closure $label, ?Closure $heading = null, ?Closure $labelKey = null): static
    {
        $this->label = $label;
        $this->heading = $heading;
        $this->labelKey = $labelKey;

        return $this;
    }

    /**
     * How a `Select`'s option labels are read, for a form whose labels are not the site's translations (a theme's
     * settings read `theme::` lines from the theme's own files); by default the select view translates them.
     *
     * @param  Closure(string): string  $label
     */
    public function optionLabelsUsing(Closure $label): static
    {
        $this->optionLabel = $label;

        return $this;
    }

    /**
     * The option label reader set by `optionLabelsUsing()`, null when the select view translates them itself.
     *
     * @return (Closure(string): string)|null
     */
    public function optionLabels(): ?Closure
    {
        return $this->optionLabel;
    }

    /**
     * The fields and containers as they were given.
     *
     * @return list<Field|Container>
     */
    public function components(): array
    {
        return $this->components;
    }

    /**
     * Every field as it was given, those of the sections and of every tab (nested ones too) in their place, without
     * laying the form out.
     *
     * @return list<Field>
     */
    public function declaredFields(): array
    {
        return Schema::fields($this->components);
    }

    /**
     * Every field, in order, those of the sections and tabs in their place.
     *
     * @return list<Field>
     */
    public function fields(): array
    {
        $this->bind();

        return $this->fields ?? [];
    }

    /**
     * The fields that hold a value in the form's state (not a `Placeholder`, which is only drawn): the rules, the
     * state and the stored values read these.
     *
     * @return list<Field>
     */
    public function valueFields(): array
    {
        return array_values(array_filter($this->fields(), fn (Field $field): bool => $field->holdsValue()));
    }

    public function field(string $name): ?Field
    {
        foreach ($this->fields() as $field) {
            if ($field->name === $name) {
                return $field;
            }
        }

        return null;
    }

    /**
     * The fields, sections and tabs of the main column, the fields and sections of the side one (`aside()`) and the
     * sections opened in a dialog (`inModal()`, `modal`), in order; a tab without the fields the form does not keep, and without the tabs or sections left empty.
     *
     * @return array{main: list<Field|Container>, side: list<Field|Container>, modal: list<Field|Container>}
     */
    public function layout(): array
    {
        $this->bind();

        return $this->layout ?? ['main' => [], 'side' => [], 'modal' => []];
    }

    /**
     * The cards of one column, in order (`Schema::groups()`): each container is one, drawn through its own view, and
     * the fields between containers share a card without a heading. `modal` holds the `inModal()` sections, each
     * drawn in a flyout opened from the page header.
     *
     * @param  'main'|'side'|'modal'  $column
     * @return list<array{container: Container|null, fields: list<Field>}>
     */
    public function groups(string $column): array
    {
        return Schema::groups($this->layout()[$column]);
    }

    /**
     * Each field inside tabs, by name, with the ids of the tabs it sits in, outer to inner (`['price' => ['prices']]`,
     * `['d' => ['y', 'z']]`); a field outside every tab is not listed. Read from the laid-out form, code only.
     *
     * @return array<string, list<string>>
     */
    public function tabPaths(): array
    {
        return Schema::tabPaths($this->layout()['main']);
    }

    /**
     * The number of errors of each tab after a failed save (one per error key, so a field with two messages counts
     * once and each repeater row's field once), by its tab path joined with `.` (`['y' => 1, 'y.z' => 1]`:
     * a nested tab's errors count into its outer tab too); a tab without errors is not listed. An error counts for
     * the field its key names (`data.<name>`, a repeater row's `data.<name>.0.city` too). Code only.
     *
     * @return array<string, int>
     */
    public function tabErrors(MessageBag $errors): array
    {
        if ($errors->isEmpty()) {
            return [];
        }

        $paths = $this->tabPaths();
        $counts = [];

        foreach ($errors->keys() as $key) {
            if (! str_starts_with($key, $this->statePath.'.')) {
                continue;
            }

            // the field whose name the key starts with (`data.specs.color.0` is `specs.color`'s, a dotted name too)
            $rest = Str::after($key, $this->statePath.'.');
            $name = explode('.', $rest, 2)[0];

            while (! isset($paths[$name]) && strlen($name) < strlen($rest)) {
                $next = strpos($rest, '.', strlen($name) + 1);
                $name = $next === false ? $rest : substr($rest, 0, $next);
            }

            if (! isset($paths[$name])) {
                continue;
            }

            $path = [];

            foreach ($paths[$name] as $id) {
                $path[] = $id;
                $joined = implode('.', $path);
                $counts[$joined] = ($counts[$joined] ?? 0) + 1;
            }
        }

        return $counts;
    }

    /**
     * The names of the fields holding rich text: the editors, and the lists whose items may hold one
     * (`RowsField::holdsRichText()`). Their editors report their own changes to the leave-page warning, and the form
     * mounts the editors' image picker when there is any.
     *
     * @return list<string>
     */
    public function richTextNames(): array
    {
        return array_values(array_map(
            fn (Field $field): string => $field->name,
            array_filter($this->fields(), fn (Field $field): bool => $field instanceof RichEditor || ($field instanceof RowsField && $field->holdsRichText())),
        ));
    }

    /**
     * The names of the form's own rich text fields (not those in a list's items), which the leave-page warning leaves
     * out of its comparison: an editor's HTML is not compared, its edits are reported.
     *
     * @return list<string>
     */
    public function editorNames(): array
    {
        return array_values(array_map(
            fn (Field $field): string => $field->name,
            array_filter($this->fields(), fn (Field $field): bool => $field instanceof RichEditor),
        ));
    }

    public function labelFor(Field $field): string
    {
        return $this->label !== null ? ($this->label)($field) : $field->labelText();
    }

    /**
     * The translation key the field's label is read from in this form (`hata_resources.<key>.fields.<name>` in a
     * resource's), under which a list's items' labels are (`<key>.fields.<name>` for a repeater's rows,
     * `<key>.blocks.<block>.label` and `<key>.blocks.<block>.fields.<name>` for a builder's blocks); the line itself
     * may then be a group whose `label` is the field's own.
     */
    public function labelKeyFor(Field $field): string
    {
        return $this->labelKey !== null ? ($this->labelKey)($field) : $field->ownLabelKey();
    }

    /**
     * The content languages a `translatable()` field holds a value for, the default one first (the site's content
     * languages, read once per request by `ContentLocales`), or those `languagesUsing()` gives.
     *
     * @return list<Language>
     */
    public function languages(): array
    {
        return $this->languages !== null ? ($this->languages)() : app(ContentLocales::class)->all();
    }

    /**
     * Narrows the languages a `translatable()` field of this form holds a value for (the default one first), e.g. the
     * active ones only (`fn () => app(ContentLocales::class)->active()`): the form draws, validates, fills and gives
     * back those languages only, so a value of another language is the page's to keep.
     *
     * @param  Closure(): list<Language>  $languages
     */
    public function languagesUsing(Closure $languages): static
    {
        $this->languages = $languages;

        return $this;
    }

    /**
     * A `translatable()` field's label for one language's input: "<label> · <language>".
     */
    public function languageLabel(Field $field, Language $language): string
    {
        return __('hata::forms.in_language', ['label' => $this->labelFor($field), 'language' => $language->native]);
    }

    /**
     * The heading above a Placeholder; none with `label(false)`, whatever the owner's translations name the field.
     */
    public function headingFor(Placeholder $field): ?string
    {
        if ($field->isLabelHidden) {
            return null;
        }

        return $this->heading !== null ? ($this->heading)($field) : $field->heading();
    }

    /**
     * Whether the field is disabled in the form of the record (null on a create form or a page form), with the
     * context given or else the bound form's.
     */
    public function isFieldDisabled(Field $field, ?Model $record = null, ?FormContext $context = null): bool
    {
        return $field->isDisabled($record, $this->contextOr($context));
    }

    /**
     * The context given, else the bound form's (null for a form bound without one, or not bound).
     */
    protected function contextOr(?FormContext $context): ?FormContext
    {
        return $context ?? ($this->context !== null ? ($this->context)() : null);
    }

    /**
     * Whether the field is left out of the form of the record (`hidden()`/`visible()`, or an attribute the context
     * fixes: `FormContext::$fixed`), with the context given or else the bound form's.
     */
    public function isFieldHidden(Field $field, ?Model $record = null, ?FormContext $context = null): bool
    {
        $context = $this->contextOr($context);

        // a field of an attribute the form may not set (a relation manager's tie to the parent) is not drawn, validated or saved
        if ($context !== null && $context->fixed !== [] && in_array($field->name, $context->fixed, true)) {
            return true;
        }

        return $field->declaresVisibility() && $field->isHidden($record, $context);
    }

    /**
     * The value fields that take their value from the form (neither disabled nor hidden in the form of the record).
     *
     * @return list<Field>
     */
    public function enabledValueFields(?Model $record = null, ?FormContext $context = null): array
    {
        return array_values(array_filter($this->valueFields(), fn (Field $field): bool => ! $this->isFieldDisabled($field, $record, $context) && ! $this->isFieldHidden($field, $record, $context)));
    }

    /**
     * The rules of the value fields that are neither disabled nor hidden, keyed by their place in the state
     * (`data.<name>`, and deeper for a field holding rows): a disabled or hidden field is never validated. A `translatable()` field's are per content
     * language (`data.<name>.<locale>`), `required` in the default language only: the others fall back to it. A
     * `required()` closure is asked here, with the form's operation; a `CheckboxList`'s items must be its options as
     * this form offers them (`CheckboxList::optionRule()`). A `Builder`'s blocks have one `Rule::forEach()`.
     *
     * @return array<string, list<mixed>|NestedRules>
     */
    public function rules(?Model $record = null, ?FormContext $context = null): array
    {
        $rules = [];
        $context = $this->contextOr($context);

        foreach ($this->enabledValueFields($record, $context) as $field) {
            $path = "{$this->statePath}.{$field->name}";
            $field = $field->resolvedFor($record, $context);

            if ($field instanceof Builder) {
                $field->labelledUnder($this->labelKeyFor($field));
            }

            if (! $field->isTranslatable) {
                $rules = [...$rules, ...$field->rulesAt($path)];

                if ($field instanceof CheckboxList) {
                    $rules = self::withOptionRules($rules, $path, $field->optionRules($record, $context));
                }

                if ($field instanceof Select && $field->disableOptionWhenCallback !== null) {
                    $rules[$path] = [...self::listAt($rules, $path), $field->disabledOptionRule($this->keptSelectValue($field, $record, $context), $record, $context)];
                }

                continue;
            }

            foreach ($this->languages() as $index => $language) {
                $at = $field->rulesAt("{$path}.{$language->code}");

                if ($field instanceof CheckboxList) {
                    $at = self::withOptionRules($at, "{$path}.{$language->code}", $field->optionRules($record, $context));
                }

                if ($index > 0) {
                    // only the default language is required; the rule sits after any `exclude_*` rule
                    $at["{$path}.{$language->code}"] = array_map(fn (mixed $rule): mixed => $rule === 'required' ? 'nullable' : $rule, self::listAt($at, "{$path}.{$language->code}"));
                }

                $rules = [...$rules, ...$at];
            }
        }

        return $rules;
    }

    /**
     * The rules with a `CheckboxList`'s option rules of this form in place of the ones `rulesAt()` gave without a
     * record: the list's last rule (its size) and each value's.
     *
     * @param  array<string, list<mixed>|NestedRules>  $rules
     * @param  array{Closure, Closure}  $optionRules
     * @return array<string, list<mixed>|NestedRules>
     */
    private static function withOptionRules(array $rules, string $path, array $optionRules): array
    {
        $list = self::listAt($rules, $path);
        array_pop($list);
        $rules[$path] = [...$list, $optionRules[0]];
        $rules["{$path}.*"] = [$optionRules[1]];

        return $rules;
    }

    /**
     * The list of rules at a path of the rules (none for a path without rules, or one whose rule is a builder's
     * `Rule::forEach()`).
     *
     * @param  array<string, list<mixed>|NestedRules>  $rules
     * @return list<mixed>
     */
    protected static function listAt(array $rules, string $path): array
    {
        $list = $rules[$path] ?? [];

        return is_array($list) ? $list : [];
    }

    /**
     * The labels of the values for the validation messages, keyed like the rules; with the form's state, the labels
     * of the values of its lists' items too (`data.content.2.data.title`), as their inputs name them.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, string>
     */
    public function attributeLabels(array $state = []): array
    {
        $labels = [];

        foreach ($this->valueFields() as $field) {
            if (! $field->isTranslatable) {
                $labels["{$this->statePath}.{$field->name}"] = $this->labelFor($field);

                if ($field instanceof RowsField && $state !== []) {
                    $labels = [...$labels, ...$field->attributeLabelsAt("{$this->statePath}.{$field->name}", array_key_exists($field->name, $state) ? $state[$field->name] : data_get($state, $field->name), $this->labelKeyFor($field))];
                }

                continue;
            }

            foreach ($this->languages() as $language) {
                $labels["{$this->statePath}.{$field->name}.{$language->code}"] = __('hata::forms.in_language_attribute', ['label' => $this->labelFor($field), 'language' => $language->native]);
            }
        }

        return $labels;
    }

    /**
     * The form state of stored values: a model's attributes (read through `storedValue()`) or an array's keys, each
     * through its field's `toForm()`. Where nothing is stored (no values, a new model without the attribute, a key the
     * array lacks) a field takes its `default()`, else its empty form value; a key the array holds as null stays empty.
     * A `translatable()` field's state is `locale => value` for every content language: with nothing stored for the
     * field (or a stored value that is not a map), the default language takes the `default()` and the others stay
     * empty, as they fall back to it; with a stored map, a language it lacks (one added since) stays empty too, so a
     * save never stores the default as that language's own value. A field with `formatStateUsing()` takes what its
     * closure gives of the stored value. A field `hidden()` in the form of the record (a saved model, else none) has no
     * key: its stored value never reaches the page's state, so never the browser (a save neither validates nor writes
     * it, and a disabled field's default on create is the server's, `SaveRecord`). Once the whole state is built
     * (`formState()`), each shown field's `afterStateHydrated()` runs on it, in form order.
     *
     * `$mutate` (a resource's `mutateFormDataBeforeFill()`) changes a saved model's stored values first: it gets the
     * shown fields' `field => stored value` and returns them changed; a key no field declares is dropped, a field's
     * key it leaves out comes up empty. Other stored values (an array, a new model) are not given to it.
     *
     * @param  array<string, mixed>|Model|null  $stored
     * @param  (Closure(array<string, mixed>): array<string, mixed>)|null  $mutate
     * @return array<string, mixed>
     */
    public function stateFor(array|Model|null $stored, ?Closure $mutate = null): array
    {
        $state = $this->formState($stored, $mutate);
        $record = $stored instanceof Model && $stored->exists ? $stored : null;
        $context = null;

        foreach ($this->valueFields() as $field) {
            if ($field->afterStateHydratedCallback === null || $this->isFieldHidden($field, $record)) {
                continue;
            }

            $field->callAfterStateHydrated($state, $record, $context ??= $this->contextOr(null));
        }

        return $state;
    }

    /**
     * The form state of stored values as `stateFor()` describes it, before the fields' `afterStateHydrated()`; a
     * subclass reshapes it here (`ResourceForm` nests a JSON column's fields), so the hooks see the state as the
     * component holds it. Public for a state that is no fill of a page (`TranslationState`'s), on which no hook runs.
     *
     * @param  array<string, mixed>|Model|null  $stored
     * @param  (Closure(array<string, mixed>): array<string, mixed>)|null  $mutate
     * @return array<string, mixed>
     */
    public function formState(array|Model|null $stored, ?Closure $mutate = null): array
    {
        $state = [];
        $record = $stored instanceof Model && $stored->exists ? $stored : null;
        $read = [];

        foreach ($this->valueFields() as $field) {
            if ($this->isFieldHidden($field, $record)) {
                continue;
            }

            $read[$field->name] = match (true) {
                $stored instanceof Model => $this->modelValue($field, $stored),
                is_array($stored) => [$stored[$field->name] ?? null, array_key_exists($field->name, $stored)],
                default => [null, false],
            };
        }

        if ($mutate !== null && $record !== null) {
            $mutated = $mutate(array_map(fn (array $value): mixed => $value[0], $read));

            foreach ($read as $name => $value) {
                $read[$name] = [$mutated[$name] ?? null, $value[1]];
            }
        }

        foreach ($this->valueFields() as $field) {
            if (! array_key_exists($field->name, $read)) {
                continue;
            }

            [$value, $isStored] = $read[$field->name];

            if ($field->formatStateCallback !== null) {
                $value = $field->formatState($value, $record, $this->contextOr(null));
            }

            $state[$field->name] = $field->isTranslatable ? $this->languageStateOf($field, $value, $isStored) : $field->formValueOf($value, $isStored);

            // A `confirmed()` input's second value starts empty, and is never stored.
            if ($field instanceof TextInput && $field->isConfirmed && ! $field->isTranslatable) {
                $state[$field->name.'_confirmation'] = '';
            }
        }

        return $state;
    }

    /**
     * A model's value of the field as `stateFor()` reads it, and whether it counts as stored: the attribute through
     * `storedValue()`, stored when the model is saved or holds the attribute. `ResourceForm` reads a relationship
     * `CheckboxList` from its relation instead.
     *
     * @return array{mixed, bool}
     */
    protected function modelValue(Field $field, Model $model): array
    {
        return [self::storedValue($model->getAttribute($field->name)), $model->exists || array_key_exists($field->name, $model->getAttributes())];
    }

    /**
     * A `translatable()` field's form state of its stored map: the form value of every content language; only the
     * default language of a field with no map stored takes the field's `default()`.
     *
     * @return array<string, mixed>
     */
    private function languageStateOf(Field $field, mixed $stored, bool $isStored): array
    {
        $isMap = is_array($stored) && $stored !== [] && ! array_is_list($stored);
        $map = $isMap ? $stored : [];
        $default = app(ContentLocales::class)->defaultCode();
        $state = [];

        foreach ($this->languages() as $language) {
            $state[$language->code] = $field->formValueOf($map[$language->code] ?? null, ($isStored && $isMap) || $language->code !== $default);
        }

        return $state;
    }

    /**
     * The values a field holds in the state or a stored value: a `translatable()` field's of every language in its
     * map, another's the one value.
     *
     * @return list<mixed>
     */
    private static function valuesOf(Field $field, mixed $value): array
    {
        if (! $field->isTranslatable) {
            return [$value];
        }

        return is_array($value) ? array_values($value) : [];
    }

    /**
     * The stored values of the state's value fields (each through its field's `toStorage()`: rich text cleaned, numbers
     * cast, empty → null; a `translatable()` field's per content language, kept as the map `locale => value`, other
     * keys dropped), for the keys the state holds; a disabled or hidden field is left out, whatever the state holds, and so is
     * one whose `dehydrated()` says no for its value; a `CheckboxList`'s disabled options keep their stored state
     * (`keptOptions()`); then `dehydrateStateUsing()` changes the stored value (per
     * language for a `translatable()` field). With a saved record, a `DatePicker` on the day the record already holds
     * is left out, so a time the attribute keeps is not cut to midnight. Before any of it, each of those fields'
     * `beforeStateDehydrated()` runs on the state (in form order), so what one sets is dehydrated as the field's value.
     *
     * @param  array<array-key, mixed>  $state
     * @return array<string, mixed>
     */
    public function dehydrate(array $state, ?Model $record = null, ?FormContext $context = null): array
    {
        $stored = [];
        $context = $this->contextOr($context);
        $fields = $this->enabledValueFields($record, $context);

        foreach ($fields as $field) {
            if ($field->beforeStateDehydratedCallback !== null && array_key_exists($field->name, $state)) {
                $field->callBeforeStateDehydrated($state, $record, $context);
            }
        }

        foreach ($fields as $field) {
            if (! array_key_exists($field->name, $state)) {
                continue;
            }

            if ($field instanceof CheckboxList && $field->disableOptionWhenCallback !== null && ! $field->savesRelationship()) {
                $state[$field->name] = $this->keptOptions($field, $state[$field->name], $record, $context);
            }

            if (! $field->isDehydrated($state[$field->name], $record, $context)) {
                continue;
            }

            if ($field->isTranslatable) {
                $given = is_array($state[$field->name]) ? $state[$field->name] : [];
                $stored[$field->name] = [];

                foreach ($this->languages() as $language) {
                    $stored[$field->name][$language->code] = $field->dehydrateState($field->toStorage($given[$language->code] ?? null), $record, $context);
                }

                continue;
            }

            $value = $field->dehydrateState($field->toStorage($state[$field->name]), $record, $context);

            if ($record !== null && $record->exists && $field instanceof DatePicker && $value !== null && DatePicker::dayOf($record->getAttribute($field->name)) === $value) {
                continue;
            }

            $stored[$field->name] = $value;
        }

        return $stored;
    }

    /**
     * A `CheckboxList`'s values as a save keeps them (`CheckboxList::keepDisabled()`): its disabled options keep the
     * state stored before, which is the saved record's (`storedStateOf()`), else what the bound page form was filled
     * with (`fill()` keeps it in the component's locked `formStored`), else nothing (a new record never gets a disabled
     * option). Per content language for a `translatable()` list.
     */
    protected function keptOptions(CheckboxList $field, mixed $state, ?Model $record, ?FormContext $context): mixed
    {
        $saved = $record !== null && $record->exists ? $record : null;
        $options = $field->getOptions($saved, $context);
        $stored = fn (): mixed => $saved !== null
            ? $field->formatState($this->modelValue($field, $saved)[0], $saved, $context)
            : $this->filledState($field->name);

        if (! $field->isTranslatable) {
            return $field->keepDisabled($state, $stored, $options, $saved, $context);
        }

        $kept = [];

        foreach (is_array($state) ? $state : [] as $locale => $value) {
            $kept[$locale] = $field->keepDisabled($value, function () use ($stored, $locale): mixed {
                $map = $stored();

                return is_array($map) ? ($map[$locale] ?? []) : [];
            }, $options, $saved, $context);
        }

        return $kept;
    }

    /**
     * The value a `Select` with disabled options started with, which a save may keep though it is disabled: the saved
     * record's (through `formatStateUsing()`), else what the bound page form was filled with (`formStored`).
     */
    protected function keptSelectValue(Select $field, ?Model $record, ?FormContext $context): mixed
    {
        if ($record !== null && $record->exists) {
            return $field->toForm($field->formatState($this->modelValue($field, $record)[0], $record, $context));
        }

        return $this->filledState($field->name);
    }

    /**
     * The value a bound component's form was last filled with for the field (`fill()`), kept in its locked
     * `formStored`; null when the form is not bound or kept nothing for the field.
     */
    protected function filledState(string $name): mixed
    {
        $component = $this->livewire;

        if ($component === null || ! property_exists($component, 'formStored') || ! is_array($component->formStored)) {
            return null;
        }

        return $component->formStored[$name] ?? null;
    }

    /**
     * Validates the state against the rules, with the fields' labels, then gives its stored values.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     *
     * @throws ValidationException keyed `data.<name>`
     */
    public function validateState(array $state, ?Model $record = null): array
    {
        // a root with a dot (an action's `mountedActionsData.0`) is a nested path, as the rules' keys read it
        $data = [];
        data_set($data, $this->statePath, $state);
        $validated = Validator::make($data, $this->rules($record), [], $this->attributeLabels($state))->validate();
        $values = data_get($validated, $this->statePath);

        return $this->dehydrate(is_array($values) ? $values : [], $record);
    }

    /**
     * The media files the state's pickers hold (not the images in rich text, a list's items' included), in order, once
     * each; only the fields `$keep` accepts when given.
     *
     * @param  array<string, mixed>  $state
     * @param  (Closure(Field): bool)|null  $keep
     * @return list<int>
     */
    public function mediaIds(array $state, ?Closure $keep = null): array
    {
        $ids = [];

        foreach ($this->fields() as $field) {
            if ($field->holdsMedia() && ! $field instanceof RichEditor && ($keep === null || $keep($field))) {
                foreach (self::valuesOf($field, $state[$field->name] ?? null) as $value) {
                    $ids = [...$ids, ...($field instanceof RowsField ? $field->pickerMediaIds($value) : $field->mediaIds($value))];
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * The media files of the images in the state's rich text (a list's items' included), in order, once each.
     *
     * @param  array<string, mixed>  $state
     * @return list<int>
     */
    public function editorImageIds(array $state): array
    {
        $sanitizer = app(BodySanitizer::class);
        $ids = [];

        foreach ($this->fields() as $field) {
            if (! $field instanceof RichEditor && ! $field instanceof RowsField) {
                continue;
            }

            foreach (self::valuesOf($field, $state[$field->name] ?? null) as $value) {
                if ($field instanceof RowsField) {
                    $ids = [...$ids, ...$field->editorImageIds($value)];
                } elseif (is_string($value)) {
                    $ids = [...$ids, ...$sanitizer->mediaIds($value)];
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * An attribute as the fields store it: a cast date as `Y-m-d`, a backed enum as its value.
     */
    public static function storedValue(mixed $value): mixed
    {
        return match (true) {
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            $value instanceof BackedEnum => $value->value,
            default => $value,
        };
    }

    /**
     * `MediaUsage::sync()` for each media field of the form whose name is in the stored values (`getState()`'s), so
     * the media library names the owner, links to it and empties its value when a file is deleted (an owner that
     * implements `UsesMedia`; another is only counted as using it). Two queries per
     * media field (the stale usages deleted, the kept ones read) and one insert per new file; for a page that stores
     * its form into a model of its own.
     *
     * @param  array<string, mixed>  $stored
     */
    public function recordMediaUsages(Model $owner, array $stored): void
    {
        foreach ($this->valueFields() as $field) {
            if ($field->holdsMedia() && array_key_exists($field->name, $stored)) {
                $ids = [];

                foreach (self::valuesOf($field, $stored[$field->name]) as $value) {
                    $ids = [...$ids, ...$field->mediaIds($value)];
                }

                MediaUsage::sync($owner, $field->name, array_values(array_unique($ids)));
            }
        }
    }

    /**
     * The component property the form's state is kept in (Filament's `statePath()`): `data` by default; a second form
     * of a component keeps its own (a dashboard's filters form, `filters`). Its rules, labels and errors are keyed
     * under it (`filters.<name>`), and the field views bind their inputs to it.
     */
    public function statePath(string $root): static
    {
        $this->statePath = $root;

        return $this;
    }

    public function getStatePath(): string
    {
        return $this->statePath;
    }

    /**
     * A copy of the form bound to the component whose state (`getStatePath()`) it fills, and what its `Placeholder` views are told.
     *
     * @param  (Closure(): ?FormContext)|null  $context
     */
    public function livewire(Component $component, ?Closure $context = null): static
    {
        $form = clone $this;
        $form->livewire = $component;
        $form->context = $context;

        return $form;
    }

    /**
     * @throws LogicException when the form is not bound to a component
     */
    public function getLivewire(): Component
    {
        return $this->livewire ?? throw new LogicException('The form is not bound to a Livewire component: reach it through $this->form.');
    }

    /**
     * Sets the bound component's `data` to the form state of the stored values (`stateFor()`, with `$mutate` on a
     * saved model's), and its folded items (`HasRows`) to those that start folded (`foldedRowsOf()`).
     *
     * @param  array<string, mixed>|Model|null  $state
     * @param  (Closure(array<string, mixed>): array<string, mixed>)|null  $mutate
     *
     * @throws LogicException when the form is not bound to a component
     */
    public function fill(array|Model|null $state = null, ?Closure $mutate = null): static
    {
        $component = $this->getLivewire();
        $filled = $this->stateFor($state, $mutate);
        data_set($component, $this->statePath, $filled);

        // What a disabled option keeps on the next save of a page form (`keptOptions()`, `keptSelectValue()`), out of the browser's reach.
        if ($this->statePath === self::STATE_PATH && property_exists($component, 'formStored')) {
            $kept = [];

            foreach ($this->valueFields() as $field) {
                if ($field instanceof CheckboxList && $field->disableOptionWhenCallback !== null && ! $field->savesRelationship()) {
                    $kept[$field->name] = $filled[$field->name] ?? [];
                }

                if ($field instanceof Select && $field->disableOptionWhenCallback !== null) {
                    $kept[$field->name] = $filled[$field->name] ?? '';
                }
            }

            $component->formStored = $kept;
        }

        // the page form starts its folded items anew (`HasRows`); a second form (an action's) adds its own, by item key
        if (property_exists($component, 'foldedRows')) {
            $component->foldedRows = [...($this->statePath === self::STATE_PATH ? [] : $component->foldedRows), ...$this->foldedRowsOf($filled)];
        }

        if ($this->statePath === self::STATE_PATH && property_exists($component, 'keptRows')) {
            $component->keptRows = $this->keptRowsOf($filled);
        }

        return $this;
    }

    /**
     * The items a form filled with this state starts with folded (`HasRows`): every item of a `collapsed()` list, and
     * every row of a list inside an item.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, true>
     */
    public function foldedRowsOf(array $state): array
    {
        $folded = [];

        foreach ($this->valueFields() as $field) {
            if ($field instanceof RowsField) {
                $value = self::listValue($state, $field->name);
                $keys = [
                    ...($field->startsCollapsed ? array_column($field->items($value), RowsField::ROW_KEY) : []),
                    ...$field->nestedKeys($value),
                ];

                foreach ($keys as $key) {
                    $folded[$key] = true;
                }
            }
        }

        return $folded;
    }

    /**
     * Every item key of the state's lists, their nested rows' included.
     *
     * @param  array<string, mixed>  $state
     * @return list<string>
     */
    public function rowKeysOf(array $state): array
    {
        $keys = [];

        foreach ($this->valueFields() as $field) {
            if ($field instanceof RowsField) {
                $value = self::listValue($state, $field->name);
                $keys = [...$keys, ...array_values(array_filter(array_column($field->items($value), RowsField::ROW_KEY), is_string(...))), ...$field->nestedKeys($value)];
            }
        }

        return $keys;
    }

    /**
     * The state of a form filled again with what it just saved, its lists' items keeping the keys they had in
     * `$before` (the state that was saved), by position, nested rows included (`RowsField::withKeysOf()`): a save
     * stores every item it is given, in order, so the editor's folded items stay folded and its open editors stay
     * mounted. Only for a refill after a save; any other fill gives new keys.
     *
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $before
     * @return array<string, mixed>
     */
    public function withRowKeysOf(array $state, array $before): array
    {
        foreach ($this->valueFields() as $field) {
            if (! $field instanceof RowsField) {
                continue;
            }

            $value = self::listValue($state, $field->name);

            if (! is_array($value)) {
                continue;
            }

            $items = $field->withKeysOf($value, self::listValue($before, $field->name));

            if (array_key_exists($field->name, $state)) {
                $state[$field->name] = $items;
            } else {
                data_set($state, $field->name, $items);
            }
        }

        return $state;
    }

    /**
     * The items of an unknown kind of the state's lists (a builder's block whose kind the code no longer declares), by
     * item key, without the key: what a form filled from storage holds, kept on the server (`HasRows::$keptRows`).
     *
     * @param  array<string, mixed>  $state
     * @return array<string, array<array-key, mixed>>
     */
    public function keptRowsOf(array $state): array
    {
        $kept = [];

        foreach ($this->valueFields() as $field) {
            if (! $field instanceof RowsField) {
                continue;
            }

            foreach ($field->items(self::listValue($state, $field->name)) as $item) {
                $key = $item[RowsField::ROW_KEY] ?? null;

                if ($field->fieldsOf($item) === null && is_string($key)) {
                    unset($item[RowsField::ROW_KEY]);
                    $kept[$key] = $item;
                }
            }
        }

        return $kept;
    }

    /**
     * The state with each list's items of an unknown kind taken from `$kept` (`keptRowsOf()` of the filled form) by
     * their key, as they were stored, and every other item of an unknown kind dropped: a block the browser made up or
     * changed is never saved, while a stored one keeps the place the editor moved it to.
     *
     * @param  array<string, mixed>  $state
     * @param  array<string, array<array-key, mixed>>  $kept
     * @return array<string, mixed>
     */
    public function withKeptRows(array $state, array $kept): array
    {
        foreach ($this->valueFields() as $field) {
            if (! $field instanceof RowsField) {
                continue;
            }

            $value = self::listValue($state, $field->name);

            if (! is_array($value)) {
                continue;
            }

            $items = [];

            foreach ($value as $item) {
                $key = is_array($item) ? ($item[RowsField::ROW_KEY] ?? null) : null;

                if (! is_array($item) || $field->fieldsOf($item) !== null) {
                    $items[] = $item;
                } elseif (is_string($key) && isset($kept[$key])) {
                    $items[] = [RowsField::ROW_KEY => $key, ...$kept[$key]];
                }
            }

            if (array_key_exists($field->name, $state)) {
                $state[$field->name] = $items;
            } else {
                data_set($state, $field->name, $items);
            }
        }

        return $state;
    }

    /**
     * A list field's value in a state: at its name, or along it for a name with a dot (`fields.content`).
     *
     * @param  array<string, mixed>  $state
     */
    private static function listValue(array $state, string $name): mixed
    {
        return array_key_exists($name, $state) ? $state[$name] : data_get($state, $name);
    }

    /**
     * The bound component's stored values, validated: the state in `data` checked against the form's rules (named by
     * the fields' labels), then each value field's `toStorage()` (rich text cleaned for the field's buttons, numbers
     * cast, empty → null); a `Placeholder` and any key the form does not declare are left out. Writes nothing. On
     * failure the browser is told to scroll to the first error (`record-form-invalid`) and the `ValidationException`
     * (keyed `data.<name>`) is thrown on, which Livewire puts on the fields and which stops the page's `save()`.
     *
     * @param  Model|null  $record  the record its rules' closures are given (an action's record)
     * @return array<string, mixed>
     *
     * @throws LogicException when the form is not bound to a component
     * @throws ValidationException
     */
    public function getState(?Model $record = null): array
    {
        $component = $this->getLivewire();
        $state = data_get($component, $this->statePath);

        if (is_array($state) && property_exists($component, 'keptRows')) {
            $state = $this->withKeptRows($state, $component->keptRows);
        }

        $own = $this->statePath === self::STATE_PATH;

        // Each save reports what is wrong now: errors of an earlier attempt that were fixed go away. A second form (an
        // action's) clears only its own, so the page form's errors stay as they are.
        if ($own) {
            $component->resetErrorBag();
        } else {
            // never with no key: Livewire's resetErrorBag([]) clears every error
            $keys = array_values(array_filter($component->getErrorBag()->keys(), fn (string $key): bool => str_starts_with($key, $this->statePath.'.')));

            if ($keys !== []) {
                $component->resetErrorBag($keys);
            }
        }

        try {
            $stored = $this->validateState(is_array($state) ? $state : [], $record);
        } catch (ValidationException $exception) {
            // the page form's: the browser scrolls to the first error (an action's errors show in its modal)
            if ($own) {
                $component->dispatch('record-form-invalid');
            }

            throw $exception;
        }

        // only the page form's save tells the browser the form was saved (its leave-page warning)
        if ($own) {
            self::$taken ??= new WeakMap;
            self::$taken[$component] = true;
        }

        return $stored;
    }

    /**
     * Whether `getState()` passed for the component in this request.
     */
    public static function stateTaken(Component $component): bool
    {
        return isset(self::$taken[$component]);
    }

    /**
     * The whole form of a Hata page, drawn during the bound component's render (the component uses
     * `InteractsWithForm`): `<form id="page-form" wire:submit="save">` with its cards in the main and side columns,
     * the sticky Save bar, the leave dialog and, with rich text, the detached image picker.
     *
     * @throws LogicException when the form is not bound to a component that interacts with it
     */
    public function toHtml(): string
    {
        $component = $this->getLivewire();

        if (! in_array(InteractsWithForm::class, class_uses_recursive($component), true)) {
            throw new LogicException('The component ['.$component::class.'] draws a form only with the InteractsWithForm trait.');
        }

        return view('hata::partials.admin.forms.form', [
            'form' => $this,
            'readOnly' => false,
            'record' => null,
            'context' => $this->context !== null ? ($this->context)() : null,
        ])->render();
    }

    /**
     * Lays the fields out once: the fields in order and the two columns.
     */
    protected function bind(): void
    {
        if ($this->fields === null) {
            $this->arrange();
        }
    }

    /**
     * Lays the components out into `fields` and `layout`: the fields `$keep` accepts (all by default), each checked
     * by `$check`; a container keeps what is left of its children, and one that held something but keeps nothing is
     * dropped (bottom-up, `Schema::narrow()`). A container drawn without some of what it held is a copy, the declared
     * one stays as it is; a kept tab keeps its declared id. A top-level component sent `aside()` goes to the side
     * column, a section sent `inModal()` to `modal` (aside or not).
     *
     * @param  (Closure(Field): bool)|null  $keep
     * @param  (Closure(Field): void)|null  $check
     */
    protected function arrange(?Closure $keep = null, ?Closure $check = null): void
    {
        $keep ??= fn (Field $field): bool => true;
        $check ??= function (Field $field): void {};
        $fields = [];
        $layout = ['main' => [], 'side' => [], 'modal' => []];

        foreach ($this->components as $item) {
            $kept = Schema::narrow($item, $keep, $check);

            if ($kept === null) {
                continue;
            }

            $fields = [...$fields, ...Schema::fields([$kept])];
            $layout[$kept instanceof Section && $kept->isInModal() ? 'modal' : (Schema::isAside($kept) ? 'side' : 'main')][] = $kept;
        }

        $this->fields = $fields;
        $this->layout = $layout;
    }
}
