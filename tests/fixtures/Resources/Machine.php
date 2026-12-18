<?php

namespace Tests\Fixtures\Resources;

use Hata\Contracts\UsesMedia;
use Hata\Resources\Concerns\Searchable;
use Hata\Resources\Concerns\UsesMediaAsResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * A site's model for the resources' tests: a machine with a field of each plain kind, its maker, its specs and its
 * tags.
 *
 * @property int $id
 * @property string $name
 * @property int|null $maker_id
 * @property string|null $model
 * @property int|null $power
 * @property bool $featured
 * @property int|null $photo_id
 * @property list<int>|null $gallery
 * @property string|null $body
 * @property Carbon|null $released_on
 * @property string|null $search_index
 */
class Machine extends Model implements UsesMedia
{
    use Searchable;
    use UsesMediaAsResource;

    protected $table = 'fixture_machines';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'featured' => 'boolean',
            'gallery' => 'array',
            'released_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Maker, $this>
     */
    public function maker(): BelongsTo
    {
        return $this->belongsTo(Maker::class);
    }

    /**
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'fixture_machine_tag')->withPivot('note');
    }

    /**
     * The tags again, reading a pivot column the table does not have: a test's attach that fails.
     *
     * @return BelongsToMany<Tag, $this>
     */
    public function brokenTags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'fixture_machine_tag')->withPivot('note', 'no_such_column');
    }

    /**
     * @return HasMany<Part, $this>
     */
    public function parts(): HasMany
    {
        return $this->hasMany(Part::class);
    }

    /**
     * @return MorphMany<Document, $this>
     */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /**
     * @return HasMany<MachineSpec, $this>
     */
    public function specs(): HasMany
    {
        return $this->hasMany(MachineSpec::class);
    }
}
