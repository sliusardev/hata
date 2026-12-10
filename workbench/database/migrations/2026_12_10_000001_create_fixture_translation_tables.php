<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tables of the fixture resources with translations, publishing and a trash (`Tests\Fixtures\Resources`):
 * product categories (translatable), products (translatable, publishable, trashed), their specs, inquiries about a
 * product (none of the three) and notes (trashed only).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixture_product_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('parent_id')->nullable()->constrained('fixture_product_categories')->nullOnDelete();
            $table->integer('position')->default(0);
            $table->translatable();
            $table->timestamps();
        });

        Schema::create('fixture_products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug');
            $table->string('code')->nullable();
            $table->foreignId('category_id')->nullable()->constrained('fixture_product_categories')->nullOnDelete();
            $table->unsignedBigInteger('photo_id')->nullable();
            $table->text('summary')->nullable();
            $table->searchable();
            $table->translatable();
            $table->publishable();
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['locale', 'slug']);
        });

        Schema::create('fixture_product_specs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('fixture_products')->cascadeOnDelete();
            $table->string('name');
            $table->string('value');
            $table->integer('position')->default(0);
        });

        Schema::create('fixture_inquiries', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('product_id')->nullable()->constrained('fixture_products')->nullOnDelete();
            $table->text('message')->nullable();
            $table->timestamps();
        });

        Schema::create('fixture_notes', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('body')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        // A row that refuses its note's delete for good (TrashTest, "in use").
        Schema::create('fixture_note_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('note_id')->constrained('fixture_notes')->restrictOnDelete();
        });

        // Translatable columns made by hand, without the unique index (TrashTest, a taken language on restore).
        Schema::create('fixture_leaflets', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('locale', 12);
            $table->ulid('translation_group');
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixture_leaflets');
        Schema::dropIfExists('fixture_note_links');
        Schema::dropIfExists('fixture_notes');
        Schema::dropIfExists('fixture_inquiries');
        Schema::dropIfExists('fixture_product_specs');
        Schema::dropIfExists('fixture_products');
        Schema::dropIfExists('fixture_product_categories');
    }
};
