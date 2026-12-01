<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Where a block (a group of records of a block type, all its languages) is drawn: a position of the theme (null:
     * not placed), its order there, and on which pages (`visibility` with its `targets`). `fallback` shows the
     * default language's record where the block has no public record in the visitor's language.
     */
    public function up(): void
    {
        Schema::create('block_placements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entry_group_id')->unique()->constrained('entry_groups')->cascadeOnDelete();
            $table->string('position', 64)->nullable();
            $table->integer('order')->default(0);
            $table->string('visibility', 8)->default('all');
            $table->json('targets')->nullable();
            $table->boolean('fallback')->default(false);
            $table->timestamps();

            // A page reads the blocks of the positions its theme draws, in order.
            $table->index(['position', 'order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('block_placements');
    }
};
