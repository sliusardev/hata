<?php

namespace Hata\Database\Factories;

use Hata\Models\InboxDelivery;
use Hata\Models\InboxMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InboxDelivery>
 */
class InboxDeliveryFactory extends Factory
{
    /**
     * @var class-string<InboxDelivery>
     */
    protected $model = InboxDelivery::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'message_id' => InboxMessage::factory(),
            'type' => 'email',
            'target' => 'owner@example.com',
            'next_attempt_at' => now(),
        ];
    }
}
