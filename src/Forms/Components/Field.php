<?php

namespace Hata\Forms\Components;

use Closure;
use Hata\Actions\Action;
use Hata\Blocks\MenuLink;
use Hata\Forms\Components\Concerns\HasAfterStateUpdatedJs;
use Hata\Forms\Components\Concerns\HasJsVisibility;
use Hata\Forms\Components\Concerns\HasStateHooks;
use Hata\Forms\Components\Concerns\ResponsiveColumns;
use Hata\Forms\Form;
use Hata\Forms\FormPlace;
use Hata\Forms\Get;
use Hata\Forms\Set;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Evaluator;
use Hata\Support\Translation\VendorTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\NestedRules;
use InvalidArgumentException;
use ReflectionClass;
use ReflectionProperty;

/**
 * An extra field of a content type. Converts between the form value and the stored value.
 */
abstract class Field
{
    use HasAfterStateUpdatedJs;
    use HasJsVisibility;
    use HasStateHooks;

    public bool $isShared = false;

    public bool $isRequired = false;

    /**
     * `required()` given a closure, decided per form (`Evaluator::evaluate()`: `$operation`, `$record`, `$context`).
     */
    public ?Closure $requiredCondition = null;

    /**
     * Whether the value is written (`dehydrated()`); a closure decides per save (`$state`, `$operation`, `$record`).
     */
    public bool|Closure $dehydratedCondition = true;

    /**
     * Changes the stored value before it is written (`dehydrateStateUsing()`).
     */
    public ?Closure $dehydrateStateCallback = null;

    /**
     * Gives the form state of the stored value (`formatStateUsing()`).
     */
    public ?Closure $formatStateCallback = null;

    public bool $isSearchable = false;

    public bool $isTranslatable = false;

    /**
     * Drawn in the side column of a resource's form.
     */
    public bool $isAside = false;

    /**
     * The columns the field spans in its section's grid, per breakpoint (`columnSpan()`).
     *
     * @var array<string, int|string>
     */
    public array $columnSpan = [];

    public ?string $labelKey = null;

    /** Whether the label is drawn for screen readers only (`label(false)`). */
    public bool $isLabelHidden = false;

    public ?string $helperTextKey = null;

    /**
     * The actions drawn inside the field's input, at its end (`suffixAction()`).
     *
     * @var list<Action>
     */
    protected array $suffixActions = [];

    /**
     * The actions drawn beside the field's label (`hintAction()`).
     *
     * @var list<Action>
     */
    protected array $hintActions = [];

    /**
     * The stored-shape value a new form starts with (`default()`); a `Closure` is called when the form fills.
     */
    public mixed $defaultState = null;

    public bool $hasDefaultState = false;

    /**
     * Whether the field is drawn disabled and its value never taken from the request (`disabled()`).
     *
     * @var bool|(Closure(?Model, ?FormContext): bool)
     */
    public bool|Closure $disabledCondition = false;

    /**
     * Whether the field is left out of the form (`hidden()`): a bool, or a closure asked per form.
     */
    public bool|Closure $hiddenCondition = false;

    /**
     * Whether the field is in the form (`visible()`): a bool, or a closure asked per form.
     */
    public bool|Closure $visibleCondition = true;

    /**
     * Rules added with `rules()`, checked after the field's own.
     *
     * @var list<mixed>
     */
    protected array $addedRules = [];

    /**
     * Closures given to `rules()`, each returning a list of rules, called when the form's rules are built.
     *
     * @var list<Closure>
     */
    protected array $rulesCallbacks = [];

    final public function __construct(public readonly string $name) {}

    public static function make(string $name): static
    {
        return new static($name);
    }

    /**
     * The copied properties of each field class (`renamed()`): read once per class and process.
     *
     * @var array<class-string, list<ReflectionProperty>>
     */
    private static array $copiedProperties = [];

    /**
     * A copy of the field under another name, with everything set on it (a content type's own field put in the JSON
     * column that stores it: `gallery` as `fields.gallery`). The name is readonly, so the copy is a new field given the
     * others' values; the class's properties are listed once per process.
     */
    public function renamed(string $name): static
    {
        $copy = new static($name);

        foreach (self::$copiedProperties[static::class] ??= self::copiedProperties(static::class) as $property) {
            if ($property->isInitialized($this)) {
                $property->setValue($copy, $property->getValue($this));
            }
        }

        return $copy;
    }

    /**
     * @param  class-string  $class
     * @return list<ReflectionProperty>
     */
    private static function copiedProperties(string $class): array
    {
        $properties = [];

        for ($reflection = new ReflectionClass($class); $reflection !== false; $reflection = $reflection->getParentClass()) {
            foreach ($reflection->getProperties() as $property) {
                if (! $property->isStatic() && $property->getDeclaringClass()->getName() === $reflection->getName() && ! $property->isReadOnly()) {
                    $properties[] = $property;
                }
            }
        }

        return $properties;
    }

