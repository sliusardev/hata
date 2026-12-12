<?php

namespace Hata\Tables\Columns\Layout;

use InvalidArgumentException;

/**
 * Columns and layout components one under another in a card (`Stack::make([...])->space(2)`).
 */
class Stack extends Component
{
    protected int $space = 1;

    /**
     * The gap between the lines: 1 (small, the default), 2 or 3.
     */
    public function space(int $space): static
    {
        if (! in_array($space, [1, 2, 3], true)) {
            throw new InvalidArgumentException("A Stack's space() is 1, 2 or 3, [{$space}] given.");
        }

        $this->space = $space;

        return $this;
    }

    public function classes(): string
    {
        return match ($this->space) {
            2 => 'flex min-w-0 flex-col gap-2',
            3 => 'flex min-w-0 flex-col gap-4',
            default => 'flex min-w-0 flex-col gap-1',
        };
    }
}
