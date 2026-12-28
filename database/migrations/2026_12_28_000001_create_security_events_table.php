<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What the site's security did, kept for a month. The unique index keeps what repeats in one row an hour; rows
     * without an `hour` never meet in it. `user_id` has no foreign key: the table of the users is the site's choice, and the row
     * outlives the user.
     */
    public function up(): void
    {
        Schema::create('security_events', function (Blueprint $table) {
            $table->id();
            $table->string('type', 32);
            $table->string('ip', 45)->default('');
            $table->timestamp('hour')->nullable();
            $table->unsignedInteger('count')->default(1);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->json('data')->nullable();
            $table->timestamp('last_at')->nullable()->index();
            $table->unique(['type', 'ip', 'hour']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_events');
    }
};
