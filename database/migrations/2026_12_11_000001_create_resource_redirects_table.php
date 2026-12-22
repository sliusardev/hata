<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The old paths of records with public pages that now live at another one, content's among them: `resource` is the
 * resource's or the content type's key, `locale` null for a resource without translations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resource_redirects', function (Blueprint $table) {
            $table->id();
            $table->string('resource', 64);
            $table->string('locale', 12)->nullable();
            $table->string('path');
            $table->unsignedBigInteger('record_key');
            $table->timestamps();

            $table->unique(['resource', 'locale', 'path']);
            $table->index('record_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resource_redirects');
    }
};
