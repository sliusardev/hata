<?php

namespace Hata\Forms\Components;

use Closure;
use Hata\Forms\Components\Concerns\ResponsiveColumns;
use Hata\Forms\FormPlace;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Evaluator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use InvalidArgumentException;
use LogicException;

/**
 * A list of checkboxes (Filament's name): several of fixed options (`options()`, in groups when nested), stored as a
 * list of their values, or, in a resource's form, the related records of the model's `belongsToMany` relation
 * (`relationship()`), saved by `SaveRecord` into the pivot table after the record (a list of fixed options with
 * `saveRelationshipsUsing()` is saved after the record too, by the closure). An option may be disabled for the form
 * (`disableOptionWhen()`): whatever the request sends, a disabled option keeps its stored state (`keepDisabled()`).
 * `descriptions()` puts a line under an option, `columns()` lays them out in a grid, `bulkToggleable()` adds "Select
 * all" and "Clear all" (per group), which touch only the options not disabled.
 *
 * The form value is a list of the checked values as strings; the values must be options (`optionRules()`).
 */
class CheckboxList extends Field
{
    /**
     * The breakpoints `columns()` accepts, Tailwind's, `default` meaning every width.
     */
    public const array BREAKPOINTS = ResponsiveColumns::BREAKPOINTS;

    /**
     * `value => label` (a label is a translation key or plain text), groups of them (`group label => [value =>
     * label]`), or a closure giving them.
     *
     * @var array<array-key, string|array<array-key, string>>|Closure
     */
    public array|Closure $options = [];

    /**
     * The model's `belongsToMany` relation the field sets (`relationship()`), null for a field of fixed options.
     */
    public ?string $relation = null;

    /**
     * The related attribute that names a record (`relationship()`'s second argument).
     */
    public string $titleAttribute = 'name';

    /**
     * @var (Closure(Builder<Model>): mixed)|null
     */
    public ?Closure $modifyQuery = null;

    /**
     * @var (Closure(Model): string)|null
     */
    public ?Closure $optionLabelFromRecord = null;

    public ?Closure $disableOptionWhenCallback = null;

    /**
     * `value => text` under an option, or a closure giving them.
     *
     * @var array<array-key, string>|Closure
     */
    public array|Closure $descriptions = [];

    /**
     * Columns per breakpoint (`default` for every width).
     *
     * @var array<string, int>
     */
    public array $columns = [];

    public bool $isBulkToggleable = false;

    /**
     * What stands in place of the options when there are none: a translation key or plain text.
     */
    public string $emptyLabel = 'hata::forms.checkbox_list.empty';

    /**
     * @var (Closure(Model, array<int, int|string>, ?FormContext): void)|null
     */
    public ?Closure $saveRelationshipsCallback = null;

    /**
     * The options, `value => label`: a label is a translation key or plain text. A nested array is a group, as in
     * Filament's `Select`: `['hata::permissions.groups.users' => ['users.view' => '…', 'users.edit' => '…']]` draws
     * the group's label above its options (a group label is a translation key or plain text). A `Closure` gives them
     * when the form draws or validates, told by name `$record` (null on a create form), `$context` and `$operation`.
     *
     * @param  array<array-key, string|array<array-key, string>>|Closure  $options
     */
    public function options(array|Closure $options): static
    {
        $this->options = $options;

        return $this;
    }

    /**
     * In a resource's form: the related records of the model's `belongsToMany` relation (Filament's name), by default
     * the relation named like the field (`CheckboxList::make('roles')->relationship()`), each named by the related
     * attribute `$titleAttribute`, ordered by it unless `$modifyQueryUsing` orders them. `$modifyQueryUsing(Builder
     * $query)` narrows the related records offered. The checked keys are synced into the pivot table after the record
     * is saved (`saveRelationshipsUsing()` replaces that).
     *
     * @param  (Closure(Builder<Model>): mixed)|null  $modifyQueryUsing
     */
    public function relationship(?string $name = null, string $titleAttribute = 'name', ?Closure $modifyQueryUsing = null): static
    {
        $this->relation = $name ?? $this->name;
        $this->titleAttribute = $titleAttribute;
        $this->modifyQuery = $modifyQueryUsing;

        return $this;
    }

