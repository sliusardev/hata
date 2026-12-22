<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Redirects written by hand or imported: an old address of the site and the new one. The hashes are SHA-256 of the
 * normalised addresses, because MySQL cannot index 2048 characters.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('url_redirects', function (Blueprint $table) {
            $table->id();
            $table->string('source', 2048);
            $table->char('source_hash', 64)->unique();
            $table->string('target', 2048);
            // The target's path, when it is on this site: finds what points at an address that is redirected later.
            $table->char('target_path_hash', 64)->nullable()->index();
            $table->unsignedSmallInteger('status')->default(301);
            $table->boolean('is_active')->default(true);
            $table->string('note')->nullable();
            $table->text('search_index')->nullable();
            $table->unsignedBigInteger('hits')->default(0);
            $table->timestamp('last_hit_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('url_redirects');
    }
};
