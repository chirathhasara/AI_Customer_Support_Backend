<?php

namespace Database\Factories;

use App\Enums\MessageSenderType;
use App\Models\Company;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TicketMessage>
 */
class TicketMessageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'ticket_id' => Ticket::factory(),
            'sender_id' => User::factory(),
            'sender_type' => MessageSenderType::Customer,
            'body' => fake()->paragraph(),
            'is_internal' => false,
        ];
    }
}