    /**
     * Names each related record by a closure instead of the title attribute (Filament's name): `fn (Model $record) =>
     * __('roles.'.$record->name)`. The related records are then read as models (one query still).
     *
     * @param  Closure(Model): string  $callback
     */
    public function getOptionLabelFromRecordUsing(Closure $callback): static
    {
        $this->optionLabelFromRecord = $callback;

        return $this;
    }

    /**
     * Disables the options the closure says yes to (Filament's name), told by name `$value` (the option's value, a
     * string), `$label`, `$record` (null on a create form), `$context` (the actor is `$context->actor`) and
     * `$operation`. A disabled option is drawn disabled, and a save keeps its stored state whatever the request sends.
     * A resource's and a page's field only (`problemIn()`).
     */
    public function disableOptionWhen(Closure $callback): static
    {
        $this->disableOptionWhenCallback = $callback;

        return $this;
    }

    /**
     * A line of text under an option (Filament's name): `value => text` (a translation key or plain text), or a closure
     * giving them, told by name `$record`, `$context` and `$operation`; for one, why an option is disabled.
     *
     * @param  array<array-key, string>|Closure  $descriptions
     */
    public function descriptions(array|Closure $descriptions): static
    {
        $this->descriptions = $descriptions;

        return $this;
    }

    /**
     * The text shown when there are no options, where the usual "nothing to choose from" says too little.
     */
    public function emptyLabel(string $text): static
    {
        $this->emptyLabel = $text;

        return $this;
    }

    /**
     * Lays the options out in columns (Filament's name): a number of columns from the `lg` breakpoint up (one below),
     * or a number per breakpoint (`['default' => 1, 'sm' => 2, 'xl' => 3]`), 1 to 12.
     *
     * @param  int|array<string, int>  $columns
     *
     * @throws InvalidArgumentException for an unknown breakpoint or a count outside 1 to 12
     */
    public function columns(int|array $columns): static
    {
        $columns = ResponsiveColumns::columns($columns, "The CheckboxList [{$this->name}]'s columns()");
        $this->columns = $columns;

        return $this;
    }

    /**
     * "Select all" and "Clear all" above the options, or above each group's (Filament's name); they check and uncheck
     * only the options that are not disabled (`InteractsWithForm::toggleCheckboxListOptions()`).
     */
    public function bulkToggleable(bool $condition = true): static
    {
        $this->isBulkToggleable = $condition;

        return $this;
    }

    /**
     * Saves the relation itself instead of `sync()` (Filament's name): called by `SaveRecord` after the record is
     * saved, inside its transaction, with by name `$record`, `$state` (the checked keys, disabled options already
     * kept as stored; ints for an integer key) and `$context` (the form's `FormContext`: the actor is
     * `$context->actor`). A `ProtectedActionException` thrown here rolls the save back and shows on the form.
     *
     * On a list of fixed options (a resource's form only) it makes the list one that is saved after the record, never
     * written to an attribute: the closure gets the checked values as strings, and the stored state is read with
     * `formatStateUsing()` (`fn (?Model $record) => $record?->permissions->pluck('name')->all() ?? []`).
     *
     * @param  Closure(Model, array<int, int|string>, ?FormContext): void  $callback
     */
    public function saveRelationshipsUsing(Closure $callback): static
    {
        $this->saveRelationshipsCallback = $callback;

        return $this;
    }

    /**
     * Whether the field sets a `belongsToMany` relation rather than holding fixed options.
     */
    public function isRelationship(): bool
    {
        return $this->relation !== null;
    }

    /**
     * Whether the list is saved after the record rather than written to an attribute: a relationship, or fixed options
     * with `saveRelationshipsUsing()`.
     */
    public function savesRelationship(): bool
    {
        return $this->relation !== null || $this->saveRelationshipsCallback !== null;
    }

    /**
     * The options for the form, `value => label` with string values: the fixed ones (a closure called), or the related
     * records (one query), read from `$record`, else from a new model of the context's resource.
     *
     * @return array<string, string>
     *
     * @throws LogicException when a relationship field has neither a record nor a resource to read the relation from
     */
    public function getOptions(?Model $record = null, ?FormContext $context = null): array
    {
        if ($this->isRelationship()) {
            $model = $record ?? $context?->resource?->newModel() ?? throw new LogicException("The CheckboxList [{$this->name}] reads its options from the relation [{$this->relation}]: give it the record or a resource's form context.");

            return $this->relatedOptions($model);
        }

        $list = [];

        foreach ($this->getOptionGroups($record, $context) as $group) {
            $list += $group['options'];
        }

        return $list;
    }

