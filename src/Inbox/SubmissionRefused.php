<?php

namespace Hata\Inbox;

use RuntimeException;

/**
 * A submission a form does not take: the HTTP status, and the code a script gets as `error`.
 */
final class SubmissionRefused extends RuntimeException
{
    public function __construct(public readonly int $status, public readonly string $error)
    {
        parent::__construct("The submission is refused: {$error}.");
    }
}
