<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Online payments, written by `Cashier` alone. The sums are signed: their differences are counted in SQL. `user_id`
     * has no foreign key, and `subject` none: the history of the money outlives both.
     */
    public function up(): void
    {
        Schema::create('payment_gateways', function (Blueprint $table) {
            $table->id();
            // In the address of its notices.
            $table->ulid('key')->unique();
            $table->string('name');
            $table->string('type', 64);
            $table->boolean('is_active')->default(true);
            $table->boolean('test_mode')->default(false);
            $table->text('settings')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            // In the address of its page.
            $table->string('token', 26)->unique();
            // What it is for; none for a payment made by hand.
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('locale', 16);
            $table->foreignId('gateway_id')->index()->constrained('payment_gateways')->restrictOnDelete();
            $table->string('mode', 10);
            $table->string('state', 10)->default('pending');
            $table->bigInteger('amount');
            $table->string('currency', 3);
            // The sums of its attempts.
            $table->bigInteger('captured_amount')->default(0);
            $table->bigInteger('refunded_amount')->default(0);
            $table->string('description');
            $table->boolean('test')->default(false);
            $table->string('flag', 10)->nullable();
            // What the provider was asked to do and has not confirmed yet.
            $table->string('operation', 10)->nullable();
            $table->bigInteger('operation_amount')->nullable();
            $table->unsignedBigInteger('operation_attempt_id')->nullable();
            $table->timestamp('operation_at')->nullable();
            $table->timestamp('held_until')->nullable();
            $table->timestamp('warned_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            // When its provider was last asked about it.
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id']);
            $table->index(['state', 'held_until']);
            $table->index(['operation', 'operation_at']);
        });

        Schema::create('payment_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->index()->constrained('payments')->cascadeOnDelete();
            // Ours, and the provider's.
            $table->string('reference', 40)->unique();
            $table->string('external_id', 100)->nullable()->index();
            $table->string('state', 10)->default('pending');
            $table->bigInteger('amount');
            $table->bigInteger('captured_amount')->default(0);
            $table->bigInteger('refunded_amount')->default(0);
            // What the buyer paid, where the provider adds a tax on top.
            $table->bigInteger('charged_amount')->nullable();
            $table->boolean('test')->default(false);
            // Encrypted: the provider's references, and where the buyer goes.
            $table->text('data')->nullable();
            $table->text('next_step')->nullable();
            $table->timestamp('expires_at')->nullable();
            // When the buyer's return was given to the provider to complete.
            $table->timestamp('returned_at')->nullable();
            $table->timestamp('provider_updated_at')->nullable();
            $table->timestamps();

            $table->index(['state', 'created_at']);
        });

        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->index()->constrained('payments')->cascadeOnDelete();
            $table->string('type', 20);
            $table->bigInteger('amount')->nullable();
            $table->string('code', 100)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_events');
        Schema::dropIfExists('payment_attempts');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('payment_gateways');
    }
};
