<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The relation manager fixtures: a machine's parts (`Machine::parts()`, a `hasMany` with a trash), its documents
 * (`Machine::documents()`, a `morphMany`) and a note on the machine's tags (`Machine::tags()`, the pivot's field).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixture_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('machine_id')->nullable()->constrained('fixture_machines');
            $table->string('name');
            $table->string('sku')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('fixture_documents', function (Blueprint $table) {
            $table->id();
            $table->morphs('documentable');
            $table->string('title');
        });

        Schema::table('fixture_machine_tag', function (Blueprint $table) {
            $table->string('note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('fixture_machine_tag', function (Blueprint $table) {
            $table->dropColumn('note');
        });
        Schema::dropIfExists('fixture_documents');
        Schema::dropIfExists('fixture_parts');
    }
};