    /**
     * A translation key for the field's label, or false for no visible label: the field's own label (as without
     * `label()`) is then given to screen readers only (`aria-label`), for a field alone in a section that names it.
     */
    public function label(string|false $key): static
    {
        if ($key === false) {
            $this->isLabelHidden = true;

            return $this;
        }

        $this->labelKey = $key;
        $this->isLabelHidden = false;

        return $this;
    }

    public function labelText(): string
    {
        return VendorTranslations::fieldLabel($this->ownLabelKey());
    }

    /**
     * The translation key of the field's label where no form names it otherwise: its `label()`, else the site's
     * `hata_content.fields.<name>`, else Hata's `content.fields.<name>`. A list's items' labels are read under it
     * (`RowsField::subFieldLabel()`).
     */
    public function ownLabelKey(): string
    {
        $siteKey = "hata_content.fields.{$this->name}";

        return $this->labelKey ?? (Lang::has($siteKey) ? $siteKey : "hata::content.fields.{$this->name}");
    }

    /**
     * A translation key for a short hint drawn below the field's input (`One number per line`).
     */
    public function helperText(string $key): static
    {
        $this->helperTextKey = $key;

        return $this;
    }

    public function getHelperText(): ?string
    {
        $text = $this->helperTextKey !== null ? __($this->helperTextKey) : null;

        return is_string($text) ? $text : null;
    }

    /**
     * An action drawn inside the field's input, at its end (Filament's name): a `TextInput`'s only. It runs through the
     * component's runner with the field's context (`['placement' => 'field', 'form' => …, 'path' => <name>]`), its
     * closures given `$get`, `$set`, `$state` and `$component` besides the action's own (`$record`: the form's).
     */
    public function suffixAction(Action $action): static
    {
        // an icon alone in the input, as Filament draws one, unless the action chose its look
        if ($action->getView() === null && $action->getIcon() !== null) {
            $action->iconButton();
        }

        $this->suffixActions[] = $action;

        return $this;
    }

    /**
     * @param  list<Action>  $actions
     */
    public function suffixActions(array $actions): static
    {
        foreach ($actions as $action) {
            $this->suffixAction($action);
        }

        return $this;
    }

    /**
     * An action drawn beside the field's label (Filament's name), on any field; run as `suffixAction()`'s.
     */
    public function hintAction(Action $action): static
    {
        // a quiet link beside the label, as Filament draws one, unless the action chose its look
        if ($action->getView() === null) {
            $action->link();
        }

        $this->hintActions[] = $action;

        return $this;
    }

    /**
     * @param  list<Action>  $actions
     */
    public function hintActions(array $actions): static
    {
        foreach ($actions as $action) {
            $this->hintAction($action);
        }

        return $this;
    }

    /**
     * The names of the field's suffix actions, which the field's view draws in its input.
     *
     * @return list<string>
     */
    public function suffixActionNames(): array
    {
        return array_map(fn (Action $action): string => $action->getName(), $this->suffixActions);
    }

    /**
     * The names of the actions drawn beside its label; a list field's row actions are not among them.
     *
     * @return list<string>
     */
    public function hintActionNames(): array
    {
        return array_map(fn (Action $action): string => $action->getName(), $this->hintActions);
    }

    /**
     * The field's override map of its actions (`ActionList::compile()`): its suffix and hint actions, unkeyed; a list
     * field adds its row actions' changes (`RowsField`).
     *
     * @internal the action runner
     *
     * @return array<array-key, mixed>
     */
    public function actionMap(): array
    {
        return [...$this->suffixActions, ...$this->hintActions];
    }

    /**
     * Whether the field has any action of its own (a suffix or a hint action).
     */
    public function hasOwnActions(): bool
    {
        return $this->suffixActions !== [] || $this->hintActions !== [];
    }

    /**
     * Whether the field's view has an input that draws suffix actions at its end.
     */
    protected function hasSuffixSlot(): bool
    {
        return false;
    }

    /**
     * The value the field starts with where nothing is stored, in the shape it is stored in (`'ua'`, `true`, a date as
     * `Y-m-d`), or a `Closure` giving it, called when the form fills: a resource's create page, a content type's new
     * record, a repeater's new row, a page form's `fill()` without the key, and a theme setting while nothing is stored
     * (also on the public side, through `theme()`).
     */
    public function default(mixed $state): static
    {
        $this->defaultState = $state;
        $this->hasDefaultState = true;

        return $this;
    }

    public function hasDefault(): bool
    {
        return $this->hasDefaultState;
    }

    /**
     * The default in its stored shape (a `Closure` called), null when the field has none.
     */
    public function getDefaultState(): mixed
    {
        return $this->defaultState instanceof Closure ? ($this->defaultState)() : $this->defaultState;
    }

    /**
     * The form value of a stored value, or of the field's default when nothing is stored (`$isStored` false).
     */
    public function formValueOf(mixed $stored, bool $isStored): mixed
    {
        return $this->toForm(! $isStored && $this->hasDefaultState ? $this->getDefaultState() : $stored);
    }

