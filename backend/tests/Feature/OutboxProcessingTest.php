<?php

namespace Tests\Feature;

use App\Events\MessageCreated;
use App\Events\TicketCreated;
use App\Models\OutboxEvent;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Services\Outbox\OutboxEventRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class OutboxProcessingTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_message_event_is_broadcast_and_marked_as_processed(): void
    {
        Event::fake([MessageCreated::class]);

        $customer = User::factory()->create([
            'role' => User::ROLE_CUSTOMER,
        ]);

        $ticket = Ticket::factory()->create([
            'user_id' => $customer->id,
        ]);

        $message = TicketMessage::factory()->create([
            'ticket_id' => $ticket->id,
            'user_id' => $customer->id,
        ]);

        $event = app(OutboxEventRecorder::class)
            ->recordMessageCreated($message);

        $this->artisan('app:process-outbox-events')
            ->assertSuccessful();

        Event::assertDispatched(MessageCreated::class);

        $event->refresh();

        $this->assertNotNull($event->processed_at);
        $this->assertNull($event->failed_at);
        $this->assertNull($event->lock_token);
        $this->assertSame(1, $event->attempts);
    }

    public function test_pending_ticket_created_event_is_broadcast_and_processed(): void
    {
        Event::fake([TicketCreated::class]);

        $ticket = Ticket::factory()->create();

        $event = OutboxEvent::create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'event_type' => OutboxEventRecorder::EVENT_TICKET_CREATED,
            'aggregate_id' => $ticket->id,
            'payload' => ['ticket_id' => $ticket->id],
            'attempts' => 0,
            'available_at' => now(),
            'created_at' => now(),
        ]);

        $this->artisan('app:process-outbox-events')
            ->assertSuccessful();

        Event::assertDispatched(
            TicketCreated::class,
            fn (TicketCreated $broadcast) => $broadcast->ticketId === $ticket->id
        );

        $event->refresh();

        $this->assertNotNull($event->processed_at);
        $this->assertNull($event->failed_at);
        $this->assertSame(1, $event->attempts);
    }

    public function test_failed_event_is_scheduled_for_retry(): void
    {
        $event = OutboxEvent::create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'event_type' => 'unsupported.event',
            'aggregate_id' => 1,
            'payload' => [],
            'attempts' => 0,
            'available_at' => now(),
            'created_at' => now(),
        ]);

        $this->artisan('app:process-outbox-events')
            ->assertSuccessful();

        $event->refresh();

        $this->assertNull($event->processed_at);
        $this->assertNull($event->failed_at);
        $this->assertNull($event->lock_token);
        $this->assertSame(1, $event->attempts);
        $this->assertSame('UnexpectedValueException', $event->last_error);
        $this->assertTrue($event->available_at->isFuture());
    }

    public function test_event_is_marked_as_failed_after_maximum_attempts(): void
    {
        $event = OutboxEvent::create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'event_type' => 'unsupported.event',
            'aggregate_id' => 1,
            'payload' => [],
            'attempts' => 7,
            'available_at' => now(),
            'created_at' => now(),
        ]);

        $this->artisan('app:process-outbox-events')
            ->assertSuccessful();

        $event->refresh();

        $this->assertNull($event->processed_at);
        $this->assertNotNull($event->failed_at);
        $this->assertNull($event->lock_token);
        $this->assertSame(8, $event->attempts);
        $this->assertSame('UnexpectedValueException', $event->last_error);
    }

    public function test_already_processed_event_is_not_broadcast_again(): void
    {
        Event::fake([MessageCreated::class]);

        $event = OutboxEvent::create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'event_type' => 'unsupported.event',
            'aggregate_id' => 1,
            'payload' => [],
            'attempts' => 1,
            'available_at' => now(),
            'processed_at' => now(),
            'created_at' => now(),
        ]);

        $this->artisan('app:process-outbox-events')
            ->assertSuccessful();

        Event::assertNotDispatched(MessageCreated::class);

        $event->refresh();

        $this->assertSame(1, $event->attempts);
        $this->assertNotNull($event->processed_at);
    }
}
