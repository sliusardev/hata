<?php

namespace App\Models;

use Hata\Contracts\HataUser;
use Hata\Models\Concerns\IsHataUser;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * A second host user model on a table of its own (`members`, created by the test that uses it), to prove Hata
 * follows `auth.providers.users.model` rather than a fixed class.
 */
class Member extends Authenticatable implements HataUser
{
    use IsHataUser, Notifiable;

    protected $table = 'members';
}
