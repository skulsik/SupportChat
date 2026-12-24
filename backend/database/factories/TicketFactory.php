<?php

namespace Database\Factories;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ticket>
 */
class TicketFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'subject' => fake()->sentence(4),
            'status' => Ticket::STATUS_OPEN,
            'closed_at' => null,
            'archived_at' => null,
            'archived_by' => null,
        ];
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Ticket::STATUS_CLOSED,
            'closed_at' => now(),
        ]);
    }

    public function archived(?User $archivedBy = null): static
    {
        return $this->state(fn (array $attributes) => [
            'archived_at' => now(),
            'archived_by' => $archivedBy?->id,
        ]);
    }
}
