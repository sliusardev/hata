<?php

namespace Tests\Fixtures\Resources;

use Hata\Models\Entry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The users as authors of entries, for the relation managers whose related resource is a content type or a group.
 *
 * @property int $id
 * @property string $name
 */
class Author extends Model
{
    protected $table = 'users';

    /**
     * @return HasMany<Entry, $this>
     */
    public function pages(): HasMany
    {
        return $this->hasMany(Entry::class, 'author_id');
    }

    /**
     * @return HasMany<Entry, $this>
     */
    public function promos(): HasMany
    {
        return $this->hasMany(Entry::class, 'author_id');
    }
}
