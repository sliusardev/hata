<?php

namespace Hata\Database\Factories;

use Hata\Models\InboxChannel;
use Hata\Models\InboxForm;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InboxChannel>
 */
class InboxChannelFactory extends Factory
{
    /**
     * @var class-string<InboxChannel>
     */
    protected $model = InboxChannel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'form_id' => InboxForm::factory(),
            'type' => 'email',
            'settings' => ['recipients' => ['owner@example.com']],
        ];
    }
}
