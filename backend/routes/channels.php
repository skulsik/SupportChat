<?php

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function (User $user, string $id) {
    return (string) $user->id === $id;
});

Broadcast::channel('support.tickets', function (User $user): bool {
    return $user->isSupport();
});

Broadcast::channel('tickets.{ticket}', function (
    User $user,
    Ticket $ticket
): bool {
    if ($ticket->isArchived()) {
        return false;
    }

    if ($user->isSupport()) {
        return true;
    }

    return $user->isCustomer()
        && $ticket->user_id === $user->id;
});
