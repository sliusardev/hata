<?php

namespace Hata\Forms\Components;

use Hata\Forms\Components\Concerns\HasPlaceholder;
use Hata\Forms\Components\Concerns\HasSearchableOptions;
use Hata\Forms\Components\Relationships\BelongsToSelect;
use Illuminate\Validation\Rule;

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
     * @var array<string, string>
     */
    public array $options = [];

    /**
     * @param  array<string, string>  $options  value => translation key or label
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
        return BelongsToSelect::from($this, $name, $titleAttribute);
    }

    protected function typeRules(): array
    {
        return [Rule::in(array_keys($this->options))];
    }

    public function toStorage(mixed $formValue): mixed
    {
        return is_string($formValue) && $formValue !== '' ? $formValue : null;
    }

    public function toForm(mixed $stored): mixed
    {
        return is_string($stored) ? $stored : '';
    }

    public function view(): string
    {
        return 'select';
    }
}
