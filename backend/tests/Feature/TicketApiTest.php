<?php

namespace Tests\Feature;

use App\Models\OutboxEvent;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TicketApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_sees_only_own_tickets(): void
    {
        $customer = User::factory()->create([
            'role' => User::ROLE_CUSTOMER,
        ]);

        $anotherCustomer = User::factory()->create([
            'role' => User::ROLE_CUSTOMER,
        ]);

        $ownTicket = Ticket::factory()->create([
            'user_id' => $customer->id,
        ]);

        Ticket::factory()->create([
            'user_id' => $anotherCustomer->id,
        ]);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/tickets')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ownTicket->id);
    }

    public function test_support_sees_tickets_of_all_customers(): void
    {
        $support = User::factory()->create([
            'role' => User::ROLE_SUPPORT,
        ]);

        Ticket::factory()->count(3)->create();

        $this->actingAs($support, 'sanctum')
            ->getJson('/api/tickets')
            ->assertOk()
            ->assertJsonCount(3, 'data');
    }

    public function test_customer_can_create_ticket_with_first_message(): void
    {
        $customer = User::factory()->create([
            'role' => User::ROLE_CUSTOMER,
        ]);

        $uuid = (string) Str::uuid();
        $correlationId = (string) Str::uuid();

        $response = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/tickets', [
                'subject' => 'Проблема с авторизацией',
                'message' => 'Не получается войти в личный кабинет.',
                'client_message_id' => $uuid,
            ], ['X-Correlation-ID' => $correlationId]);

        $response->assertCreated()
            ->assertHeader('X-Correlation-ID', $correlationId)
            ->assertJsonPath('data.subject', 'Проблема с авторизацией')
            ->assertJsonPath('data.status', Ticket::STATUS_OPEN);

        $this->assertDatabaseHas('tickets', [
            'user_id' => $customer->id,
            'subject' => 'Проблема с авторизацией',
        ]);

        $this->assertDatabaseHas('ticket_messages', [
            'user_id' => $customer->id,
            'body' => 'Не получается войти в личный кабинет.',
            'client_message_id' => $uuid,
        ]);

        $this->assertDatabaseCount('outbox_events', 1);

        $event = OutboxEvent::query()->first();

        $this->assertSame('ticket.message.created', $event->event_type);
        $this->assertSame($correlationId, $event->correlation_id);
        $this->assertSame(
            $this->getDatabaseMessageId($customer->id, $uuid),
            $event->payload['message_id']
        );
    }

    public function test_server_generates_correlation_id_when_header_is_missing(): void
    {
        $customer = User::factory()->create([
            'role' => User::ROLE_CUSTOMER,
        ]);

        $response = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/tickets', [
                'subject' => 'Тестовое обращение',
                'message' => 'Тестовое сообщение',
                'client_message_id' => (string) Str::uuid(),
            ]);

        $response->assertCreated();

        $correlationId = $response->headers->get('X-Correlation-ID');

        $this->assertNotNull($correlationId);
        $this->assertTrue(Str::isUuid($correlationId));

        $this->assertDatabaseHas('outbox_events', [
            'correlation_id' => $correlationId,
        ]);
    }

    public function test_support_cannot_create_ticket(): void
    {
        $support = User::factory()->create([
            'role' => User::ROLE_SUPPORT,
        ]);

        $this->actingAs($support, 'sanctum')
            ->postJson('/api/tickets', [
                'subject' => 'Тестовое обращение',
                'message' => 'Тестовое сообщение',
                'client_message_id' => (string) Str::uuid(),
            ])
            ->assertForbidden();
    }

    public function test_customer_cannot_view_another_customers_ticket(): void
    {
        $customer = User::factory()->create([
            'role' => User::ROLE_CUSTOMER,
        ]);

        $anotherCustomer = User::factory()->create([
            'role' => User::ROLE_CUSTOMER,
        ]);

        $ticket = Ticket::factory()->create([
            'user_id' => $anotherCustomer->id,
        ]);

        $this->actingAs($customer, 'sanctum')
            ->getJson("/api/tickets/{$ticket->id}")
            ->assertNotFound();
    }

    public function test_support_can_view_any_customers_ticket(): void
    {
        $support = User::factory()->create([
            'role' => User::ROLE_SUPPORT,
        ]);

        $ticket = Ticket::factory()->create();

        TicketMessage::factory()->create([
            'ticket_id' => $ticket->id,
            'user_id' => $ticket->user_id,
        ]);

        $this->actingAs($support, 'sanctum')
            ->getJson("/api/tickets/{$ticket->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $ticket->id)
            ->assertJsonCount(1, 'data.messages');
    }

    public function test_customer_can_send_message_to_own_open_ticket(): void
    {
        $customer = User::factory()->create([
            'role' => User::ROLE_CUSTOMER,
        ]);

        $ticket = Ticket::factory()->create([
            'user_id' => $customer->id,
        ]);

        $uuid = (string) Str::uuid();
        $correlationId = (string) Str::uuid();

        $this->actingAs($customer, 'sanctum')
            ->postJson("/api/tickets/{$ticket->id}/messages", [
                'message' => 'Дополнительная информация.',
                'client_message_id' => $uuid,
            ], ['X-Correlation-ID' => $correlationId])
            ->assertCreated()
            ->assertHeader('X-Correlation-ID', $correlationId)
            ->assertJsonPath('data.body', 'Дополнительная информация.');

        $this->assertDatabaseHas('outbox_events', [
            'aggregate_id' => $ticket->id,
            'correlation_id' => $correlationId,
        ]);

        $this->assertDatabaseHas('ticket_messages', [
            'ticket_id' => $ticket->id,
            'user_id' => $customer->id,
            'client_message_id' => $uuid,
        ]);
    }

    public function test_duplicate_client_message_id_does_not_create_duplicate(): void
    {
        $customer = User::factory()->create([
            'role' => User::ROLE_CUSTOMER,
        ]);

        $ticket = Ticket::factory()->create([
            'user_id' => $customer->id,
        ]);

        $uuid = (string) Str::uuid();

        $payload = [
            'message' => 'Повторно отправленное сообщение.',
            'client_message_id' => $uuid,
        ];

        $this->actingAs($customer, 'sanctum')
            ->postJson("/api/tickets/{$ticket->id}/messages", $payload)
            ->assertCreated();

        $this->postJson("/api/tickets/{$ticket->id}/messages", $payload)
            ->assertOk();

        $this->assertSame(
            1,
            TicketMessage::where('ticket_id', $ticket->id)
                ->where('client_message_id', $uuid)
                ->count()
        );

        $this->assertDatabaseCount('outbox_events', 1);
    }

    public function test_messages_cannot_be_sent_to_closed_ticket(): void
    {
        $customer = User::factory()->create([
            'role' => User::ROLE_CUSTOMER,
        ]);

        $ticket = Ticket::factory()->closed()->create([
            'user_id' => $customer->id,
        ]);

        $this->actingAs($customer, 'sanctum')
            ->postJson("/api/tickets/{$ticket->id}/messages", [
                'message' => 'Сообщение в закрытое обращение.',
                'client_message_id' => (string) Str::uuid(),
            ])
            ->assertStatus(409);
    }

    public function test_messages_cannot_be_sent_to_archived_ticket(): void
    {
        $customer = User::factory()->create([
            'role' => User::ROLE_CUSTOMER,
        ]);

        $ticket = Ticket::factory()->archived()->create([
            'user_id' => $customer->id,
        ]);

        $this->actingAs($customer, 'sanctum')
            ->postJson("/api/tickets/{$ticket->id}/messages", [
                'message' => 'Сообщение в архивное обращение.',
                'client_message_id' => (string) Str::uuid(),
            ])
            ->assertStatus(409);
    }

    private function getDatabaseMessageId(int $userId, string $uuid): int
    {
        return (int) TicketMessage::query()
            ->where('user_id', $userId)
            ->where('client_message_id', $uuid)
            ->value('id');
    }
}
