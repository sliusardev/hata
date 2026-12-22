<?php

namespace Hata\Database\Factories;

use Hata\Models\InboxForm;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InboxForm>
 */
class InboxFormFactory extends Factory
{
    /**
     * @var class-string<InboxForm>
     */
    protected $model = InboxForm::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            // a test's request names no page
            'own_site_only' => false,
        ];
    }
}
