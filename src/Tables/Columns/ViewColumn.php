<?php

namespace Hata\Tables\Columns;

/**
 * A column drawn by a Blade view of the site's (`ViewColumn::make('stock')` with `view()` naming it), rendered with
 * `['record' => …, 'context' => …]`.
 */
class ViewColumn extends Column
{
    protected string $format = 'view';

    /**
     * A Blade view drawing the cell, rendered with `['record' => …, 'context' => …]`.
     */
    public function view(string $view): static
    {
        $this->view = $view;

        return $this;
    }
}