    /**
     * The options in their groups, in order: a nested array of `options()` is a group with its label, the options
     * outside any group are groups without a label (each run of them one group). A relationship field's are one group.
     *
     * @return list<array{label: ?string, options: array<string, string>}>
     */
    public function getOptionGroups(?Model $record = null, ?FormContext $context = null): array
    {
        if ($this->isRelationship()) {
            return [['label' => null, 'options' => $this->getOptions($record, $context)]];
        }

        $options = $this->options instanceof Closure
            ? Evaluator::evaluate($this->options, ['record' => $record, 'context' => $context, 'operation' => self::operation($record, $context)])
            : $this->options;
        $groups = [];
        $loose = null;

        foreach (is_array($options) ? $options : [] as $value => $label) {
            if (is_array($label)) {
                if ($loose !== null) {
                    $groups[] = $loose;
                    $loose = null;
                }

                $grouped = [];

                foreach ($label as $optionValue => $optionLabel) {
                    $grouped[(string) $optionValue] = is_scalar($optionLabel) ? (string) $optionLabel : '';
                }

                $groups[] = ['label' => (string) $value, 'options' => $grouped];

                continue;
            }

            $loose ??= ['label' => null, 'options' => []];
            $loose['options'][(string) $value] = is_scalar($label) ? (string) $label : '';
        }

        if ($loose !== null) {
            $groups[] = $loose;
        }

        return $groups;
    }

    /**
     * The values of the options `disableOptionWhen()` disables in the form of the record and context.
     *
     * @param  array<string, string>  $options
     * @return list<string>
     */
    public function disabledValues(array $options, ?Model $record = null, ?FormContext $context = null): array
    {
        if ($this->disableOptionWhenCallback === null) {
            return [];
        }

        $operation = self::operation($record, $context);
        $disabled = [];

        foreach ($options as $value => $label) {
            if (Evaluator::evaluate($this->disableOptionWhenCallback, ['value' => (string) $value, 'label' => $label, 'record' => $record, 'context' => $context, 'operation' => $operation])) {
                $disabled[] = (string) $value;
            }
        }

        return $disabled;
    }

    /**
     * The lines under the options, `value => text`.
     *
     * @return array<string, string>
     */
    public function getDescriptions(?Model $record = null, ?FormContext $context = null): array
    {
        $descriptions = $this->descriptions instanceof Closure
            ? Evaluator::evaluate($this->descriptions, ['record' => $record, 'context' => $context, 'operation' => self::operation($record, $context)])
            : $this->descriptions;
        $list = [];

        foreach (is_array($descriptions) ? $descriptions : [] as $value => $text) {
            if (is_string($text) && $text !== '') {
                $list[(string) $value] = $text;
            }
        }

        return $list;
    }

    /**
     * The rules of the list's values in the form of the record and context: the list holds at most as many values as
     * there are options (`validation.max.array`), and each value is an option (`validation.in`). The options are read
     * once, the first time either rule runs (one query for a relationship field), into a set looked up by key, so the
     * check costs one lookup per value.
     *
     * @return array{Closure, Closure} the list's rule and each value's
     */
    public function optionRules(?Model $record = null, ?FormContext $context = null): array
    {
        $set = null;
        $options = function () use ($record, $context, &$set): array {
            return $set ??= array_fill_keys(array_map(strval(...), array_keys($this->getOptions($record, $context))), true);
        };

        return [
            function (string $attribute, mixed $value, Closure $fail) use ($options): void {
                $max = count($options());

                if (is_array($value) && count($value) > $max) {
                    $fail(__('validation.max.array', ['max' => $max]));
                }
            },
            function (string $attribute, mixed $value, Closure $fail) use ($options): void {
                if (! is_scalar($value) || ! isset($options()[(string) $value])) {
                    $fail(__('validation.in'));
                }
            },
        ];
    }

    /**
     * The rule that each checked value is an option of the form (`optionRules()`' second).
     */
    public function optionRule(?Model $record = null, ?FormContext $context = null): Closure
    {
        return $this->optionRules($record, $context)[1];
    }

