<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_close_own_ticket(): void
    {
        $customer = User::factory()->create([
            'role' => User::ROLE_CUSTOMER,
        ]);

        $ticket = Ticket::factory()->create([
            'user_id' => $customer->id,
        ]);

        $this->actingAs($customer, 'sanctum')
            ->patchJson("/api/tickets/{$ticket->id}/close")
            ->assertOk()
            ->assertJsonPath('data.status', Ticket::STATUS_CLOSED);

        $this->assertDatabaseHas('tickets', [
            'id' => $ticket->id,
            'status' => Ticket::STATUS_CLOSED,
        ]);

        $this->assertNotNull($ticket->fresh()->closed_at);
    }

    public function test_customer_cannot_close_another_customers_ticket(): void
    {
        $customer = User::factory()->create([
            'role' => User::ROLE_CUSTOMER,
        ]);

        $ticket = Ticket::factory()->create();

        $this->actingAs($customer, 'sanctum')
            ->patchJson("/api/tickets/{$ticket->id}/close")
            ->assertNotFound();
    }

    public function test_support_can_close_any_ticket(): void
    {
        $support = User::factory()->create([
            'role' => User::ROLE_SUPPORT,
        ]);

        $ticket = Ticket::factory()->create();

        $this->actingAs($support, 'sanctum')
            ->patchJson("/api/tickets/{$ticket->id}/close")
            ->assertOk()
            ->assertJsonPath('data.status', Ticket::STATUS_CLOSED);
    }

    public function test_customer_can_reopen_own_closed_ticket(): void
    {
        $customer = User::factory()->create([
            'role' => User::ROLE_CUSTOMER,
        ]);

        $ticket = Ticket::factory()->closed()->create([
            'user_id' => $customer->id,
        ]);

        $this->actingAs($customer, 'sanctum')
            ->patchJson("/api/tickets/{$ticket->id}/reopen")
            ->assertOk()
            ->assertJsonPath('data.status', Ticket::STATUS_OPEN);

        $this->assertDatabaseHas('tickets', [
            'id' => $ticket->id,
            'status' => Ticket::STATUS_OPEN,
            'closed_at' => null,
        ]);
    }

    public function test_support_can_reopen_any_closed_ticket(): void
    {
        $support = User::factory()->create([
            'role' => User::ROLE_SUPPORT,
        ]);

        $ticket = Ticket::factory()->closed()->create();

        $this->actingAs($support, 'sanctum')
            ->patchJson("/api/tickets/{$ticket->id}/reopen")
            ->assertOk()
            ->assertJsonPath('data.status', Ticket::STATUS_OPEN);
    }

    public function test_customer_cannot_archive_ticket(): void
    {
        $customer = User::factory()->create([
            'role' => User::ROLE_CUSTOMER,
        ]);

        $ticket = Ticket::factory()->create([
            'user_id' => $customer->id,
        ]);

        $this->actingAs($customer, 'sanctum')
            ->patchJson("/api/tickets/{$ticket->id}/archive")
            ->assertForbidden();
    }

    public function test_support_can_archive_ticket_without_deleting_messages(): void
    {
        $support = User::factory()->create([
            'role' => User::ROLE_SUPPORT,
        ]);

        $ticket = Ticket::factory()->create();

        $message = TicketMessage::factory()->create([
            'ticket_id' => $ticket->id,
            'user_id' => $ticket->user_id,
        ]);

        $this->actingAs($support, 'sanctum')
            ->patchJson("/api/tickets/{$ticket->id}/archive")
            ->assertOk();

        $this->assertDatabaseHas('tickets', [
            'id' => $ticket->id,
            'archived_by' => $support->id,
        ]);

        $this->assertNotNull($ticket->fresh()->archived_at);

        $this->assertDatabaseHas('ticket_messages', [
            'id' => $message->id,
            'ticket_id' => $ticket->id,
        ]);
    }

    public function test_customer_cannot_restore_archived_ticket(): void
    {
        $customer = User::factory()->create([
            'role' => User::ROLE_CUSTOMER,
        ]);

        $ticket = Ticket::factory()->archived()->create([
            'user_id' => $customer->id,
        ]);

        $this->actingAs($customer, 'sanctum')
            ->patchJson("/api/tickets/{$ticket->id}/restore")
            ->assertForbidden();
    }

    public function test_support_can_restore_archived_ticket_and_preserve_status(): void
    {
        $support = User::factory()->create([
            'role' => User::ROLE_SUPPORT,
        ]);

        $ticket = Ticket::factory()->closed()->archived()->create();

        $this->actingAs($support, 'sanctum')
            ->patchJson("/api/tickets/{$ticket->id}/restore")
            ->assertOk()
            ->assertJsonPath('data.status', Ticket::STATUS_CLOSED);

        $this->assertDatabaseHas('tickets', [
            'id' => $ticket->id,
            'status' => Ticket::STATUS_CLOSED,
            'archived_at' => null,
            'archived_by' => null,
        ]);
    }

    public function test_cannot_close_already_closed_ticket(): void
    {
        $support = User::factory()->create([
            'role' => User::ROLE_SUPPORT,
        ]);

        $ticket = Ticket::factory()->closed()->create();

        $this->actingAs($support, 'sanctum')
            ->patchJson("/api/tickets/{$ticket->id}/close")
            ->assertStatus(409);
    }

    public function test_cannot_reopen_already_open_ticket(): void
    {
        $support = User::factory()->create([
            'role' => User::ROLE_SUPPORT,
        ]);

        $ticket = Ticket::factory()->create();

        $this->actingAs($support, 'sanctum')
            ->patchJson("/api/tickets/{$ticket->id}/reopen")
            ->assertStatus(409);
    }

    public function test_archived_ticket_cannot_be_closed_or_reopened(): void
    {
        $support = User::factory()->create([
            'role' => User::ROLE_SUPPORT,
        ]);

        $ticket = Ticket::factory()->archived()->create();

        $this->actingAs($support, 'sanctum')
            ->patchJson("/api/tickets/{$ticket->id}/close")
            ->assertStatus(409);

        $this->patchJson("/api/tickets/{$ticket->id}/reopen")
            ->assertStatus(409);
    }
}
