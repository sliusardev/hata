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
