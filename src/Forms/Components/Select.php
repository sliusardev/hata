<?php

namespace Hata\Forms\Components;

use Closure;
use Hata\Forms\Components\Concerns\HasPlaceholder;
use Hata\Forms\Components\Concerns\HasSearchableOptions;
use Hata\Forms\Components\Relationships\BelongsToSelect;
use Hata\Forms\FormPlace;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Evaluator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use LogicException;

class Select extends Field
{
    use HasPlaceholder;
    use HasSearchableOptions;

    /**
     * Above this many options (the empty choice not counted) a select's dropdown searches on its own, unless
     * `searchable(false)`.
     */
    public const int SEARCH_THRESHOLD = 7;

    /**
     * The most results one server-side search (`getSearchResultsUsing()`) answers with.
     */
    public const int SEARCH_RESULTS_LIMIT = 50;

    /**
     * @var array<int|string, string>
     */
    public array $options = [];

    /**
     * Which options are drawn disabled (`disableOptionWhen()`).
     */
    public ?Closure $disableOptionWhenCallback = null;

    /**
     * The translation key of a disabled option's refusal (`disableOptionWhen()`'s `$message`).
     */
    public ?string $disabledOptionMessage = null;

    /**
     * The server-side search of the dropdown (`getSearchResultsUsing()`).
     */
    public ?Closure $searchResultsCallback = null;

    /**
     * The label of a value the options do not hold (`getOptionLabelUsing()`).
     */
    public ?Closure $optionLabelCallback = null;

    /**
     * Whether the empty choice is offered (`selectablePlaceholder()`).
     */
    public bool $hasSelectablePlaceholder = true;

    /**
     * The record and context the field was resolved for (`resolvedFor()`), so validating a value the options do not
     * hold asks `getOptionLabelUsing()` with them.
     */
    private ?Model $resolvedRecord = null;

    private ?FormContext $resolvedContext = null;

    /**
     * @param  array<int|string, string>  $options  value => translation key or label (an integer key is compared as its digits)
     */
    public function options(array $options): static
    {
        $this->options = $options;

        return $this;
    }

    /**
     * `selectablePlaceholder(false)` leaves the empty choice out (Filament's name): for a required select with a
     * `default()`, where it could only be refused.
     */
    public function selectablePlaceholder(bool $condition = true): static
    {
        $this->hasSelectablePlaceholder = $condition;

        return $this;
    }

    /**
     * In a resource's form: the record the model belongs to, chosen among the related records
     * (`Select::make('maker_id')->relationship('maker', 'name')`): the model's `belongsTo` relation and the related
     * attribute that names a record. The field is named by the relation's foreign key and becomes a `BelongsToSelect`
     * carrying what was set so far; see that class.
     */
    /**
     * A row also refuses the server-side search and the disabled options: a row's select is neither found by the
     * page's search call nor checked against its disabled options on save.
     */
    public function problemInRow(RowPlace $place = RowPlace::Row): ?string
    {
        $item = self::itemNoun($place);

        return match (true) {
            $this->searchResultsCallback !== null || $this->optionLabelCallback !== null => "uses getSearchResultsUsing() or getOptionLabelUsing() (a {$item} draws its options from options()). Remove them",
            $this->disableOptionWhenCallback !== null => "uses disableOptionWhen() (a {$item} does not check disabled options on save). Remove disableOptionWhen()",
            default => parent::problemInRow($place),
        };
    }

    public function relationship(string $name, string $titleAttribute = 'name'): BelongsToSelect
    {
        if ($this->disableOptionWhenCallback !== null || $this->searchResultsCallback !== null || $this->optionLabelCallback !== null) {
            throw new LogicException("The select [{$this->name}] uses disableOptionWhen(), getSearchResultsUsing() or getOptionLabelUsing(), which a relationship select does not take (it searches its records itself). Remove them or relationship().");
        }

        return BelongsToSelect::from($this, $name, $titleAttribute);
    }

    /**
     * Disables the options the closure says yes to (Filament's name), told by name `$value` (the option's value, a
     * string), `$label`, `$record` (null on a create form), `$context` (the actor is `$context->actor`) and
     * `$operation`. A disabled option is drawn disabled, and the form refuses it unless it is the value the form was
     * filled with (a saved record's, a page form's `fill()`), so a value set earlier can stay, with "This option is
     * not available." (`hata::forms.option_unavailable`) or the translation key `$message`. A resource's and a page's
     * field only, not `translatable()` (`problemIn()`).
     */
    public function disableOptionWhen(?Closure $callback, ?string $message = null): static
    {
        $this->disableOptionWhenCallback = $callback;
        $this->disabledOptionMessage = $message;

        return $this;
    }

