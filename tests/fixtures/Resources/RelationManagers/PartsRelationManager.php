<?php

namespace Tests\Fixtures\Resources\RelationManagers;

use Hata\Resources\RelationManagers\RelationManager;

/**
 * A machine's parts (`Machine::parts()`, a `hasMany` whose model has a trash) over `PartResource`, a plain resource:
 * its records are created and edited in the manager's dialog.
 */
class PartsRelationManager extends RelationManager
{
    protected static string $relationship = 'parts';
}
