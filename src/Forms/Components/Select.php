<?php

namespace Hata\Forms\Components;

use Closure;
use Hata\Forms\Components\Concerns\HasPlaceholder;
use Hata\Forms\Components\Concerns\HasSearchableOptions;
use Hata\Forms\Components\Relationships\BelongsToSelect;
use Hata\Forms\FormPlace;
use Hata\Support\Admin\Forms\FormContext;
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
     * @var array<int|string, string>
     */
    public array $options = [];

    /**
     * Which options are drawn disabled (`disableOptionWhen()`).
     */
    public ?Closure $disableOptionWhenCallback = null;

    /**
     * @param  array<int|string, string>  $options  value => translation key or label (an integer key is compared as its digits)
     */
    public function options(array $options): static
    {
        $this->options = $options;

        return $this;
    }

    /**
     * In a resource's form: the record the model belongs to, chosen among the related records
     * (`Select::make('maker_id')->relationship('maker', 'name')`): the model's `belongsTo` relation and the related
     * attribute that names a record. The field is named by the relation's foreign key and becomes a `BelongsToSelect`
     * carrying what was set so far; see that class.
     */
    public function relationship(string $name, string $titleAttribute = 'name'): BelongsToSelect
    {
        if ($this->disableOptionWhenCallback !== null) {
            throw new LogicException("The select [{$this->name}] uses disableOptionWhen(), which a relationship select does not take. Remove disableOptionWhen() or relationship().");
        }

        return BelongsToSelect::from($this, $name, $titleAttribute);
    }

    /**
     * Disables the options the closure says yes to (Filament's name), told by name `$value` (the option's value, a
     * string), `$label`, `$record` (null on a create form), `$context` (the actor is `$context->actor`) and
     * `$operation`. A disabled option is drawn disabled, and the form refuses it unless it is the value the form was
     * filled with (a saved record's, a page form's `fill()`), so a value set earlier can stay. A resource's and a
     * page's field only, not `translatable()` (`problemIn()`).
     */
    public function disableOptionWhen(?Closure $callback): static
    {
        $this->disableOptionWhenCallback = $callback;

        return $this;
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
            if (self::evaluate($this->disableOptionWhenCallback, ['value' => (string) $value, 'label' => $label, 'record' => $record, 'context' => $context, 'operation' => $operation])) {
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
                $fail('validation.in')->translate();
            }
        };
    }

    protected function typeRules(): array
    {
        return [Rule::in(array_map('strval', array_keys($this->options)))];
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
