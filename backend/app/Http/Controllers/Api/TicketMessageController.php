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

class TicketMessageController extends Controller
{
    public function store(
        StoreTicketMessageRequest $request,
        Ticket $ticket,
        OutboxEventRecorder $outbox
    ): JsonResponse {
        $this->authorize('sendMessage', $ticket);

        if (! $ticket->isOpen() || $ticket->isArchived()) {
            return response()->json([
                'message' => 'Messages cannot be sent to a closed or archived ticket.',
            ], 409);
        }

        $data = $request->validated();

        $message = DB::transaction(function () use (
            $request,
            $ticket,
            $data,
            $outbox
        ): TicketMessage {
            $message = $ticket->messages()->firstOrCreate(
                [
                    'client_message_id' => $data['client_message_id'],
                ],
                [
                    'user_id' => $request->user()->id,
                    'body' => $data['message'],
                ]
            );

            if ($message->wasRecentlyCreated) {
                $outbox->recordMessageCreated(
                    $message,
                    $request->attributes->get('correlation_id')
                );
            }

            return $message;
        });

        $message->load('user:id,name,role');

        return (new TicketMessageResource($message))
            ->response()
            ->setStatusCode($message->wasRecentlyCreated ? 201 : 200);
    }
}
