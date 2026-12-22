<?php

namespace Hata\Database\Factories;

use Hata\Enums\MessageStatus;
use Hata\Models\InboxForm;
use Hata\Models\InboxMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InboxMessage>
 */
class InboxMessageFactory extends Factory
{
    /**
     * @var class-string<InboxMessage>
     */
    protected $model = InboxMessage::class;

    /**
     * Above what a test's own submissions reach, so the two never meet in one form.
     */
    private static int $number = 1000;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'form_id' => InboxForm::factory(),
            'number' => fn (): int => ++self::$number,
            'data' => ['name' => fake()->name(), 'email' => fake()->safeEmail(), 'message' => fake()->sentence()],
        ];
    }

    public function status(MessageStatus $status): static
    {
        return $this->state(['status' => $status]);
    }
}
