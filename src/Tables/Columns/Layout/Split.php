<?php

namespace Hata\Tables\Columns\Layout;

use InvalidArgumentException;

/**
 * Columns and layout components side by side in a card (`Split::make([...])`), from a breakpoint up with
 * `from('md')` (one under another below it). A column takes the free width unless `grow(false)`.
 */
class Split extends Component
{
    protected ?string $from = null;

    /**
     * Side by side from `sm`, `md`, `lg` or `xl` up; one under another below.
     */
    public function from(string $breakpoint): static
    {
        if (! in_array($breakpoint, ['sm', 'md', 'lg', 'xl'], true)) {
            throw new InvalidArgumentException("A Split's from() is sm, md, lg or xl, [{$breakpoint}] given.");
        }

        $this->from = $breakpoint;

        return $this;
    }

    public function classes(): string
    {
        return match ($this->from) {
            'sm' => 'flex min-w-0 flex-col gap-2 sm:flex-row sm:items-center sm:gap-3',
            'md' => 'flex min-w-0 flex-col gap-2 md:flex-row md:items-center md:gap-3',
            'lg' => 'flex min-w-0 flex-col gap-2 lg:flex-row lg:items-center lg:gap-3',
            'xl' => 'flex min-w-0 flex-col gap-2 xl:flex-row xl:items-center xl:gap-3',
            default => 'flex min-w-0 flex-row flex-wrap items-center gap-x-3 gap-y-1',
        };
    }
}
