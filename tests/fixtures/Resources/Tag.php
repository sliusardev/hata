<?php

namespace Tests\Fixtures\Resources;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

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

    /**
     * The host's users holding the tag (the workbench's `fixture_tag_user`), for a manager whose related resource is
     * Hata's core `UserResource`.
     *
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'fixture_tag_user', 'tag_id', 'user_id');
    }
}
