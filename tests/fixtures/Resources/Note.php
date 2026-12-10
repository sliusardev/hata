<?php

namespace Tests\Fixtures\Resources;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A site's model with a trash only: a note.
 *
 * @property int $id
 * @property string $title
 * @property string|null $body
 */
class Note extends Model
{
    use SoftDeletes;

    protected $table = 'fixture_notes';

    protected $guarded = ['id'];
}
