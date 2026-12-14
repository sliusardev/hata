<?php

namespace Tests\Fixtures\Resources;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One of several resources at the root over the landings' table, each owning the records of one `kind` (as content's
 * types share `entries`). Not registered by default: the tests register it.
 */
class KindLandingResource extends LandingResource
{
    public function __construct(private readonly string $kind = 'landing') {}

    public function key(): string
    {
        return 'landing-'.$this->kind;
    }

    public function addressScope(Builder $query): void
    {
        $query->where($query->qualifyColumn('kind'), $this->kind);
    }

    public function ownsRecord(Model $record): bool
    {
        return $record->getAttribute('kind') === $this->kind;
    }
}
