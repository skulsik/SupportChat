<?php

namespace App\Services\Outbox;

use App\Models\OutboxEvent;
use App\Models\TicketMessage;
use Illuminate\Support\Str;

class OutboxEventRecorder
{
    public const EVENT_TICKET_MESSAGE_CREATED = 'ticket.message.created';

    public const EVENT_TICKET_CREATED = 'ticket.created';

    public function recordTicketCreated(
        int $ticketId,
        ?string $correlationId = null
    ): OutboxEvent {
        return OutboxEvent::create([
            'id' => (string) Str::uuid(),
            'event_type' => self::EVENT_TICKET_CREATED,
            'aggregate_id' => $ticketId,
            'correlation_id' => $correlationId ?? (string) Str::uuid(),
            'payload' => [
                'ticket_id' => $ticketId,
            ],
            'available_at' => now(),
        ]);
    }

    public function recordMessageCreated(
        TicketMessage $message,
        ?string $correlationId = null
    ): OutboxEvent
    {
        return OutboxEvent::create([
            'id' => (string) Str::uuid(),
            'event_type' => self::EVENT_TICKET_MESSAGE_CREATED,
            'aggregate_id' => $message->ticket_id,
            'correlation_id' => $correlationId ?? (string) Str::uuid(),
            'payload' => [
                'message_id' => $message->id,
                'ticket_id' => $message->ticket_id,
            ],
            'available_at' => now(),
        ]);
    }
}
