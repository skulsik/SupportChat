<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTicketRequest;
use App\Http\Resources\TicketResource;
use App\Models\Ticket;
use App\Services\Outbox\OutboxEventRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TicketController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = Ticket::query()
            ->whereNull('archived_at')
            ->with('user:id,name')
            ->withCount('messages')
            ->orderByDesc('id');

        if ($user->isCustomer()) {
            $query->where('user_id', $user->id);
        }

        return TicketResource::collection($query->get())
            ->response();
    }

    public function store(
        StoreTicketRequest $request,
        OutboxEventRecorder $outbox
    ): JsonResponse {
        $data = $request->validated();

        $ticket = DB::transaction(function () use (
            $request,
            $data,
            $outbox
        ): Ticket {
            $ticket = Ticket::create([
                'user_id' => $request->user()->id,
                'subject' => $data['subject'],
                'status' => Ticket::STATUS_OPEN,
            ]);

            $message = $ticket->messages()->create([
                'user_id' => $request->user()->id,
                'body' => $data['message'],
                'client_message_id' => $data['client_message_id'],
            ]);

            $outbox->recordMessageCreated(
                $message,
                $request->attributes->get('correlation_id')
            );

            return $ticket;
        });

        $ticket->load([
            'user:id,name',
            'messages.user:id,name,role',
        ])->loadCount('messages');

        return (new TicketResource($ticket))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Ticket $ticket): JsonResponse
    {
        $this->authorize('view', $ticket);

        $ticket->load([
            'user:id,name',
            'messages.user:id,name,role',
        ])->loadCount('messages');

        return (new TicketResource($ticket))->response();
    }

    public function close(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('close', $ticket);

        if ($ticket->isArchived() || $ticket->isClosed()) {
            return $this->conflict('Ticket is already closed or archived.');
        }

        $ticket->update([
            'status' => Ticket::STATUS_CLOSED,
            'closed_at' => now(),
        ]);

        return (new TicketResource($ticket->refresh()))->response();
    }

    public function reopen(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('reopen', $ticket);

        if ($ticket->isArchived() || $ticket->isOpen()) {
            return $this->conflict('Ticket is already open or archived.');
        }

        $ticket->update([
            'status' => Ticket::STATUS_OPEN,
            'closed_at' => null,
        ]);

        return (new TicketResource($ticket->refresh()))->response();
    }

    public function archive(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('archive', $ticket);

        if ($ticket->isArchived()) {
            return $this->conflict('Ticket is already archived.');
        }

        $ticket->update([
            'archived_at' => now(),
            'archived_by' => $request->user()->id,
        ]);

        return (new TicketResource($ticket->refresh()))->response();
    }

    public function restore(Ticket $ticket): JsonResponse
    {
        $this->authorize('restore', $ticket);

        if (! $ticket->isArchived()) {
            return $this->conflict('Ticket is not archived.');
        }

        $ticket->update([
            'archived_at' => null,
            'archived_by' => null,
        ]);

        return (new TicketResource($ticket->refresh()))->response();
    }

    private function conflict(string $message): JsonResponse
    {
        return response()->json(['message' => $message], 409);
    }
}
