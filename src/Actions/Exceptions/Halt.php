<?php

namespace Hata\Actions\Exceptions;

use RuntimeException;

/**
 * Thrown by `Action::halt()` (the action stops, its modal stays open with its data) and `Action::cancel()` (the action
 * stops and its modal closes): caught by the runner (`InteractsWithActions`), never shown.
 *
 * @internal
 */
final class Halt extends RuntimeException
{
    public function __construct(public readonly bool $closesModal = false)
    {
        parent::__construct($closesModal ? 'The action was cancelled.' : 'The action was halted.');
    }
}
