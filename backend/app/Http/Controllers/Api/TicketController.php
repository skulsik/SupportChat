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
    private const PER_PAGE = 20;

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

        return TicketResource::collection(
            $query->paginate(self::PER_PAGE)
        )->response();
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

            $correlationId = $request->attributes->get('correlation_id');

            $outbox->recordMessageCreated($message, $correlationId);
            $outbox->recordTicketCreated($ticket->id, $correlationId);

            return $ticket;
        });

        $ticket->load('user:id,name')->loadCount('messages');

        return (new TicketResource($ticket))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Ticket $ticket): JsonResponse
    {
        $this->authorize('view', $ticket);

        $ticket->load([
            'user:id,name',
            'messages' => fn ($query) => $query
                ->with('user:id,name,role')
                ->reorder('id', 'desc')
                ->limit(20),
        ])->loadCount('messages');

        $ticket->setRelation(
            'messages',
            $ticket->messages->reverse()->values()
        );

        return (new TicketResource($ticket))->response();
    }

    public function close(Request $request, Ticket $ticket): JsonResponse
    {
        return $this->transition($request, $ticket, 'close');
    }

    public function reopen(Request $request, Ticket $ticket): JsonResponse
    {
        return $this->transition($request, $ticket, 'reopen');
    }

    public function archive(Request $request, Ticket $ticket): JsonResponse
    {
        return $this->transition($request, $ticket, 'archive');
    }

    public function restore(Request $request, Ticket $ticket): JsonResponse
    {
        return $this->transition($request, $ticket, 'restore');
    }

    private function transition(
        Request $request,
        Ticket $ticket,
        string $action
    ): JsonResponse {
        $this->authorize($action, $ticket);

        $updated = DB::transaction(function () use (
            $request,
            $ticket,
            $action
        ): ?Ticket {
            $locked = Ticket::query()
                ->lockForUpdate()
                ->findOrFail($ticket->id);

            $this->authorize($action, $locked);

            if ($locked->isArchived() && $action !== 'restore') {
                return null;
            }

            switch ($action) {
                case 'close':
                    if ($locked->isClosed()) {
                        return null;
                    }

                    $locked->status = Ticket::STATUS_CLOSED;
                    $locked->closed_at = now();
                    break;

                case 'reopen':
                    if ($locked->isOpen()) {
                        return null;
                    }

                    $locked->status = Ticket::STATUS_OPEN;
                    $locked->closed_at = null;
                    break;

                case 'archive':
                    $locked->archived_at = now();
                    $locked->archived_by = $request->user()->id;
                    break;

                case 'restore':
                    if (! $locked->isArchived()) {
                        return null;
                    }

                    $locked->archived_at = null;
                    $locked->archived_by = null;
                    break;
            }

            $locked->save();

            return $locked;
        });

        if ($updated === null) {
            return response()->json([
                'message' => 'The requested state transition is not allowed.',
            ], 409);
        }

        $updated->load('user:id,name')->loadCount('messages');

        return (new TicketResource($updated))->response();
    }
}
