<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crates with a record per language and a trash, whose sizes belong to the group of translations.
     */
    public function up(): void
    {
        Schema::create('fixture_crates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->translatable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('fixture_crate_sizes', function (Blueprint $table) {
            $table->id();
            $table->ulid('crate_group')->index();
            $table->string('label');
            $table->decimal('price', 12, 2);
            $table->string('sku')->nullable()->unique();
            $table->unsignedInteger('position')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixture_crate_sizes');
        Schema::dropIfExists('fixture_crates');
    }
};
