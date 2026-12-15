<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The home page is a content type of its own (`HomeType`, release 0.24): the page chosen in Site settings
 * (`home_page`) is gone, and so is its stored row. The page it named stays an ordinary page. `down()` restores
 * nothing: the setting no longer exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->where('key', 'home_page')->delete();
    }

    public function down(): void
    {
        //
    }
};
