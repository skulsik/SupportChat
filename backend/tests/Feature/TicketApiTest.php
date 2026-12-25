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

        $this->assertDatabaseCount('outbox_events', 2);

        $messageEvent = OutboxEvent::query()
            ->where('event_type', 'ticket.message.created')
            ->firstOrFail();

        $ticketEvent = OutboxEvent::query()
            ->where('event_type', 'ticket.created')
            ->firstOrFail();

        $this->assertSame($correlationId, $messageEvent->correlation_id);
        $this->assertSame($correlationId, $ticketEvent->correlation_id);

        $this->assertSame(
            $this->getDatabaseMessageId($customer->id, $uuid),
            $messageEvent->payload['message_id']
        );

        $this->assertSame(
            (int) $ticketEvent->aggregate_id,
            (int) $ticketEvent->payload['ticket_id']
        );

        $this->assertSame(
            (int) $ticketEvent->aggregate_id,
            (int) $response->json('data.id')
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

    public function test_ticket_list_is_paginated_by_twenty(): void
    {
        $support = User::factory()->create([
            'role' => User::ROLE_SUPPORT,
        ]);

        Ticket::factory()->count(25)->create();

        $firstPage = $this->actingAs($support, 'sanctum')
            ->getJson('/api/tickets?page=1')
            ->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.total', 25)
            ->assertJsonPath('meta.last_page', 2);

        $this->assertNotNull($firstPage->json('links.next'));

        $this->getJson('/api/tickets?page=2')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.current_page', 2);
    }

    public function test_ticket_show_returns_latest_twenty_messages_in_order(): void
    {
        $support = User::factory()->create([
            'role' => User::ROLE_SUPPORT,
        ]);

        $ticket = Ticket::factory()->create();

        $messages = TicketMessage::factory()
            ->count(25)
            ->create([
                'ticket_id' => $ticket->id,
                'user_id' => $ticket->user_id,
            ]);

        $response = $this->actingAs($support, 'sanctum')
            ->getJson("/api/tickets/{$ticket->id}")
            ->assertOk()
            ->assertJsonCount(20, 'data.messages');

        $this->assertSame(
            $messages[5]->id,
            $response->json('data.messages.0.id')
        );

        $this->assertSame(
            $messages[24]->id,
            $response->json('data.messages.19.id')
        );
    }

    public function test_message_history_uses_before_id_without_duplicates(): void
    {
        $support = User::factory()->create([
            'role' => User::ROLE_SUPPORT,
        ]);

        $ticket = Ticket::factory()->create();

        $messages = TicketMessage::factory()
            ->count(25)
            ->create([
                'ticket_id' => $ticket->id,
                'user_id' => $ticket->user_id,
            ]);

        $firstPage = $this->actingAs($support, 'sanctum')
            ->getJson("/api/tickets/{$ticket->id}/messages")
            ->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('meta.has_more', true);

        $this->assertSame(
            $messages[5]->id,
            $firstPage->json('meta.next_before_id')
        );

        $firstPageIds = collect($firstPage->json('data'))
            ->pluck('id')
            ->all();

        $secondPage = $this->getJson(
            "/api/tickets/{$ticket->id}/messages?before_id={$messages[5]->id}"
        )
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.has_more', false)
            ->assertJsonPath('meta.next_before_id', null);

        $secondPageIds = collect($secondPage->json('data'))
            ->pluck('id')
            ->all();

        $this->assertSame(
            array_slice($messages->pluck('id')->all(), 0, 5),
            $secondPageIds
        );

        $this->assertSame([], array_values(array_intersect(
            $firstPageIds,
            $secondPageIds
        )));
    }

    public function test_message_history_can_sync_all_new_messages_after_reconnect(): void
    {
        $support = User::factory()->create([
            'role' => User::ROLE_SUPPORT,
        ]);

        $ticket = Ticket::factory()->create();

        $messages = TicketMessage::factory()
            ->count(205)
            ->create([
                'ticket_id' => $ticket->id,
                'user_id' => $ticket->user_id,
            ]);

        $this->actingAs($support, 'sanctum');

        $firstPage = $this->getJson(
            "/api/tickets/{$ticket->id}/messages?after_id=0"
        )
            ->assertOk()
            ->assertJsonCount(100, 'data')
            ->assertJsonPath('meta.per_page', 100)
            ->assertJsonPath('meta.has_more', true);

        $firstIds = collect($firstPage->json('data'))->pluck('id')->all();

        $this->assertSame(
            array_slice($messages->pluck('id')->all(), 0, 100),
            $firstIds
        );

        $secondPage = $this->getJson(
            "/api/tickets/{$ticket->id}/messages?after_id={$firstPage->json('meta.next_after_id')}"
        )
            ->assertOk()
            ->assertJsonCount(100, 'data')
            ->assertJsonPath('meta.has_more', true);

        $secondIds = collect($secondPage->json('data'))->pluck('id')->all();

        $this->assertSame(
            array_slice($messages->pluck('id')->all(), 100, 100),
            $secondIds
        );

        $thirdPage = $this->getJson(
            "/api/tickets/{$ticket->id}/messages?after_id={$secondPage->json('meta.next_after_id')}"
        )
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.has_more', false)
            ->assertJsonPath('meta.next_after_id', null);

        $thirdIds = collect($thirdPage->json('data'))->pluck('id')->all();

        $this->assertSame(
            array_slice($messages->pluck('id')->all(), 200, 5),
            $thirdIds
        );

        $allIds = array_merge($firstIds, $secondIds, $thirdIds);

        $this->assertCount(205, array_unique($allIds));
        $this->assertSame($messages->pluck('id')->all(), $allIds);
    }

    public function test_message_history_rejects_before_and_after_cursors_together(): void
    {
        $support = User::factory()->create([
            'role' => User::ROLE_SUPPORT,
        ]);

        $ticket = Ticket::factory()->create();

        $this->actingAs($support, 'sanctum')
            ->getJson("/api/tickets/{$ticket->id}/messages?before_id=10&after_id=5")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['before_id', 'after_id']);
    }

    public function test_customer_cannot_read_another_customers_message_history(): void
    {
        $customer = User::factory()->create([
            'role' => User::ROLE_CUSTOMER,
        ]);

        $ticket = Ticket::factory()->create();

        $this->actingAs($customer, 'sanctum')
            ->getJson("/api/tickets/{$ticket->id}/messages")
            ->assertNotFound();
    }

    public function test_customer_cannot_read_archived_ticket_message_history(): void
    {
        $customer = User::factory()->create([
            'role' => User::ROLE_CUSTOMER,
        ]);

        $ticket = Ticket::factory()->create([
            'user_id' => $customer->id,
            'archived_at' => now(),
            'archived_by' => User::factory()->create([
                'role' => User::ROLE_SUPPORT,
            ])->id,
        ]);

        $this->actingAs($customer, 'sanctum')
            ->getJson("/api/tickets/{$ticket->id}/messages")
            ->assertNotFound();
    }

}
