<?php

namespace Hata\Actions\Exceptions;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The browser named an action the component does not show in that place (an unknown name, a placement the component
 * has not, a record action on a list without it): a 404, as a missing route.
 */
final class ActionNotFoundException extends NotFoundHttpException
{
    public static function named(string $name, string $placement): self
    {
        return new self("There is no action [{$name}] in the placement [{$placement}].");
    }
}