    /**
     * Searches the options on the server as the user types (Filament's name), for a choice among more records than a
     * page should hold: the closure gets by name `$search` (the typed text, trimmed, at most 100 characters), `$record`,
     * `$context` and `$operation`, and returns `value => label`, of which the first `SEARCH_RESULTS_LIMIT` (50) are
     * shown. The dropdown asks for them with one Livewire call per pause in typing (`InteractsWithForm::searchFormSelect()`),
     * and the page draws only the chosen value's option, labelled by `getOptionLabelUsing()`, which it needs too. A
     * resource's and a page's field only, not `translatable()` (`problemIn()`).
     */
    public function getSearchResultsUsing(?Closure $callback): static
    {
        $this->searchResultsCallback = $callback;

        return $this;
    }

    /**
     * The label of a value (Filament's name): the closure gets by name `$value` (a string), `$record`, `$context` and
     * `$operation`, and returns the label, or null for a value that may not be chosen (the form refuses it). Asked for
     * the chosen value when the field draws and when the form validates (then without `$record` and `$context`, which
     * are null), for a value `options()` does not hold.
     */
    public function getOptionLabelUsing(?Closure $callback): static
    {
        $this->optionLabelCallback = $callback;

        return $this;
    }

    /**
     * Whether the dropdown searches on the server (`getSearchResultsUsing()`).
     */
    public function searchesOnServer(): bool
    {
        return $this->searchResultsCallback !== null;
    }

    /**
     * The first `SEARCH_RESULTS_LIMIT` results of the server-side search, as `[value, label]` pairs in order.
     *
     * @return list<array{value: string, label: string}>
     */
    public function getSearchResults(string $search, ?Model $record = null, ?FormContext $context = null): array
    {
        if ($this->searchResultsCallback === null) {
            return [];
        }

        $found = Evaluator::evaluate($this->searchResultsCallback, ['search' => mb_substr(trim($search), 0, 100), 'record' => $record, 'context' => $context, 'operation' => self::operation($record, $context)]);
        $results = [];

        foreach (is_iterable($found) ? $found : [] as $value => $label) {
            if (count($results) === self::SEARCH_RESULTS_LIMIT) {
                break;
            }

            $results[] = ['value' => (string) $value, 'label' => (string) $label];
        }

        return $results;
    }

    /**
     * The label of a value: the option's (as declared: a translation key or text), else `getOptionLabelUsing()`'s,
     * else null. Blank has none.
     */
    public function getOptionLabel(mixed $value, ?Model $record = null, ?FormContext $context = null): ?string
    {
        if (! is_string($value) && ! is_int($value) || (string) $value === '') {
            return null;
        }

        if (array_key_exists((string) $value, $this->options)) {
            return $this->options[(string) $value];
        }

        if ($this->optionLabelCallback === null) {
            return null;
        }

        $label = Evaluator::evaluate($this->optionLabelCallback, ['value' => (string) $value, 'record' => $record, 'context' => $context, 'operation' => self::operation($record, $context)]);

        return is_string($label) ? $label : null;
    }

    /**
     * The options the field draws for its current value: `options()`, and the current value's own option when they do
     * not hold it (labelled by `getOptionLabelUsing()`; one lookup).
     *
     * @return array<int|string, string>
     */
    public function optionsFor(mixed $value, ?Model $record = null, ?FormContext $context = null): array
    {
        $options = $this->options;

        if ((is_string($value) || is_int($value)) && (string) $value !== '' && ! array_key_exists((string) $value, $options) && $this->optionLabelCallback !== null) {
            $label = $this->getOptionLabel($value, $record, $context);

            if ($label !== null) {
                $options[(string) $value] = $label;
            }
        }

        return $options;
    }

    /**
     * The values of the options `disableOptionWhen()` disables in the form of the record and context; the closure is
     * asked once per option.
     *
     * @return list<string>
     */
    public function disabledValues(?Model $record = null, ?FormContext $context = null): array
    {
        if ($this->disableOptionWhenCallback === null) {
            return [];
        }

        $operation = self::operation($record, $context);
        $disabled = [];

        foreach ($this->options as $value => $label) {
            if (Evaluator::evaluate($this->disableOptionWhenCallback, ['value' => (string) $value, 'label' => $label, 'record' => $record, 'context' => $context, 'operation' => $operation])) {
                $disabled[] = (string) $value;
            }
        }

        return $disabled;
    }

