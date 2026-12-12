<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tags of the fixture machines and their pivot table (`Tests\Fixtures\Resources\Tag`, `Machine::tags()`): a
 * `belongsToMany` relation for the `CheckboxList` tests.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixture_tags', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        Schema::create('fixture_machine_tag', function (Blueprint $table) {
            $table->foreignId('machine_id')->constrained('fixture_machines')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('fixture_tags')->cascadeOnDelete();
            $table->primary(['machine_id', 'tag_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixture_machine_tag');
        Schema::dropIfExists('fixture_tags');
    }
};
