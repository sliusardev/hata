<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who signed up themselves: whether they must confirm the email, and the address they came from. Nobody else has a
     * row, so nobody else is ever asked.
     */
    public function up(): void
    {
        // not Hata::userModel(): the installer migrates in the process that has just added Hata's trait to the model
        $model = config('auth.providers.users.model');
        $users = is_string($model) && is_subclass_of($model, Model::class) ? (new $model)->getTable() : 'users';

        Schema::create('sign_ups', function (Blueprint $table) use ($users) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained($users)->cascadeOnDelete();
            $table->string('ip', 45)->nullable()->index();
            $table->boolean('must_confirm');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sign_ups');
    }
};
