<?php

namespace Tests\Fixtures\Outbox;

use Acme\Reviews\Resources\ReviewResource;

/**
 * The test package's reviews, read only, with "Send again" for who has a permission of their own.
 */
class SealedReviewResource extends ReviewResource
{
    public function key(): string
    {
        return 'reviews';
    }

    public function readOnly(): bool
    {
        return true;
    }

    public function sendAgainPermission(): ?string
    {
        return 'users.delete';
    }
}
