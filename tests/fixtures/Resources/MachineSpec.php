<?php

namespace Tests\Fixtures\Resources;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a machine's specifications, kept in the order of `position`.
 *
 * @property int $id
 * @property int $machine_id
 * @property string $name
 * @property string $value
 * @property string|null $unit
 * @property int $position
 */
class MachineSpec extends Model
{
    protected $table = 'fixture_machine_specs';

    public $timestamps = false;

    /**
     * @return BelongsTo<Machine, $this>
     */
    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }
}
