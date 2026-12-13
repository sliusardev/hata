<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The workbench host's users' fixture tags (`User::fixtureTags()`, a `belongsToMany` relation), for a relationship
 * field on a site's Profile page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixture_tag_user', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('fixture_tags')->cascadeOnDelete();
            $table->primary(['user_id', 'tag_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixture_tag_user');
    }
};