    /**
     * Draws the field disabled; its value is never validated nor taken from the request: a page form's `getState()`
     * leaves it out, and a resource keeps the record's stored value (a new record gets the field's default). A
     * `Closure(?Model $record, ?FormContext $context): bool` decides per form (`fn (?Model $record) => $record !==
     * null`: editable on create only). A resource's and a page form's fields only.
     *
     * @param  bool|(Closure(?Model, ?FormContext): bool)  $condition
     */
    public function disabled(bool|Closure $condition = true): static
    {
        $this->disabledCondition = $condition;

        return $this;
    }

    /**
     * Whether the field is disabled in the form of the record (null on a create form or a page form) and context.
     */
    public function isDisabled(?Model $record = null, ?FormContext $context = null): bool
    {
        return $this->disabledCondition instanceof Closure
            ? (bool) ($this->disabledCondition)($record, $context)
            : $this->disabledCondition;
    }

    /**
     * Whether `disabled()` was called at all (with `true` or a closure), for the places that refuse it.
     */
    public function declaresDisabled(): bool
    {
        return $this->disabledCondition !== false;
    }

    /**
     * Leaves the field out of the form (Filament's name): it is neither drawn, validated nor written (a resource
     * keeps the record's value; a page form's `getState()` leaves the key out). A `Closure` decides per form, given by
     * name `$record` (null on a create form and a page form), `$operation` and `$context`: `->hidden(fn (?Model
     * $record) => $record?->is_system)`. With `visible()` the field shows only when it is visible and not hidden. A
     * resource's and a page's field only (`problemIn()`).
     */
    public function hidden(bool|Closure $condition = true): static
    {
        $this->hiddenCondition = $condition;

        return $this;
    }

    /**
     * Keeps the field in the form only when the condition holds (Filament's name), the opposite of `hidden()`: `->
     * visible(fn (string $operation) => $operation === 'create')`.
     */
    public function visible(bool|Closure $condition = true): static
    {
        $this->visibleCondition = $condition;

        return $this;
    }

    /**
     * Whether the field is left out of the form of the record (null on a create form or a page form) and context:
     * `hidden()` says so or `visible()` does not.
     */
    public function isHidden(?Model $record = null, ?FormContext $context = null): bool
    {
        if ($this->hiddenCondition === false && $this->visibleCondition === true) {
            return false;
        }

        $named = ['record' => $record, 'operation' => self::operation($record, $context), 'context' => $context];
        $hidden = $this->hiddenCondition instanceof Closure ? (bool) Evaluator::evaluate($this->hiddenCondition, $named) : $this->hiddenCondition;

        if ($hidden) {
            return true;
        }

        return ! ($this->visibleCondition instanceof Closure ? (bool) Evaluator::evaluate($this->visibleCondition, $named) : $this->visibleCondition);
    }

    /**
     * Whether `hidden()` or `visible()` was called with something that may leave the field out.
     */
    public function declaresVisibility(): bool
    {
        return $this->hiddenCondition !== false || $this->visibleCondition !== true;
    }

    /**
     * Same value in every language of a record group: a content type's field, or a resource's whose model is
     * `Translatable` (`Resources::register()` checks the model).
     */
    public function shared(): static
    {
        $this->isShared = true;

        return $this;
    }

    /**
     * The admin list's search also finds a record by this field's value: it is kept in the record's `search_index`
     * with the title and the slug, so searching costs no more than before. Records stored earlier get it on their
     * next save, or all at once with `php artisan hata:content-reindex-search`. On a `Select` it means the dropdown's
     * search instead, and this one is `searchableInList()` (decision 98).
     */
    public function searchable(): static
    {
        $this->isSearchable = true;

        return $this;
    }

    /**
     * A stored value as a text input shows it: a number (an integer column under a plain text field) as text, nothing
     * for other kinds, so a save never empties a number it could not show.
     */
    protected static function shownText(mixed $stored): string
    {
        return is_string($stored) || is_int($stored) || is_float($stored) ? (string) $stored : '';
    }

    /**
     * What a stored value adds to the search index: text and numbers as they are, nothing for other kinds.
     */
    public function searchText(mixed $stored): string
    {
        return self::shownText($stored);
    }

    /**
     * A value per content language (`locale => value`): the form draws one input per content language, `required()`
     * in the default language only (the others fall back to it). A theme setting's and a page form's field only: a
     * content type's record is already one per language and a resource's translations are rows (decision 99), so
     * there it is a registration mistake.
     */
    public function translatable(): static
    {
        $this->isTranslatable = true;

        return $this;
    }

    /**
     * The value may not be empty. A `Closure` decides per form, given by name what it asks for (`Evaluator::evaluate()`):
     * `$operation` (`'create'` or `'edit'`), `$record` (null on a create form) and `$context` (`FormContext`):
     * `->required(fn (string $operation) => $operation === 'create')`. A closure is for a resource's and a page's
     * field only (`problemIn()`).
     */
    public function required(bool|Closure $condition = true): static
    {
        $this->requiredCondition = $condition instanceof Closure ? $condition : null;
        $this->isRequired = $condition === true;

        return $this;
    }

