<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The public forms (an address that takes what any HTML form sends), the messages received, the channels (each set up
     * once, picked by any number of forms) and one row per message and channel: the truth about its delivery.
     */
    public function up(): void
    {
        Schema::create('inbox_forms', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 8)->unique();
            $table->string('key', 64)->nullable()->unique();
            $table->boolean('is_active')->default(true);
            $table->string('redirect_url', 2048)->nullable();
            $table->boolean('own_site_only')->default(true);
            $table->json('allowed_domains')->nullable();
            $table->unsignedSmallInteger('rate_limit')->default(5);
            $table->boolean('notifies')->default(true);
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
        });

        Schema::create('inbox_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_id')->constrained('inbox_forms')->cascadeOnDelete();
            $table->unsignedInteger('number');
            // JSON in a text column: MySQL's JSON type would put the fields in an order of its own.
            $table->mediumText('data');
            $table->string('status', 16)->default('new');
            $table->text('note')->nullable();
            $table->mediumText('search_text')->nullable();
            $table->string('page_url', 2048)->nullable();
            $table->string('locale', 12)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('read_at')->nullable();

            $table->unique(['form_id', 'number']);
            $table->index(['form_id', 'status', 'created_at']);
            // The lists of every form's messages by status, and the count of new ones.
            $table->index(['status', 'created_at']);
        });

        Schema::create('inbox_channels', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type', 64);
            $table->boolean('is_active')->default(true);
            // Encrypted JSON: a webhook's tokens are in it.
            $table->text('settings')->nullable();
            $table->timestamps();
        });

        Schema::create('inbox_channel_form', function (Blueprint $table) {
            $table->foreignId('form_id')->constrained('inbox_forms')->cascadeOnDelete();
            $table->foreignId('channel_id')->index()->constrained('inbox_channels')->cascadeOnDelete();

            $table->primary(['form_id', 'channel_id']);
        });

        Schema::create('inbox_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->index()->constrained('inbox_messages')->cascadeOnDelete();
            $table->foreignId('channel_id')->nullable()->index()->constrained('inbox_channels')->nullOnDelete();
            // What the channel was, for when it is deleted.
            $table->string('channel_name')->nullable();
            $table->string('type', 64);
            // Whom it is for, in a channel that sends to people one by one.
            $table->string('person', 64)->nullable();
            $table->string('target', 500)->nullable();
            $table->string('status', 16)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            // What is due now.
            $table->index(['status', 'next_attempt_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbox_deliveries');
        Schema::dropIfExists('inbox_channel_form');
        Schema::dropIfExists('inbox_channels');
        Schema::dropIfExists('inbox_messages');
        Schema::dropIfExists('inbox_forms');
    }
};
