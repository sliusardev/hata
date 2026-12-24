<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What the admin keeps of the messages declared in code, and the channels ticked for them.
     */
    public function up(): void
    {
        Schema::create('outgoing_messages', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->boolean('is_active');
            $table->string('layout', 64)->nullable();
            $table->json('texts')->nullable();
            $table->timestamps();
        });

        Schema::create('channel_outgoing_message', function (Blueprint $table) {
            $table->foreignId('outgoing_message_id')->constrained('outgoing_messages')->cascadeOnDelete();
            $table->foreignId('channel_id')->index()->constrained('channel_connections')->cascadeOnDelete();
            $table->primary(['outgoing_message_id', 'channel_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('channel_outgoing_message');
        Schema::dropIfExists('outgoing_messages');
    }
};
