<?php

namespace Tests\Fixtures\Resources;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A part of a fixture machine (`Machine::parts()`, a `hasMany` whose model has a trash).
 *
 * @property int $id
 * @property int|null $machine_id
 * @property string $name
 * @property string|null $sku
 */
class Part extends Model
{
    use SoftDeletes;

    protected $table = 'fixture_parts';

    /**
     * @return BelongsTo<Machine, $this>
     */
    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }
}
