<?php

namespace App\Policies;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TicketPolicy
{
    public function view(User $user, Ticket $ticket): Response
    {
        if ($user->isSupport()) {
            return Response::allow();
        }

        if ($user->isCustomer() && $ticket->user_id === $user->id && ! $ticket->isArchived()) {
            return Response::allow();
        }

        return Response::denyAsNotFound();
    }

    public function sendMessage(User $user, Ticket $ticket): bool
    {
        if ($user->isSupport()) {
            return true;
        }

        return $user->isCustomer() && $ticket->user_id === $user->id;
    }

    public function close(User $user, Ticket $ticket): Response
    {
        if ($user->isSupport()) {
            return Response::allow();
        }

        if ($user->isCustomer() && $ticket->user_id === $user->id) {
            return Response::allow();
        }

        return $user->isCustomer()
            ? Response::denyAsNotFound()
            : Response::deny();
    }

    public function reopen(User $user, Ticket $ticket): Response
    {
        return $this->close($user, $ticket);
    }

    public function archive(User $user, Ticket $ticket): bool
    {
        return $user->isSupport();
    }

    public function restore(User $user, Ticket $ticket): bool
    {
        return $user->isSupport();
    }
}
