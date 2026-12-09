<?php

namespace Hata\Tables\Filters;

/**
 * A boolean attribute, yes or no (`TernaryFilter::make('featured')`); empty lists both.
 */
class TernaryFilter extends Filter
{
    protected string $kind = 'toggle';
}