    /**
     * Whether the field is required in the form of the record (null on a create form) and context: `required()`'s
     * closure called, else its flag.
     */
    public function isRequiredIn(?Model $record = null, ?FormContext $context = null): bool
    {
        return $this->requiredCondition !== null
            ? (bool) Evaluator::evaluate($this->requiredCondition, ['operation' => self::operation($record, $context), 'record' => $record, 'context' => $context])
            : $this->isRequired;
    }

    /**
     * The field as the form of the record and context validates it: itself, or with a `required()` or `rules()` closure
     * a copy whose `isRequired` is the closure's answer and whose added rules hold the closures' (the declared field is
     * shared by every form of its resource).
     */
    public function resolvedFor(?Model $record = null, ?FormContext $context = null): static
    {
        if ($this->requiredCondition === null && $this->rulesCallbacks === []) {
            return $this;
        }

        $field = clone $this;
        $field->isRequired = $this->isRequiredIn($record, $context);
        $field->requiredCondition = null;
        $field->addedRules = $this->addedRules($record, $context);
        $field->rulesCallbacks = [];

        return $field;
    }

    /**
     * Whether the value is written to the record (Filament's name): `false` leaves it out of the stored values, so the
     * record keeps what it holds; a `Closure` decides per save, given by name `$state` (the form value), `$operation`
     * and `$record`: `->dehydrated(fn (?string $state) => filled($state))` writes a password only when one was typed.
     * The value is still validated. A resource's and a page's field only (`problemIn()`).
     */
    public function dehydrated(bool|Closure $condition = true): static
    {
        $this->dehydratedCondition = $condition;

        return $this;
    }

    /**
     * Whether the form value is written in the form of the record and context (`dehydrated()`).
     */
    public function isDehydrated(mixed $state, ?Model $record = null, ?FormContext $context = null): bool
    {
        return $this->dehydratedCondition instanceof Closure
            ? (bool) Evaluator::evaluate($this->dehydratedCondition, ['state' => $state, 'operation' => self::operation($record, $context), 'record' => $record])
            : $this->dehydratedCondition;
    }

    /**
     * Changes the value before it is written (Filament's name): the closure gets by name `$state` (the stored value,
     * after the field's own `toStorage()`: trimmed, empty → null), `$operation` and `$record`, and returns the value
     * to write: `->dehydrateStateUsing(fn (?string $state) => $state === null ? null : Str::lower($state))`. A
     * resource's and a page's field only (`problemIn()`).
     */
    public function dehydrateStateUsing(?Closure $callback): static
    {
        $this->dehydrateStateCallback = $callback;

        return $this;
    }

    /**
     * The stored value through `dehydrateStateUsing()`, as it is without one.
     */
    public function dehydrateState(mixed $stored, ?Model $record = null, ?FormContext $context = null): mixed
    {
        return $this->dehydrateStateCallback !== null
            ? Evaluator::evaluate($this->dehydrateStateCallback, ['state' => $stored, 'operation' => self::operation($record, $context), 'record' => $record])
            : $stored;
    }

    /**
     * Gives the form's state of the field when it fills (Filament's name): the closure gets by name `$state` (the
     * stored value: the record's attribute, the array's key; null where there is none), `$record` (the saved record,
     * null on a create form and a page form), `$operation` and `$context`, and returns the stored-shape value the form
     * starts with (then through the field's `toForm()`). For a value the record holds elsewhere:
     * `->formatStateUsing(fn (?Model $record) => $record?->permissions->pluck('name')->all() ?? [])`. A resource's and
     * a page's field only (`problemIn()`).
     */
    public function formatStateUsing(?Closure $callback): static
    {
        $this->formatStateCallback = $callback;

        return $this;
    }

    /**
     * The stored value through `formatStateUsing()`, as it is without one.
     */
    public function formatState(mixed $state, ?Model $record = null, ?FormContext $context = null): mixed
    {
        return $this->formatStateCallback !== null
            ? Evaluator::evaluate($this->formatStateCallback, ['state' => $state, 'record' => $record, 'operation' => self::operation($record, $context), 'context' => $context])
            : $state;
    }

    /**
     * Whether `dehydrated()` or `dehydrateStateUsing()` was called with something that changes the write, for the
     * places that refuse them.
     */
    public function declaresDehydration(): bool
    {
        return $this->dehydratedCondition !== true || $this->dehydrateStateCallback !== null;
    }

    /**
     * The operation of the form (Filament's `$operation`): `'create'` or `'edit'`, from the context (`creating`), else
     * from whether there is a saved record. A Hata page's form is an `'edit'`.
     */
    public static function operation(?Model $record, ?FormContext $context): string
    {
        if ($context !== null) {
            return $context->creating ? 'create' : 'edit';
        }

        return $record !== null && $record->exists ? 'edit' : 'create';
    }

    /**
     * Sends the field to the side column of a resource's or a page's form (refused elsewhere: `problemIn()`).
     */
    public function aside(): static
    {
        $this->isAside = true;

        return $this;
    }

