<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tables of the fixture resources (`Tests\Fixtures\Resources`): makers, their machines, the machines' specs and notes on the specs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixture_makers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('country')->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('fixture_makers');
            $table->searchable();
            $table->timestamps();
        });

        Schema::create('fixture_machines', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('maker_id')->nullable()->constrained('fixture_makers');
            $table->string('model')->nullable();
            $table->integer('power')->nullable();
            $table->boolean('featured')->default(false);
            $table->unsignedBigInteger('photo_id')->nullable();
            $table->json('gallery')->nullable();
            $table->text('body')->nullable();
            $table->date('released_on')->nullable();
            $table->searchable();
            $table->timestamps();
        });

        Schema::create('fixture_machine_specs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('machine_id')->constrained('fixture_machines')->cascadeOnDelete();
            $table->string('name');
            $table->string('value');
            $table->string('unit')->nullable();
            $table->integer('position')->default(0);
        });

        // A row that points at a spec without cascading, so a spec in use cannot be deleted.
        Schema::create('fixture_machine_spec_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('machine_spec_id')->constrained('fixture_machine_specs');
            $table->string('note');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixture_machine_spec_notes');
        Schema::dropIfExists('fixture_machine_specs');
        Schema::dropIfExists('fixture_machines');
        Schema::dropIfExists('fixture_makers');
    }
};
