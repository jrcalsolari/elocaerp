<?php

namespace App\Http\Controllers\Concerns;

use App\Models\CommercialDocument;
use App\Policies\TicketPolicy;

trait AuthorizesTickets
{
    protected function authorizeTicket(string $ability, ?CommercialDocument $ticket = null): void
    {
        /** @var TicketPolicy $policy */
        $policy = app(TicketPolicy::class);
        $user = auth()->user();

        $allowed = match ($ability) {
            'viewAny' => $policy->viewAny($user),
            'create' => $policy->create($user),
            'view' => $ticket !== null && $policy->view($user, $ticket),
            'update' => $ticket !== null && $policy->update($user, $ticket),
            'delete' => $ticket !== null && $policy->delete($user, $ticket),
            'assign' => $ticket !== null && $policy->assign($user, $ticket),
            'close' => $ticket !== null && $policy->close($user, $ticket),
            default => false,
        };

        abort_unless($allowed, 403);
    }
}