    /**
     * The columns the field spans in its section's `columns()` grid (Filament's name): a number from the `lg`
     * breakpoint up, `'full'` for the whole row at every width, or a value per breakpoint (`['md' => 2, 'xl' => 3]`).
     * A resource's and a page's field only (`problemIn()`).
     *
     * @param  int|string|array<string, int|string>  $span
     *
     * @throws InvalidArgumentException for an unknown breakpoint or a span other than 1 to 12 or 'full'
     */
    public function columnSpan(int|string|array $span): static
    {
        $this->columnSpan = ResponsiveColumns::spans($span, "The field [{$this->name}]'s columnSpan()");

        return $this;
    }

    /**
     * The classes of `columnSpan()` (`lg:col-span-3`), empty without it.
     */
    public function columnSpanClasses(): string
    {
        return implode(' ', ResponsiveColumns::classes($this->columnSpan, 'col-span'));
    }

    /**
     * Adds validation rules, checked after the field's own (`['max:5']`, a rule object). A `Closure` returning the list
     * is called when the form's rules are built (each validation), told by name `$record` (null on a create form),
     * `$operation` and `$context` (Filament's form): `->rules(fn (): array => [Password::default()])` reads the site's
     * password policy then, not when the form is declared.
     *
     * @param  list<mixed>|Closure  $rules
     */
    public function rules(array|Closure $rules): static
    {
        if ($rules instanceof Closure) {
            $this->rulesCallbacks[] = $rules;

            return $this;
        }

        $this->addedRules = [...$this->addedRules, ...$rules];

        return $this;
    }

    /**
     * The rules added with `rules()`: the lists, then each closure's, called with the record and context given (a
     * field not resolved for a form, `resolvedFor()`, calls them with neither).
     *
     * @return list<mixed>
     */
    protected function addedRules(?Model $record = null, ?FormContext $context = null): array
    {
        $rules = $this->addedRules;

        foreach ($this->rulesCallbacks as $callback) {
            $given = Evaluator::evaluate($callback, ['record' => $record, 'operation' => self::operation($record, $context), 'context' => $context]);
            $rules = [...$rules, ...(is_array($given) ? array_values($given) : [$given])];
        }

        return $rules;
    }

    /**
     * Validation rules for the field's value: required or nullable, the kind's own, then the added ones.
     *
     * @return list<mixed>
     */
    public function validationRules(): array
    {
        $added = $this->addedRules();
        // Laravel skips an attribute only once it reaches its `exclude_*` rule, so those go before the type rules
        $exclude = array_filter($added, fn (mixed $rule): bool => is_string($rule) && str_starts_with($rule, 'exclude'));

        return [...array_values($exclude), $this->isRequired ? 'required' : 'nullable', ...$this->typeRules(), ...array_values(array_diff_key($added, $exclude))];
    }

    /**
     * Validation rules of the value at an attribute (e.g. `fields.slides`), keyed by attribute: the field's own
     * rules, and the rules of the values inside it for a field that holds rows (a `Builder`'s blocks: one
     * `Rule::forEach()` for every item, which Laravel compiles only as an attribute's one rule).
     *
     * @return array<string, list<mixed>|NestedRules>
     */
    public function rulesAt(string $attribute): array
    {
        return [$attribute => $this->validationRules()];
    }

    /**
     * Whether the field holds a value. One that does not (`Placeholder`) is only drawn: it has no place in the form's state
     * and is never validated, stored, searched, shared or copied to a translation; every path that reads or writes
     * values goes through the fields that hold one (`ContentType::valueFields()`, `Form::valueFields()`).
     */
    public function holdsValue(): bool
    {
        return true;
    }

