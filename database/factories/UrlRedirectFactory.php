<?php

namespace Hata\Database\Factories;

use Hata\Models\UrlRedirect;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UrlRedirect>
 */
class UrlRedirectFactory extends Factory
{
    /**
     * @var class-string<UrlRedirect>
     */
    protected $model = UrlRedirect::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source' => '/old-'.fake()->unique()->numberBetween(1, 1_000_000),
            'target' => '/new',
        ];
    }
}
