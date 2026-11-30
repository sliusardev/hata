<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The template of the theme an editor chose for one record: a key of a theme's `templates`, or null for the
     * type's own chain. It belongs to no particular theme: a key the theme in use lacks is kept and skipped.
     */
    public function up(): void
    {
        Schema::table('entries', function (Blueprint $table) {
            $table->string('template', 64)->nullable()->after('fields');
        });
    }

    public function down(): void
    {
        Schema::table('entries', function (Blueprint $table) {
            $table->dropColumn('template');
        });
    }
};
