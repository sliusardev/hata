<?php

namespace Hata\Database\Factories;

use Hata\Models\ChannelConnection;
use Hata\Models\InboxForm;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChannelConnection>
 */
class ChannelConnectionFactory extends Factory
{
    /**
     * @var class-string<ChannelConnection>
     */
    protected $model = ChannelConnection::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Office',
            'type' => 'email',
            'settings' => ['recipients' => ['owner@example.com']],
        ];
    }

    /**
     * Picked by the form.
     */
    public function usedBy(InboxForm $form): static
    {
        return $this->hasAttached($form, relationship: 'forms');
    }
}
