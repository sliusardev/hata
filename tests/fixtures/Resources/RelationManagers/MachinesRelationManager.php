<?php

namespace Tests\Fixtures\Resources\RelationManagers;

use Hata\Resources\RelationManagers\RelationManager;

/**
 * The makers' machines (`Maker::machines()`, a `hasMany`): the whole manager, its table and filters from the machines'
 * resource.
 */
class MachinesRelationManager extends RelationManager
{
    protected static string $relationship = 'machines';
}
