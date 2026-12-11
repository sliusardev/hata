<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tables of the fixture resources with public pages (`Tests\Fixtures\Resources`): catalogue sections (a tree,
 * translatable, publishable, trashed), the catalogue's items filed under a section (the same) and dealers (flat, none
 * of the three), with parts and kits filed under a section whose foreign keys cascade and restrict a delete.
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
            $table->text('notes')->nullable();
            $table->decimal('secret_cost', 10, 2)->nullable();
            $table->unsignedBigInteger('photo_id')->nullable();
            $table->unsignedBigInteger('drawing_id')->nullable();
            $table->json('gallery')->nullable();
            $table->translatable();
            $table->publishable();
            $table->softDeletes();
            $table->sluggable();
            $table->timestamps();
        });

        // Filed under a section like the items, but deleted with it (a cascade) or keeping it (a restriction).
        foreach (['fixture_catalog_parts' => 'cascade', 'fixture_catalog_kits' => 'restrict'] as $name => $onDelete) {
            Schema::create($name, function (Blueprint $table) use ($onDelete) {
                $table->id();
                $table->string('name');
                $table->foreignId('section_id')->nullable()->constrained('fixture_catalog_sections')->onDelete($onDelete);
                // a tree of their own below a section, for a resource that is both under() and nestedIn()
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->translatable();
                $table->sluggable();
                $table->timestamps();
            });
        }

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
        Schema::dropIfExists('fixture_catalog_kits');
        Schema::dropIfExists('fixture_catalog_parts');
        Schema::dropIfExists('fixture_catalog_items');
        Schema::dropIfExists('fixture_catalog_sections');
    }
};