    /**
     * What is wrong with the field where it is declared, as the end of a sentence that starts with the field's name
     * (`uses unique(): only a resource's field may (…). Remove unique().`), or null. The one rule of which methods
     * apply where (decision 97); each place refuses on it: `Resources::register()`, `ContentTypes::register()`,
     * `ThemeRepository` (the theme is marked broken) and a Hata page's form when it is built. A kind with methods of its
     * own adds its rules (`TextInput` for `unique()`).
     */
    public function problemIn(FormPlace $place): ?string
    {
        if ($this->suffixActions !== [] && ! $this->hasSuffixSlot()) {
            return 'uses suffixAction(): only a TextInput draws an action inside its input ('.class_basename($this).' has none). Use hintAction().';
        }

        if ($this->hasOwnActions() && in_array($place, [FormPlace::ThemeSettings, FormPlace::DashboardFilters, FormPlace::RelationPivot], true)) {
            return 'uses suffixAction() or hintAction(): '.match ($place) {
                FormPlace::ThemeSettings => "a theme's settings run no actions",
                FormPlace::DashboardFilters => "a dashboard's filters run no actions",
                default => "a relation manager's pivot form runs no field code",
            }.'. Remove them.';
        }

        if ($place === FormPlace::DashboardFilters && ($problem = $this->problemInFilters()) !== null) {
            return $problem;
        }

        if ($place === FormPlace::RelationPivot && ($problem = $this->problemInPivot()) !== null) {
            return $problem;
        }

        if (($place === FormPlace::RelationManager || $place === FormPlace::RelationPivot) && ($problem = $this->problemInRelationManager()) !== null) {
            return $problem;
        }

        if ($place === FormPlace::Action && ($problem = $this->problemInAction()) !== null) {
            return $problem;
        }

        $resource = $place === FormPlace::Resource;
        $content = $place === FormPlace::ContentType;
        $theme = $place === FormPlace::ThemeSettings;
        // a relation manager's own form takes what a page's form takes (its dialog has an operation: create or edit)
        $page = $place === FormPlace::Page || $place === FormPlace::RelationManager || $place === FormPlace::RelationPivot || $place === FormPlace::Action;
        $noun = match ($place) {
            FormPlace::Resource => 'resource',
            FormPlace::ContentType => 'content type',
            FormPlace::ThemeSettings => 'theme setting',
            FormPlace::Page => 'page form',
            FormPlace::DashboardFilters => 'dashboard filter',
            FormPlace::RelationManager => "relation manager's form",
            FormPlace::RelationPivot => "relation manager's pivot form",
            FormPlace::Action => "action's form",
        };

        return match (true) {
            $this->onlyInResources() && ! $resource => 'is a relationship field ('.class_basename($this)."): Select::relationship(), Repeater::relationship() and CheckboxList::relationship() read a resource's model, so only a resource's form may hold one. Use a Select with options()".($content ? ', a taxonomy or a Link field' : '').'.',
            $this->holdsLinks() && ($resource || $page) => "links to content records (Link, MenuItems), which only a content type's form supports. Remove the field.",
            $this->isShared && ! $content && ! $resource => "uses shared(): only a content type's or a translatable resource's field may (one value for every language). Remove shared().",
            $this->isTranslatable && $this->holdsRows() && ($theme || $page) => 'uses translatable() on a field holding rows ('.class_basename($this).'): its row actions work on the one value at data.<name>, not on a value per language. Remove translatable().',
            $this->isTranslatable && ! $theme && ! $page => 'uses translatable(): only a theme setting or a page form may'.($content ? ' (a record is already one per language)' : ' (a value per content language)').'. Remove translatable().',
            $this->isAside && $theme => "uses aside(): only a resource's, a content type's or a page's form has a side column. Remove aside().",
            $this->isSearchable && ($theme || $page) => "uses {$this->searchIndexMethod()}: only a resource's or a content type's field is searched (a {$noun} has no search index). Remove {$this->searchIndexMethod()}.",
            $this->declaresDisabled() && ($content || $theme) => "uses disabled(): only a resource's or a page's field may (a {$noun} has no rule yet for keeping a disabled field's stored value). Remove disabled().",
            $this->requiredCondition !== null && ($content || $theme) => "uses required() with a closure: only a resource's or a page's field may (a {$noun}'s form has no create or edit operation). Use required() or required(false).",
            $this->declaresDehydration() && $theme => "uses dehydrated() or dehydrateStateUsing(): only a resource's, a content type's or a page's field may (a {$noun} stores every value as it is). Remove them.",
            $this->formatStateCallback !== null && $theme => "uses formatStateUsing(): only a resource's, a content type's or a page's field may (a {$noun} fills its form with the values as stored). Remove formatStateUsing().",
            $this->declaresVisibility() && $theme => "uses hidden() or visible(): only a resource's, a content type's or a page's field may (a {$noun} draws every field). Remove them.",
            $this->declaresJsVisibility() && $theme => "uses visibleJs() or hiddenJs(): only a resource's, a content type's or a page's field may (a {$noun} draws every field). Remove them.",
            $this->afterStateUpdatedJs !== null && $theme => "uses afterStateUpdatedJs(): only a resource's, a content type's or a page's field may (a {$noun}'s form runs no field code). Remove afterStateUpdatedJs().",
            $this->declaredStateHooks() !== [] && $theme => 'uses '.self::methodList($this->declaredStateHooks()).": only a resource's, a content type's or a page's field may (a {$noun}'s form runs no field code). Remove ".self::removeWhat($this->declaredStateHooks()).'.',
            $this->columnSpan !== [] && $theme => "uses columnSpan(): only a resource's, a content type's or a page's field may (a {$noun}'s fields are drawn one under another). Remove columnSpan().",
            default => null,
        };
    }

    /**
     * What a relation manager's own form refuses (`FormPlace::RelationManager`): its dialog saves the record through the
     * relation, on the shared form core alone, so nothing that only a resource's form page draws or saves (a side
     * column, links to content records); a relationship field is refused after this as on a page's form.
     */
    protected function problemInRelationManager(): ?string
    {
        return match (true) {
            $this->holdsLinks() => "links to content records (Link, MenuItems), which a relation manager's dialog cannot save. Remove the field, or let the manager open the related resource's pages (remove form()).",
            $this->isAside => "uses aside(): a relation manager's dialog has no side column. Remove aside().",
            default => null,
        };
    }

