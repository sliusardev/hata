<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The letters held while the mail is paused. Whom they are for, what about and the letter itself are encrypted.
     */
    public function up(): void
    {
        Schema::create('held_mails', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 191);
            $table->text('recipients');
            $table->text('subject');
            $table->longText('message');
            $table->string('mailer');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('release_at')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('failed_at')->nullable();
            $table->string('error')->nullable();
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->timestamps();
            $table->index(['failed_at', 'claimed_at', 'release_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('held_mails');
    }
};
