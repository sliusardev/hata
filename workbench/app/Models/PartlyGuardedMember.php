<?php

namespace App\Models;

use Hata\Contracts\HataUser;
use Hata\Models\Concerns\IsHataUser;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A host user model that guards only its key (`$guarded = ['id']`, no fillable): Hata's trait must leave every
 * other column fillable.
 *
 * @property string|null $title
 */
class PartlyGuardedMember extends Authenticatable implements HataUser
{
    use IsHataUser;

    protected $table = 'members';

    protected $guarded = ['id'];
}
