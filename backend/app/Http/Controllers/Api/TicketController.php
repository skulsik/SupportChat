<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTicketRequest;
use App\Http\Resources\TicketResource;
use App\Models\Ticket;
use App\Models\TicketMessage;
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

    public function store(StoreTicketRequest $request): JsonResponse
    {
        $data = $request->validated();

        $ticket = DB::transaction(function () use ($request, $data): Ticket {
            $ticket = Ticket::create([
                'user_id' => $request->user()->id,
                'subject' => $data['subject'],
                'status' => Ticket::STATUS_OPEN,
            ]);

            $ticket->messages()->create([
                'user_id' => $request->user()->id,
                'body' => $data['message'],
                'client_message_id' => $data['client_message_id'],
            ]);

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
}
