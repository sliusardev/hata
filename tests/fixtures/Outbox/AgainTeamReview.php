<?php

namespace Tests\Fixtures\Outbox;

use Acme\Reviews\Outgoing\NewTeamReview;
use Illuminate\Database\Eloquent\Model;

/**
 * The team's message about a review that is told of once more.
 */
class AgainTeamReview extends NewTeamReview
{
    public function notice(Model $record): ?string
    {
        return 'Again:';
    }
}
