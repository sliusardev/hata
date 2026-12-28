<?php

use App\Models\User;
use Hata\Support\Search\ContainsTerm;

it('puts the rows that contain a text first, its wildcards being text', function () {
    foreach (['Beta plain', 'Alpha 50% ОВЕС', 'Gamma 50 овес'] as $name) {
        User::factory()->create(['name' => $name, 'email' => fake()->unique()->safeEmail()]);
    }

    $names = function (string $text): array {
        $query = User::query();
        ContainsTerm::orderFirst($query, 'users.search_index', $text);

        return $query->orderBy('id')->pluck('name')->all();
    };

    expect($names('50% овес'))->toBe(['Alpha 50% ОВЕС', 'Beta plain', 'Gamma 50 овес'])
        ->and($names('Овес'))->toBe(['Alpha 50% ОВЕС', 'Gamma 50 овес', 'Beta plain']);
});
