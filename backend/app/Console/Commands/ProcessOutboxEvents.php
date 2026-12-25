<?php

namespace App\Console\Commands;

use App\Events\MessageCreated;
use App\Events\TicketCreated;
use App\Models\OutboxEvent;
use App\Models\TicketMessage;
use App\Services\Outbox\OutboxEventRecorder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class ProcessOutboxEvents extends Command
{
    protected $signature = 'app:process-outbox-events {--limit=100 : Maximum events to process}';

    protected $description = 'Process pending transactional outbox events';

    private const MAX_ATTEMPTS = 8;

    private const LOCK_TIMEOUT_MINUTES = 5;

    public function handle(): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $processed = 0;

        while ($processed < $limit) {
            $event = $this->claimNextEvent();

            if ($event === null) {
                break;
            }

            $this->processEvent($event);
            $processed++;
        }

        $this->info("Processed {$processed} outbox event(s).");

        return self::SUCCESS;
    }

    private function claimNextEvent(): ?OutboxEvent
    {
        return DB::transaction(function (): ?OutboxEvent {
            $now = now();

            $event = OutboxEvent::query()
                ->whereNull('processed_at')
                ->whereNull('failed_at')
                ->where('available_at', '<=', $now)
                ->where(function ($query) use ($now): void {
                    $query->whereNull('locked_at')
                        ->orWhere(
                            'locked_at',
                            '<',
                            $now->copy()->subMinutes(self::LOCK_TIMEOUT_MINUTES)
                        );
                })
                ->orderBy('created_at')
                ->lock('for update skip locked')
                ->first();

            if ($event === null) {
                return null;
            }

            $event->update([
                'lock_token' => (string) Str::uuid(),
                'locked_at' => $now,
                'attempts' => $event->attempts + 1,
            ]);

            return $event->fresh();
        });
    }

    private function processEvent(OutboxEvent $event): void
    {
        $logger = Log::channel();

        $logger->withContext([
            'correlation_id' => $event->correlation_id,
            'outbox_event_id' => $event->id,
            'event_type' => $event->event_type,
            'ticket_id' => $event->aggregate_id,
            'attempt' => $event->attempts,
        ]);

        try {
            match ($event->event_type) {
                OutboxEventRecorder::EVENT_TICKET_MESSAGE_CREATED =>
                    $this->broadcastMessageCreated($event),

                OutboxEventRecorder::EVENT_TICKET_CREATED =>
                    $this->broadcastTicketCreated($event),

                default => throw new \UnexpectedValueException(
                    'Unsupported outbox event type.'
                ),
            };

            $updated = OutboxEvent::query()
                ->whereKey($event->id)
                ->where('lock_token', $event->lock_token)
                ->whereNull('processed_at')
                ->update([
                    'processed_at' => now(),
                    'lock_token' => null,
                    'locked_at' => null,
                    'last_error' => null,
                ]);

            if ($updated === 0) {
                Log::warning('Outbox event lock was lost before completion.');
            } else {
                Log::info('Outbox event processed successfully.');
            }
        } catch (Throwable $exception) {
            $this->handleFailure($event, $exception);
        } finally {
            $logger->withoutContext([
                'correlation_id',
                'outbox_event_id',
                'event_type',
                'ticket_id',
                'attempt',
            ]);
        }
    }

    private function broadcastMessageCreated(OutboxEvent $event): void
    {
        $messageId = $event->payload['message_id'] ?? null;

        if ($messageId === null) {
            throw new \UnexpectedValueException(
                'Outbox event does not contain a message ID.'
            );
        }

        $message = TicketMessage::query()
            ->with('user:id,name,role')
            ->whereKey($messageId)
            ->where('ticket_id', $event->aggregate_id)
            ->firstOrFail();

        event(new MessageCreated($message));
    }

    private function broadcastTicketCreated(OutboxEvent $event): void
    {
        $ticketId = $event->payload['ticket_id'] ?? null;

        if ($ticketId === null || (int) $ticketId !== (int) $event->aggregate_id) {
            throw new \UnexpectedValueException(
                'Outbox event does not contain a valid ticket ID.'
            );
        }

        event(new TicketCreated((int) $ticketId));
    }

    private function handleFailure(
        OutboxEvent $event,
        Throwable $exception
    ): void {
        $errorClass = class_basename($exception);
        $now = now();

        $updates = [
            'lock_token' => null,
            'locked_at' => null,
            'last_error' => $errorClass,
        ];

        if ($event->attempts >= self::MAX_ATTEMPTS) {
            $updates['failed_at'] = $now;

            Log::error('Outbox event permanently failed.', [
                'exception_class' => $errorClass,
            ]);
        } else {
            $delay = min(
                2 ** ($event->attempts - 1),
                300
            );

            $updates['available_at'] = $now->copy()->addSeconds($delay);

            Log::warning('Outbox event processing failed; retry scheduled.', [
                'retry_after_seconds' => $delay,
                'exception_class' => $errorClass,
            ]);
        }

        OutboxEvent::query()
            ->whereKey($event->id)
            ->where('lock_token', $event->lock_token)
            ->update($updates);
    }
}
