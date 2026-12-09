<?php

namespace Hata\Forms;

use BackedEnum;
use Closure;
use DateTimeInterface;
use Hata\Contracts\UsesMedia;
use Hata\Forms\Components\DatePicker;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\Section;
use Hata\Forms\Concerns\InteractsWithForm;
use Hata\Models\MediaUsage;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Content\BodySanitizer;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Component;
use LogicException;
use WeakMap;

/**
 * A form: its components (fields and `Section`s) and its place, the cards of its two columns, the validation rules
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
     * The component property that holds the form's state.
     */
    public const string STATE_PATH = 'data';

    /**
     * @var list<Field|Section>
     */
    private array $components = [];

    /**
     * Every field, in order, those of the sections in their place; laid out by `bind()`.
     *
     * @var list<Field>|null
     */
    protected ?array $fields = null;

    /**
     * @var array{main: list<Field|Section>, side: list<Field|Section>}|null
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
     * @param  array<mixed>  $components  fields and sections
     *
     * @throws InvalidArgumentException when an item is neither a field nor a section
     */
    public function __construct(array $components, public readonly FormPlace $place)
    {
        foreach ($components as $component) {
            if (! $component instanceof Field && ! $component instanceof Section) {
                throw new InvalidArgumentException('A '.$place->value.' form holds fields and sections only, not ['.get_debug_type($component).'].');
            }

            $this->components[] = $component;
        }
    }

    /**
     * A form of the components, by default a Hata page's (a subclass builds its own: `ResourceForm::for()`). Refuses
     * a field declared with what the place does not apply (`Field::problemIn()`), naming it as a field of `$owner`
     * (`the page [company-profile]`; by default `a <place> form`).
     *
     * @param  array<mixed>  $components  fields and sections
     *
     * @throws InvalidArgumentException when an item is neither a field nor a section, or a field does not apply here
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

        return $form;
    }

    /**
     * How the fields' labels and the `Placeholder`s' headings are read; by default each field's own `labelText()`
     * and `heading()`.
     *
     * @param  Closure(Field): string  $label
     * @param  (Closure(Placeholder): ?string)|null  $heading
     */
    public function labelsUsing(Closure $label, ?Closure $heading = null): static
    {
        $this->label = $label;
        $this->heading = $heading;

        return $this;
    }

    /**
     * The fields and sections as they were given.
     *
     * @return list<Field|Section>
     */
    public function components(): array
    {
        return $this->components;
    }

    /**
     * Every field as it was given, those of the sections in their place, without laying the form out.
     *
     * @return list<Field>
     */
    public function declaredFields(): array
    {
        $fields = [];

        foreach ($this->components as $item) {
            $fields = $item instanceof Section ? [...$fields, ...$item->fields] : [...$fields, $item];
        }

        return $fields;
    }

    /**
     * Every field, in order, those of the sections in their place.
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
     * The fields and sections of the main column and of the side one (`aside()`), in order.
     *
     * @return array{main: list<Field|Section>, side: list<Field|Section>}
     */
    public function layout(): array
    {
        $this->bind();

        return $this->layout ?? ['main' => [], 'side' => []];
    }

    /**
     * The cards of one column, in order: each section is a card with its heading, and the fields between sections
     * share a card without one.
     *
     * @param  'main'|'side'  $column
     * @return list<array{section: Section|null, fields: list<Field>}>
     */
    public function groups(string $column): array
    {
        $groups = [];
        $loose = [];

        foreach ($this->layout()[$column] as $item) {
            if ($item instanceof Field) {
                $loose[] = $item;

                continue;
            }

            if ($loose !== []) {
                $groups[] = ['section' => null, 'fields' => $loose];
                $loose = [];
            }

            $groups[] = ['section' => $item, 'fields' => $item->fields];
        }

        if ($loose !== []) {
            $groups[] = ['section' => null, 'fields' => $loose];
        }

        return $groups;
    }

    /**
     * The names of the rich text fields, whose editors report their own changes to the leave-page warning.
     *
     * @return list<string>
     */
    public function richTextNames(): array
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

    public function headingFor(Placeholder $field): ?string
    {
        return $this->heading !== null ? ($this->heading)($field) : $field->heading();
    }

    /**
     * Whether the field is disabled in the form of the record (null on a create form or a page form), with the
     * context given or else the bound form's.
     */
    public function isFieldDisabled(Field $field, ?Model $record = null, ?FormContext $context = null): bool
    {
        return $field->isDisabled($record, $context ?? ($this->context !== null ? ($this->context)() : null));
    }

    /**
     * The value fields that take their value from the form (not disabled in the form of the record).
     *
     * @return list<Field>
     */
    public function enabledValueFields(?Model $record = null, ?FormContext $context = null): array
    {
        return array_values(array_filter($this->valueFields(), fn (Field $field): bool => ! $this->isFieldDisabled($field, $record, $context)));
    }

    /**
     * The rules of the value fields that are not disabled, keyed by their place in the state (`data.<name>`, and
     * deeper for a field holding rows): a disabled field is never validated.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(?Model $record = null, ?FormContext $context = null): array
    {
        $rules = [];

        foreach ($this->enabledValueFields($record, $context) as $field) {
            $rules = [...$rules, ...$field->rulesAt(self::STATE_PATH.".{$field->name}")];
        }

        return $rules;
    }

    /**
     * The labels of the values for the validation messages, keyed like the rules.
     *
     * @return array<string, string>
     */
    public function attributeLabels(): array
    {
        $labels = [];

        foreach ($this->valueFields() as $field) {
            $labels[self::STATE_PATH.".{$field->name}"] = $this->labelFor($field);
        }

        return $labels;
    }

    /**
     * The form state of stored values: a model's attributes (read through `storedValue()`) or an array's keys, each
     * through its field's `toForm()`. Where nothing is stored (no values, a new model without the attribute, a key the
     * array lacks) a field takes its `default()`, else its empty form value; a key the array holds as null stays empty.
     *
     * @param  array<string, mixed>|Model|null  $stored
     * @return array<string, mixed>
     */
    public function stateFor(array|Model|null $stored): array
    {
        $state = [];

        foreach ($this->valueFields() as $field) {
            [$value, $isStored] = match (true) {
                $stored instanceof Model => [self::storedValue($stored->getAttribute($field->name)), $stored->exists || array_key_exists($field->name, $stored->getAttributes())],
                is_array($stored) => [$stored[$field->name] ?? null, array_key_exists($field->name, $stored)],
                default => [null, false],
            };

            $state[$field->name] = $field->formValueOf($value, $isStored);
        }

        return $state;
    }

    /**
     * The stored values of the state's value fields (each through its field's `toStorage()`: rich text cleaned, numbers
     * cast, empty → null), for the keys the state holds; a disabled field is left out, whatever the state holds. With
     * a saved record, a `DatePicker` on the day the record already holds is left out, so a time the attribute keeps is
     * not cut to midnight.
     *
     * @param  array<array-key, mixed>  $state
     * @return array<string, mixed>
     */
    public function dehydrate(array $state, ?Model $record = null, ?FormContext $context = null): array
    {
        $stored = [];

        foreach ($this->enabledValueFields($record, $context) as $field) {
            if (! array_key_exists($field->name, $state)) {
                continue;
            }

            $value = $field->toStorage($state[$field->name]);

            if ($record !== null && $record->exists && $field instanceof DatePicker && $value !== null && DatePicker::dayOf($record->getAttribute($field->name)) === $value) {
                continue;
            }

            $stored[$field->name] = $value;
        }

        return $stored;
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
        $validated = Validator::make([self::STATE_PATH => $state], $this->rules($record), [], $this->attributeLabels())->validate();
        $values = $validated[self::STATE_PATH] ?? null;

        return $this->dehydrate(is_array($values) ? $values : [], $record);
    }

    /**
     * The media files the state's pickers hold (not the images in rich text), in order, once each; only the fields
     * `$keep` accepts when given.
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
                $ids = [...$ids, ...$field->mediaIds($state[$field->name] ?? null)];
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * The media files of the images in the state's rich text, in order, once each.
     *
     * @param  array<string, mixed>  $state
     * @return list<int>
     */
    public function editorImageIds(array $state): array
    {
        $sanitizer = app(BodySanitizer::class);
        $ids = [];

        foreach ($this->fields() as $field) {
            if ($field instanceof RichEditor && is_string($state[$field->name] ?? null)) {
                $ids = [...$ids, ...$sanitizer->mediaIds($state[$field->name])];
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
     * the media library names the owner, links to it and empties its value when a file is deleted. Two queries per
     * media field (the stale usages deleted, the kept ones read) and one insert per new file; for a page that stores
     * its form into a model of its own.
     *
     * @param  array<string, mixed>  $stored
     */
    public function recordMediaUsages(Model&UsesMedia $owner, array $stored): void
    {
        foreach ($this->valueFields() as $field) {
            if ($field->holdsMedia() && array_key_exists($field->name, $stored)) {
                MediaUsage::sync($owner, $field->name, $field->mediaIds($stored[$field->name]));
            }
        }
    }

    /**
     * A copy of the form bound to the component whose `data` it fills, and what its `Placeholder` views are told.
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
     * Sets the bound component's `data` to the form state of the stored values (`stateFor()`).
     *
     * @param  array<string, mixed>|Model|null  $state
     *
     * @throws LogicException when the form is not bound to a component
     */
    public function fill(array|Model|null $state = null): static
    {
        $this->getLivewire()->fill([self::STATE_PATH => $this->stateFor($state)]);

        return $this;
    }

    /**
     * The bound component's stored values, validated: the state in `data` checked against the form's rules (named by
     * the fields' labels), then each value field's `toStorage()` (rich text cleaned for the field's buttons, numbers
     * cast, empty → null); a `Placeholder` and any key the form does not declare are left out. Writes nothing. On
     * failure the browser is told to scroll to the first error (`record-form-invalid`) and the `ValidationException`
     * (keyed `data.<name>`) is thrown on, which Livewire puts on the fields and which stops the page's `save()`.
     *
     * @return array<string, mixed>
     *
     * @throws LogicException when the form is not bound to a component
     * @throws ValidationException
     */
    public function getState(): array
    {
        $component = $this->getLivewire();
        $state = data_get($component, self::STATE_PATH);

        // Each save reports what is wrong now: errors of an earlier attempt that were fixed go away.
        $component->resetErrorBag();

        try {
            $stored = $this->validateState(is_array($state) ? $state : []);
        } catch (ValidationException $exception) {
            $component->dispatch('record-form-invalid');

            throw $exception;
        }

        self::$taken ??= new WeakMap;
        self::$taken[$component] = true;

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
     * by `$check`; a section keeps the fields it accepts, and one that held fields but keeps none is dropped.
     *
     * @param  (Closure(Field): bool)|null  $keep
     * @param  (Closure(Field): void)|null  $check
     */
    protected function arrange(?Closure $keep = null, ?Closure $check = null): void
    {
        $keep ??= fn (Field $field): bool => true;
        $check ??= function (Field $field): void {};
        $fields = [];
        $layout = ['main' => [], 'side' => []];

        foreach ($this->components as $item) {
            if ($item instanceof Section) {
                $section = $item;
                $sectionFields = array_values(array_filter($item->fields, $keep));
                array_map($check, $sectionFields);

                if ($sectionFields === [] && $item->fields !== []) {
                    continue;
                }

                // A section drawn without some of its fields is a copy; the declared one stays as it is.
                if ($sectionFields !== $item->fields) {
                    $section = Section::make($item->labelKey)->schema($sectionFields);
                    $section->isAside = $item->isAside;
                }

                $fields = [...$fields, ...$section->fields];
                $layout[$item->isAside ? 'side' : 'main'][] = $section;
            } elseif ($keep($item)) {
                $check($item);
                $fields[] = $item;
                $layout[$item->isAside ? 'side' : 'main'][] = $item;
            }
        }

        $this->fields = $fields;
        $this->layout = $layout;
    }
}