    /**
     * What an action's form refuses (`FormPlace::Action`): it lives in the action's modal at `mountedActionsData.<n>`,
     * beside the page's own form, and its data goes to the action's closure; so nothing that needs a record page (a
     * side column, links to content records). Of the lists only a `Repeater` that stores its own value: a relationship
     * one is saved by a resource's form page, and a `Builder` is not supported. The rest is refused as on a page's form.
     */
    protected function problemInAction(): ?string
    {
        return match (true) {
            $this->holdsLinks() => "links to content records (Link, MenuItems), which an action's form cannot hold. Remove the field.",
            $this->isAside => "uses aside(): an action's modal has no side column. Remove aside().",
            $this->holdsRows() && ! $this instanceof Repeater => 'holds rows ('.class_basename($this)."), which an action's form cannot hold. Use a Repeater or other fields.",
            default => null,
        };
    }

    /**
     * What a relation manager's pivot form refuses (`FormPlace::RelationPivot`): its values are the pivot row's columns,
     * kept at `pivot.*` beside the dialog's form, which alone runs field code (state hooks, a server search, row and
     * file actions); so no rows, files or links, no value per language and no state hooks. The rest is refused as on
     * the manager's own form.
     */
    protected function problemInPivot(): ?string
    {
        return match (true) {
            $this->holdsRows() => 'holds rows ('.class_basename($this)."): a pivot row's column holds one plain value. Use a TextInput, a Select or a Checkbox.",
            $this->holdsMedia() => "holds media files: a pivot row's column holds one plain value. Use a TextInput, a Select or a Checkbox.",
            $this->isTranslatable => "uses translatable(): a pivot row's column has one value. Remove translatable().",
            $this->declaredStateHooks() !== [] => 'uses '.self::methodList($this->declaredStateHooks()).": a relation manager's pivot form runs no field code. Remove ".self::removeWhat($this->declaredStateHooks()).'.',
            default => null,
        };
    }

    /**
     * What a dashboard's filters form refuses (`FormPlace::DashboardFilters`): its state is the widgets' filters,
     * drawn in one bar and kept in the session, so no files, rows or links, no value per language, no side column,
     * and no field code (it reads and writes a page form's `data`). The rest is refused as on a page's form.
     */
    protected function problemInFilters(): ?string
    {
        // live() is how a filter updates the widgets: every filter is live
        $hooks = array_values(array_diff($this->declaredStateHooks(), ['live()']));

        return match (true) {
            $this->holdsMedia() => "holds media files: a dashboard's filters narrow what its widgets show, and a file does not. Use a Select, a DatePicker or a TextInput.",
            $this->holdsRows() => 'holds rows ('.class_basename($this)."): a dashboard's filters are drawn in one bar. Use a Select, a CheckboxList or a TextInput.",
            $this->holdsLinks() => "links to content records (Link, MenuItems), which only a content type's form supports. Remove the field.",
            $this->isTranslatable => "uses translatable(): a dashboard's filter has one value. Remove translatable().",
            $this->isAside => "uses aside(): a dashboard's filters bar has no side column. Remove aside().",
            $this->declaresJsVisibility() => "uses visibleJs() or hiddenJs(): a dashboard's filters run no field code. Use hidden() or visible().",
            $this->afterStateUpdatedJs !== null => "uses afterStateUpdatedJs(): a dashboard's filters run no field code. Remove afterStateUpdatedJs().",
            $hooks !== [] => 'uses '.self::methodList($hooks).": a dashboard's filters run no field code. Remove ".self::removeWhat($hooks).'.',
            default => null,
        };
    }

    /**
     * What is wrong with the field as a sub-field of a list's items at `$place` (a repeater's row, a builder's block, a
     * row of a repeater in a block), as the end of a sentence that names the fix (`uses aside() (a row has no side
     * column). Remove aside()`; the caller adds the full stop), or null: an item has no side column, its fields are
     * always editable and never searched, and only a resource's own field checks its table for `unique()`.
     */
    public function problemInRow(RowPlace $place = RowPlace::Row): ?string
    {
        $item = self::itemNoun($place);

        return match (true) {
            $this->hasOwnActions() => "uses suffixAction() or hintAction() (a {$item}'s fields have no actions). Remove them",
            $this->isAside => "uses aside() (a {$item} has no side column). Remove aside()",
            $this->isSearchable => "uses {$this->searchIndexMethod()} (a {$item}'s fields are not searched). Remove {$this->searchIndexMethod()}",
            $this->declaresDisabled() => "uses disabled() (a {$item}'s fields are always editable). Remove disabled()",
            $this->requiredCondition !== null => "uses required() with a closure (a {$item} has no create or edit operation). Use required()",
            $this->declaresDehydration() => "uses dehydrated() or dehydrateStateUsing() (a {$item} stores its fields as they are). Remove them",
            $this->formatStateCallback !== null => "uses formatStateUsing() (a {$item} fills its fields as they are stored). Remove formatStateUsing()",
            $this->declaresVisibility() => "uses hidden() or visible() (a {$item} draws every field). Remove them",
            $this->declaresJsVisibility() => "uses visibleJs() or hiddenJs() (a {$item} draws every field). Remove them",
            $this->afterStateUpdatedJs !== null => "uses afterStateUpdatedJs() (a {$item}'s fields run no field code). Remove afterStateUpdatedJs()",
            $this->declaredStateHooks() !== [] => 'uses '.self::methodList($this->declaredStateHooks())." (a {$item}'s fields run no field code). Remove ".self::removeWhat($this->declaredStateHooks()),
            $this->columnSpan !== [] => "uses columnSpan() (a {$item} lays out its fields itself). Remove columnSpan()",
            default => null,
        };
    }

