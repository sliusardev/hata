<?php

namespace Tests\Fixtures\Resources;

use Illuminate\Database\Eloquent\Model;

/**
 * A tag of the fixture machines (`Machine::tags()`, a `belongsToMany` relation).
 *
 * @property int $id
 * @property string $name
 */
class Tag extends Model
{
    public $timestamps = false;

    protected $table = 'fixture_tags';
}
