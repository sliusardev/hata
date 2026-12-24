<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acme_reviews', function (Blueprint $table) {
            $table->id();
            $table->string('author');
            $table->unsignedTinyInteger('rating');
            $table->boolean('approved')->default(false);
            // Who wrote, for the thanks by email.
            $table->string('email')->nullable();
            $table->string('locale', 12)->nullable();
            $table->timestamps();
        });

        Schema::create('acme_review_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->constrained('acme_reviews')->cascadeOnDelete();
            $table->string('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acme_review_replies');
        Schema::dropIfExists('acme_reviews');
    }
};