    /**
     * The values a save keeps of the list (Hata's guard of `disableOptionWhen()`): what the request sent without the
     * disabled options, and the disabled options the stored state holds; so a disabled option keeps its stored state
     * whatever the request sends, and a new record (nothing stored) never gets one. `$options` are the form's options;
     * `$stored` may be a closure giving the stored state, called only when some option is disabled.
     *
     * @param  array<string, string>  $options
     * @return list<string>
     */
    public function keepDisabled(mixed $state, mixed $stored, array $options, ?Model $record = null, ?FormContext $context = null): array
    {
        $checked = self::values($state);

        if ($this->disableOptionWhenCallback === null) {
            return $checked;
        }

        $disabled = $this->disabledValues($options, $record, $context);

        if ($disabled === []) {
            return $checked;
        }

        $stored = $stored instanceof Closure ? $stored() : $stored;

        return array_values(array_unique([...array_diff($checked, $disabled), ...array_intersect(self::values($stored), $disabled)]));
    }

    /**
     * The values a bulk toggle sets (`bulkToggleable()`): the checked ones with every option of `$options` that is
     * not disabled checked (`$checked` true) or unchecked; a disabled option stays as it is.
     *
     * @param  array<string, string>  $options
     * @param  list<string>  $disabled
     * @return list<string>
     */
    public function toggled(mixed $state, array $options, array $disabled, bool $checked): array
    {
        $current = self::values($state);
        $enabled = array_values(array_diff(array_map(strval(...), array_keys($options)), $disabled));

        return $checked
            ? array_values(array_unique([...$current, ...$enabled]))
            : array_values(array_diff($current, $enabled));
    }

    /**
     * The keys of the related records the record holds: from the loaded relation, else one query of the keys only.
     *
     * @return list<string>
     */
    public function relatedKeys(Model $record): array
    {
        $relation = $this->relationOf($record);

        $keys = $record->relationLoaded((string) $this->relation)
            ? $record->getRelation((string) $this->relation)->pluck($relation->getRelatedKeyName())->all()
            : $relation->allRelatedIds()->all();

        return self::values($keys);
    }

    /**
     * Writes the checked keys into the relation of the saved record (`SaveRecord`, inside its transaction): a disabled
     * option keeps its stored state (`keepDisabled()`: one query for the options and one for the stored keys, only
     * when some option may be disabled), then `saveRelationshipsUsing()` or `sync()`. The record's loaded relation is
     * dropped, so it is read fresh. A list of fixed options hands the kept values to `saveRelationshipsUsing()`, its
     * stored state read with `formatStateUsing()`.
     */
    public function saveRelationship(Model $record, mixed $state, bool $isNew, ?FormContext $context = null): void
    {
        $formRecord = $isNew ? null : $record;

        if (! $this->isRelationship()) {
            if ($this->saveRelationshipsCallback === null) {
                return;
            }

            $checked = $this->disableOptionWhenCallback === null ? self::values($state) : $this->keepDisabled(
                $state,
                fn (): mixed => $isNew ? [] : $this->formatState(null, $record, $context),
                $this->getOptions($formRecord, $context),
                $formRecord,
                $context,
            );

            Evaluator::evaluate($this->saveRelationshipsCallback, ['record' => $record, 'state' => $checked, 'context' => $context]);

            return;
        }

        $relation = $this->relationOf($record);
        $checked = $this->disableOptionWhenCallback === null ? self::values($state) : $this->keepDisabled(
            $state,
            fn (): array => $isNew ? [] : $relation->allRelatedIds()->all(),
            $this->relatedOptions($record),
            $formRecord,
            $context,
        );

        $integer = in_array($relation->getRelated()->getKeyType(), ['int', 'integer'], true);
        $keys = array_map(fn (string $key): int|string => $integer && ctype_digit($key) ? (int) $key : $key, $checked);

        if ($this->saveRelationshipsCallback !== null) {
            Evaluator::evaluate($this->saveRelationshipsCallback, ['record' => $record, 'state' => $keys, 'context' => $context]);
        } else {
            $relation->sync($keys);
        }

        $record->unsetRelation((string) $this->relation);
    }

    /**
     * The grid classes of `columns()`: one column below the first breakpoint given.
     */
    public function gridClasses(): string
    {
        if ($this->columns === []) {
            return '';
        }

        // The group's own margin between checkboxes gives way to the grid's gaps.
        $classes = ['grid', 'gap-x-6', 'gap-y-3', '*:data-flux-field:mb-0!', isset($this->columns['default']) ? '' : 'grid-cols-1', ...ResponsiveColumns::classes($this->columns, 'grid-cols')];

        return implode(' ', array_filter($classes));
    }