    /**
     * The rule that refuses a disabled option unless it is `$kept` (the value the form started with).
     */
    public function disabledOptionRule(mixed $kept, ?Model $record = null, ?FormContext $context = null): Closure
    {
        $disabled = $this->disabledValues($record, $context);

        return function (string $attribute, mixed $value, Closure $fail) use ($disabled, $kept): void {
            if ((is_string($value) || is_int($value)) && in_array((string) $value, $disabled, true) && (string) $value !== (is_scalar($kept) ? (string) $kept : null)) {
                $fail($this->disabledOptionMessage ?? 'hata::forms.option_unavailable')->translate();
            }
        };
    }

    /**
     * With `getOptionLabelUsing()`, the field as validated for a record: the callback is asked with it.
     */
    public function resolvedFor(?Model $record = null, ?FormContext $context = null): static
    {
        $field = parent::resolvedFor($record, $context);

        if ($this->optionLabelCallback === null) {
            return $field;
        }

        $field = $field === $this ? clone $this : $field;
        $field->resolvedRecord = $record;
        $field->resolvedContext = $context;

        return $field;
    }

    /**
     * The value is one of the options; with `getOptionLabelUsing()`, a value it gives a label for (asked with the record
     * the field was resolved for) is one too.
     */
    protected function typeRules(): array
    {
        if ($this->optionLabelCallback === null) {
            return [Rule::in(array_map('strval', array_keys($this->options)))];
        }

        return [function (string $attribute, mixed $value, Closure $fail): void {
            if ($value !== null && $value !== '' && $this->getOptionLabel($value, $this->resolvedRecord, $this->resolvedContext) === null) {
                $fail('validation.in')->translate();
            }
        }];
    }

    public function problemIn(FormPlace $place): ?string
    {
        if ($this->disableOptionWhenCallback !== null && ($place === FormPlace::ContentType || $place === FormPlace::ThemeSettings)) {
            $noun = $place === FormPlace::ContentType ? 'content type' : 'theme setting';

            return "uses disableOptionWhen(): only a resource's or a page's field may (a {$noun} has no rule yet for keeping a disabled option's stored value). Remove disableOptionWhen().";
        }

        if ($this->disableOptionWhenCallback !== null && $this->isTranslatable) {
            return 'uses disableOptionWhen() with translatable(): a value per language has no kept value to compare with. Remove one of them.';
        }

        if ($this->searchResultsCallback !== null && ($place === FormPlace::ContentType || $place === FormPlace::ThemeSettings)) {
            return "uses getSearchResultsUsing(): only a resource's or a page's field may (the search is a call to the form's page). Remove getSearchResultsUsing().";
        }

        if ($place === FormPlace::Action && $this->disableOptionWhenCallback !== null) {
            return "uses disableOptionWhen(): it keeps a disabled option's value by the page's own form (its kept values), not an action's. Remove disableOptionWhen().";
        }

        if ($this->searchResultsCallback !== null && $place === FormPlace::RelationPivot) {
            return "uses getSearchResultsUsing(): a relation manager's pivot form runs no field code (the search is a call to the dialog's form). Use options().";
        }

        if ($this->searchResultsCallback !== null && $this->isTranslatable) {
            return 'uses getSearchResultsUsing() with translatable(): the search answers one value, not a value per language. Remove one of them.';
        }

        if ($this->searchResultsCallback !== null && $this->disableOptionWhenCallback !== null) {
            return 'uses getSearchResultsUsing() with disableOptionWhen(): a result the search finds is not asked whether it is disabled. Leave the result out of the search instead.';
        }

        if ($this->searchResultsCallback !== null && $this->optionLabelCallback === null) {
            return 'uses getSearchResultsUsing() without getOptionLabelUsing(): the page draws only the chosen value\'s option, and needs its label. Add getOptionLabelUsing().';
        }

        return parent::problemIn($place);
    }

    public function toStorage(mixed $formValue): mixed
    {
        return is_string($formValue) && $formValue !== '' ? $formValue : null;
    }

    /**
     * The option's value as a string: a stored string, or an integer key (a record's id) as its digits.
     */
    public function toForm(mixed $stored): mixed
    {
        return is_string($stored) || is_int($stored) ? (string) $stored : '';
    }

    public function view(): string
    {
        return 'select';
    }
}
