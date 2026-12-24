<?php

namespace Hata\Database\Factories;

use Hata\Models\ChannelDelivery;
use Hata\Models\InboxMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChannelDelivery>
 */
class ChannelDeliveryFactory extends Factory
{
    /**
     * @var class-string<ChannelDelivery>
     */
    protected $model = ChannelDelivery::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subject_type' => 'inbox_message',
            'subject_id' => InboxMessage::factory(),
            'type' => 'email',
            'target' => 'owner@example.com',
            'next_attempt_at' => now(),
        ];
    }
}
