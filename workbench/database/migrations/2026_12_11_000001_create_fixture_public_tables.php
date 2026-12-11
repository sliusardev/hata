<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tables of the fixture resources with public pages (`Tests\Fixtures\Resources`): catalogue sections (a tree,
 * translatable, publishable, trashed), the catalogue's items filed under a section (the same) and dealers (flat, none
 * of the three).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixture_catalog_sections', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('parent_id')->nullable()->constrained('fixture_catalog_sections')->nullOnDelete();
            $table->integer('position')->default(0);
            $table->translatable();
            $table->publishable();
            $table->softDeletes();
            $table->sluggable();
            $table->timestamps();
        });

        Schema::create('fixture_catalog_items', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('section_id')->nullable()->constrained('fixture_catalog_sections')->nullOnDelete();
            $table->text('summary')->nullable();
            $table->decimal('secret_cost', 10, 2)->nullable();
            $table->unsignedBigInteger('photo_id')->nullable();
            $table->translatable();
            $table->publishable();
            $table->softDeletes();
            $table->sluggable();
            $table->timestamps();
        });

        Schema::create('fixture_dealers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('city')->nullable();
            $table->sluggable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixture_dealers');
        Schema::dropIfExists('fixture_catalog_items');
        Schema::dropIfExists('fixture_catalog_sections');
    }
};
