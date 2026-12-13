<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The workbench host's order: the resource of its partner panel only.
 *
 * @property int $id
 * @property string $title
 */
class Order extends Model
{
    protected $guarded = ['id'];
}
