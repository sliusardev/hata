<?php

namespace App\Models;

use Hata\Contracts\HataUser;
use Hata\Models\Concerns\IsHataUser;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A host user model that is unguarded (`$guarded = []`): Hata's trait must leave every column fillable.
 *
 * @property string|null $title
 */
class UnguardedMember extends Authenticatable implements HataUser
{
    use IsHataUser;

    protected $table = 'members';

    protected $guarded = [];
}
