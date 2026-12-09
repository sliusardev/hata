<?php

namespace Hata\Tables\Filters;

/**
 * The list narrowed to one value of an attribute (`SelectFilter::make('status')->options([...])`), or to the records
 * that belong to one related record (`SelectFilter::make('maker')->relationship('maker', 'name')`, at most
 * `RELATION_LIMIT` of them, ordered by the title attribute).
 */
class SelectFilter extends Filter
{
    /**
     * The values to choose from: value => label (a translation key or a plain string).
     *
     * @param  array<array-key, string>  $options
     */
    public function options(array $options): static
    {
        $this->kind = 'select';
        $this->options = $options;

        return $this;
    }

    /**
     * The records of the model's `belongsTo` relation, each named by the related attribute.
     */
    public function relationship(string $name, string $titleAttribute = 'name'): static
    {
        $this->kind = 'relation';
        $this->relation = $name;
        $this->titleAttribute = $titleAttribute;

        return $this;
    }
}