    /**
     * What messages call an item at the place: `block` for a builder's block, else `row`.
     */
    protected static function itemNoun(RowPlace $place): string
    {
        return $place === RowPlace::Block ? 'block' : 'row';
    }

    /**
     * Method names as a message lists them: `live()`, `live() and afterStateUpdated()`, `a(), b() and c()`.
     *
     * @param  non-empty-list<string>  $methods
     */
    private static function methodList(array $methods): string
    {
        $last = array_pop($methods);

        return $methods === [] ? $last : implode(', ', $methods).' and '.$last;
    }

    /**
     * What a message tells to remove: the one method, or `them`.
     *
     * @param  non-empty-list<string>  $methods
     */
    private static function removeWhat(array $methods): string
    {
        return count($methods) === 1 ? $methods[0] : 'them';
    }

    /**
     * The Alpine `x-init` of the field's wrapper at the state path (`data.title`): the `afterStateUpdatedJs()` watcher
     * and the `live()` one, each when declared, joined as statements; null when the field has neither.
     */
    public function xInit(string $statePath, string $root = Form::STATE_PATH): ?string
    {
        $init = array_filter([$this->xAfterStateUpdated($statePath, $root), $this->xLive($statePath)], fn (?string $part): bool => $part !== null);

        return $init === [] ? null : implode('; ', $init);
    }

    /**
     * The method that keeps the field's value in the search index, as messages name it (`searchableInList()` on a
     * select, whose `searchable()` is the dropdown's search).
     */
    protected function searchIndexMethod(): string
    {
        return 'searchable()';
    }

    /**
     * Whether the field may be declared `shared()`. A field holding a list (a repeater's rows) belongs to each
     * translation, so `ContentTypes::register()` and `Resources::register()` refuse it shared.
     */
    public function canBeShared(): bool
    {
        return true;
    }

    /**
     * Whether the field may be a sub-field of a list's items at `$place`: a repeater's row, a builder's block, or a row
     * of a repeater inside a block. A field holding rows of its own (a tree, a related list) or no value may not; a
     * plain `Repeater` may sit in a block only (one level of rows inside a block).
     */
    public function canSitIn(RowPlace $place): bool
    {
        return true;
    }

    /**
     * Whether the field holds rows that the form's own actions add, remove and move by the field's name at
     * `data.<name>` (`Repeater`, `MenuItems`), so it cannot hold a value per language (`translatable()`).
     */
    public function holdsRows(): bool
    {
        return false;
    }

    /**
     * Whether the field reads a relation of a resource's model (`Select::relationship()`, `Repeater::relationship()`),
     * so only a resource's form can hold it: a content type, a theme's settings and a repeater's rows refuse it.
     */
    public function onlyInResources(): bool
    {
        return false;
    }

    /**
     * Whether a theme may declare the field among its settings. The theme settings page validates a field with
     * `validationRules()` and has no row actions or record picker, so a field holding rows or links may not be one;
     * `ThemeRepository` marks a manifest declaring it broken.
     */
    public function usableInThemeSettings(): bool
    {
        return true;
    }

    /**
     * Whether the field holds links (`Link`, `MenuItems`, or a repeater with a link in its rows), so the form mounts
     * the record picker and loads the titles of the records they lead to.
     */
    public function holdsLinks(): bool
    {
        return false;
    }

    /**
     * The links a value (stored or form) holds, so the form and the public side load what they lead to in one batch
     * (`MenuLink::groups()`, `MenuLink::records()`).
     *
     * @return list<MenuLink>
     */
    public function links(mixed $value): array
    {
        return [];
    }

    /**
     * @return list<mixed>
     */
    protected function typeRules(): array
    {
        return [];
    }

    public function toStorage(mixed $formValue): mixed
    {
        return $formValue;
    }

    public function toForm(mixed $stored): mixed
    {
        return $stored;
    }

    /**
     * The Blade view that renders the input: the name of one of Hata's partials under
     * `partials.admin.content.fields`, or a view of the site or a namespace (`admin.fields.rating`,
     * `shop::fields.price`).
     */
    abstract public function view(): string;

    /**
     * The full name of the input's view: `view()` as it is when it has a namespace or a dot, else Hata's partial.
     */
    public function viewName(): string
    {
        $view = $this->view();

        return str_contains($view, '::') || str_contains($view, '.') ? $view : 'hata::partials.admin.content.fields.'.$view;
    }

    /**
     * Media ids a stored value refers to.
     *
     * @return list<int>
     */
    public function mediaIds(mixed $stored): array
    {
        return [];
    }

    /**
     * Whether the field refers to media files, so its usages are recorded.
     */
    public function holdsMedia(): bool
    {
        return false;
    }

    /**
     * The stored value without a media file that is being deleted.
     */
    public function withoutMedia(mixed $stored, int $mediaId): mixed
    {
        return $stored;
    }
}
