<?php

namespace Hata\Tables\Columns;

/**
 * A column drawing a yes/no value as an icon (`IconColumn::make('featured')->boolean()`).
 */
class IconColumn extends Column
{
    protected string $format = 'boolean';

    /**
     * Draws the value as a yes or no icon (the only kind of icon column Hata has, so also the default).
     */
    public function boolean(): static
    {
        $this->format = 'boolean';

        return $this;
    }
}
