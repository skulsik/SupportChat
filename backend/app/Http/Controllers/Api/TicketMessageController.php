<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTicketMessageRequest;
use App\Http\Resources\TicketMessageResource;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Services\Outbox\OutboxEventRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\QueryException;

class TicketMessageController extends Controller
{
    private const PER_PAGE = 20;

    public function index(
        \Illuminate\Http\Request $request,
        Ticket $ticket
    ): JsonResponse {
        $this->authorize('view', $ticket);

        if ($request->filled('before_id') && $request->filled('after_id')) {
            throw ValidationException::withMessages([
                'before_id' => ['The before_id and after_id parameters cannot be used together.'],
                'after_id' => ['The before_id and after_id parameters cannot be used together.'],
            ]);
        }

        $validated = $request->validate([
            'before_id' => ['nullable', 'integer', 'min:1'],
            'after_id' => ['nullable', 'integer', 'min:0'],
        ]);

        $query = $ticket->messages()
            ->with('user:id,name,role');

        if (array_key_exists('after_id', $validated) && $validated['after_id'] !== null) {
            $items = $query
                ->where('id', '>', $validated['after_id'])
                ->orderBy('id')
                ->limit(101)
                ->get();

            $hasMore = $items->count() > 100;
            $messages = $items->take(100)->values();

            return response()->json([
                'data' => TicketMessageResource::collection($messages),
                'meta' => [
                    'per_page' => 100,
                    'has_more' => $hasMore,
                    'next_before_id' => null,
                    'next_after_id' => $hasMore
                        ? $messages->last()?->id
                        : null,
                ],
            ]);
        }

        $query->reorder('id', 'desc');

        if (! empty($validated['before_id'])) {
            $query->where('id', '<', $validated['before_id']);
        }

        $items = $query->limit(self::PER_PAGE + 1)->get();
        $hasMore = $items->count() > self::PER_PAGE;

        $messages = $items
            ->take(self::PER_PAGE)
            ->reverse()
            ->values();

        return response()->json([
            'data' => TicketMessageResource::collection($messages),
            'meta' => [
                'per_page' => self::PER_PAGE,
                'has_more' => $hasMore,
                'next_before_id' => $hasMore
                    ? $messages->first()?->id
                    : null,
                'next_after_id' => null,
            ],
        ]);
    }

    public function store(
        StoreTicketMessageRequest $request,
        Ticket $ticket,
        OutboxEventRecorder $outbox
    ): JsonResponse {
        $this->authorize('sendMessage', $ticket);

        $data = $request->validated();

        try {
            [$message, $created] = DB::transaction(function () use (
                $request,
                $ticket,
                $data,
                $outbox
            ): array {
                $lockedTicket = Ticket::query()
                    ->lockForUpdate()
                    ->findOrFail($ticket->id);

                if (! $lockedTicket->isOpen() || $lockedTicket->isArchived()) {
                    abort(409, 'Messages cannot be sent to a closed or archived ticket.');
                }

                $existing = $lockedTicket->messages()
                    ->where('client_message_id', $data['client_message_id'])
                    ->first();

                if ($existing !== null) {
                    if (
                        $existing->user_id !== $request->user()->id
                        || $existing->body !== $data['message']
                    ) {
                        abort(409, 'The client message ID has already been used.');
                    }

                    return [$existing, false];
                }

                $message = $lockedTicket->messages()->create([
                    'user_id' => $request->user()->id,
                    'body' => $data['message'],
                    'client_message_id' => $data['client_message_id'],
                ]);

                $outbox->recordMessageCreated(
                    $message,
                    $request->attributes->get('correlation_id')
                );

                return [$message, true];
            });
        } catch (QueryException $exception) {
            // A unique-index conflict can occur when identical requests
            // arrive concurrently. Resolve it after the transaction rolls back.
            $message = $ticket->messages()
                ->where('client_message_id', $data['client_message_id'])
                ->first();

            if (
                $message === null
                || $message->user_id !== $request->user()->id
                || $message->body !== $data['message']
            ) {
                throw $exception;
            }

            $created = false;
        }

        $message->load('user:id,name,role');

        return (new TicketMessageResource($message))
            ->response()
            ->setStatusCode($created ? 201 : 200);
    }
}
