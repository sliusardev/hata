<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tables of the fixture resources at the site's root (`Tests\Fixtures\Resources`): landing pages (a tree,
 * translatable, publishable, trashed, with a `kind` that resources sharing the table tell their records apart by) and
 * notices (flat, translatable), a second table at the root.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixture_landings', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('kind')->default('landing');
            $table->foreignId('parent_id')->nullable()->constrained('fixture_landings')->nullOnDelete();
            $table->translatable();
            $table->publishable();
            $table->softDeletes();
            $table->sluggable();
            $table->timestamps();
        });

        Schema::create('fixture_notices', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->translatable();
            $table->sluggable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixture_notices');
        Schema::dropIfExists('fixture_landings');
    }
};
