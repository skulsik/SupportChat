<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\QueryException;
use Tests\TestCase;

class TicketModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_ticket_belongs_to_customer_and_has_messages(): void
    {
        $customer = User::factory()->create([
            'role' => User::ROLE_CUSTOMER,
        ]);

        $support = User::factory()->create([
            'role' => User::ROLE_SUPPORT,
        ]);

        $ticket = Ticket::factory()->create([
            'user_id' => $customer->id,
        ]);

        $message = TicketMessage::factory()->create([
            'ticket_id' => $ticket->id,
            'user_id' => $support->id,
        ]);

        $this->assertTrue($ticket->user->is($customer));
        $this->assertTrue($ticket->messages->contains($message));
        $this->assertTrue($message->ticket->is($ticket));
        $this->assertTrue($message->user->is($support));
    }

    public function test_archiving_ticket_preserves_ticket_and_messages(): void
    {
        $customer = User::factory()->create([
            'role' => User::ROLE_CUSTOMER,
        ]);

        $support = User::factory()->create([
            'role' => User::ROLE_SUPPORT,
        ]);

        $ticket = Ticket::factory()->create([
            'user_id' => $customer->id,
        ]);

        $message = TicketMessage::factory()->create([
            'ticket_id' => $ticket->id,
            'user_id' => $customer->id,
        ]);

        $ticket->update([
            'archived_at' => now(),
            'archived_by' => $support->id,
        ]);

        $ticket->refresh();

        $this->assertTrue($ticket->isArchived());
        $this->assertTrue($ticket->archivedBy->is($support));

        $this->assertDatabaseHas('tickets', [
            'id' => $ticket->id,
            'archived_by' => $support->id,
        ]);

        $this->assertDatabaseHas('ticket_messages', [
            'id' => $message->id,
            'ticket_id' => $ticket->id,
        ]);
    }

    public function test_ticket_cannot_be_physically_deleted_while_messages_exist(): void
    {
        $customer = User::factory()->create([
            'role' => User::ROLE_CUSTOMER,
        ]);

        $ticket = Ticket::factory()->create([
            'user_id' => $customer->id,
        ]);

        TicketMessage::factory()->create([
            'ticket_id' => $ticket->id,
            'user_id' => $customer->id,
        ]);

        try {
            $ticket->delete();
            $this->fail('Ticket with messages must not be physically deleted.');
        } catch (QueryException) {
            $this->assertDatabaseHas('tickets', [
                'id' => $ticket->id,
            ]);
        }
    }

    public function test_ticket_status_helpers_return_correct_values(): void
    {
        $openTicket = Ticket::factory()->create();

        $closedTicket = Ticket::factory()->closed()->create();

        $this->assertTrue($openTicket->isOpen());
        $this->assertFalse($openTicket->isClosed());

        $this->assertTrue($closedTicket->isClosed());
        $this->assertFalse($closedTicket->isOpen());
    }
}
