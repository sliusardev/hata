<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The addresses and networks the site refuses. `user_id` has no foreign key, as in `security_events`.
     */
    public function up(): void
    {
        Schema::create('blocked_addresses', function (Blueprint $table) {
            $table->id();
            $table->string('network', 49)->unique();
            $table->string('reason')->nullable();
            $table->timestamp('until')->nullable()->index();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_addresses');
    }
};
