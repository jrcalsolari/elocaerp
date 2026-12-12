<?php

namespace App\Policies;

use App\Models\CommercialDocument;
use App\Models\User;

class TicketPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('tickets.view');
    }

    public function view(User $user, CommercialDocument $commercialDocument): bool
    {
        return $user->can('tickets.view');
    }

    public function create(User $user): bool
    {
        return $user->can('tickets.create');
    }

    public function update(User $user, CommercialDocument $commercialDocument): bool
    {
        return $user->can('tickets.update');
    }

    public function delete(User $user, CommercialDocument $commercialDocument): bool
    {
        return $user->can('tickets.delete');
    }

    public function assign(User $user, CommercialDocument $commercialDocument): bool
    {
        return $user->can('tickets.assign');
    }

    public function close(User $user, CommercialDocument $commercialDocument): bool
    {
        return $user->can('tickets.close');
    }
}
