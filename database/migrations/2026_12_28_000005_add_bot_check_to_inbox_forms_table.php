<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inbox_forms', function (Blueprint $table) {
            $table->boolean('bot_check')->default(false)->after('rate_limit');
        });
    }

    public function down(): void
    {
        Schema::table('inbox_forms', function (Blueprint $table) {
            $table->dropColumn('bot_check');
        });
    }
};