    /**
     * @return BelongsToMany<Model, Model>
     *
     * @throws InvalidArgumentException when the model has no `belongsToMany` relation of the field's relation name
     */
    public function relationOf(Model $model): BelongsToMany
    {
        $name = (string) $this->relation;
        $relation = $name !== '' && method_exists($model, $name) ? $model->{$name}() : null;

        if (! $relation instanceof BelongsToMany) {
            throw new InvalidArgumentException('The model ['.$model::class."] has no belongsToMany relation [{$name}] for the CheckboxList [{$this->name}].");
        }

        return $relation;
    }

    protected function typeRules(): array
    {
        return ['array'];
    }

    /**
     * The field's own rules and each value's: an option of the field (`optionRule()`, without a record; the form's
     * `rules()` gives it the record and context).
     */
    public function rulesAt(string $attribute): array
    {
        [$list, $value] = $this->optionRules();

        return [$attribute => [...$this->validationRules(), $list], "{$attribute}.*" => [$value]];
    }

    public function toStorage(mixed $formValue): mixed
    {
        return self::values($formValue);
    }

    public function toForm(mixed $stored): mixed
    {
        return self::values($stored);
    }

    public function searchText(mixed $stored): string
    {
        return is_array($stored) ? implode(' ', array_filter($stored, is_string(...))) : '';
    }

    /**
     * A relationship field's own rules: only a resource's form holds one (`onlyInResources()`), never `shared()` or
     * searched (the related records are no column of the record).
     */
    public function problemIn(FormPlace $place): ?string
    {
        if ($this->savesRelationship() && $place === FormPlace::Resource) {
            if ($this->isShared) {
                return 'uses shared() on a relationship (its related records are rows of a pivot table, not a column of the record). Remove shared().';
            }

            if ($this->isSearchable) {
                return 'uses searchable() on a relationship (its related records are no column of the record to index). Remove searchable().';
            }
        }

        if ($this->disableOptionWhenCallback !== null && ($place === FormPlace::ContentType || $place === FormPlace::ThemeSettings)) {
            $noun = $place === FormPlace::ContentType ? 'content type' : 'theme setting';

            return "uses disableOptionWhen(): only a resource's or a page's field may (a {$noun} has no rule yet for keeping a disabled option's stored state). Remove disableOptionWhen().";
        }

        if ($place === FormPlace::Action && $this->disableOptionWhenCallback !== null) {
            return "uses disableOptionWhen(): it keeps a disabled option's state by the page's own form (its kept values), not an action's. Remove disableOptionWhen().";
        }

        return parent::problemIn($place);
    }

    public function canSitIn(RowPlace $place): bool
    {
        return ! $this->savesRelationship();
    }

    public function usableInThemeSettings(): bool
    {
        return ! $this->savesRelationship();
    }

    public function onlyInResources(): bool
    {
        return $this->savesRelationship();
    }

    public function view(): string
    {
        return 'checkbox-list';
    }

    /**
     * @return array<string, string>
     */
    private function relatedOptions(Model $model): array
    {
        $relation = $this->relationOf($model);
        $related = $relation->getRelated();
        $query = $related->newQuery();

        if ($this->modifyQuery !== null) {
            ($this->modifyQuery)($query);
        }

        if (($query->getQuery()->orders ?? []) === []) {
            $query->orderBy($related->qualifyColumn($this->titleAttribute))->orderBy($related->qualifyColumn($relation->getRelatedKeyName()));
        }

        $keyName = $relation->getRelatedKeyName();

        if ($this->optionLabelFromRecord !== null) {
            $options = [];

            foreach ($query->get() as $record) {
                $options[(string) $record->getAttribute($keyName)] = (string) Evaluator::evaluate($this->optionLabelFromRecord, ['record' => $record]);
            }

            return $options;
        }

        $rows = $query->toBase()
            ->select([$related->qualifyColumn($keyName).' as choice_key', $related->qualifyColumn($this->titleAttribute).' as choice_label'])
            ->get();
        $options = [];

        foreach ($rows as $row) {
            $options[is_scalar($row->choice_key ?? null) ? (string) $row->choice_key : ''] = is_scalar($row->choice_label ?? null) ? (string) $row->choice_label : '';
        }

        return $options;
    }

    /**
     * The checked values of a form or stored value, as strings, once each, in order.
     *
     * @return list<string>
     */
    private static function values(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_unique(array_map(strval(...), array_filter($value, is_scalar(...)))));
    }
}
