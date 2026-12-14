<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A record's image is the resource form's `image_id` field (release 6a): its media usages are named by the field, as
 * every other resource's are.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('media_usages')->where('usable_type', 'entry')->where('field', 'image')->update(['field' => 'image_id']);
    }

    public function down(): void
    {
        DB::table('media_usages')->where('usable_type', 'entry')->where('field', 'image_id')->update(['field' => 'image']);
    }
};
