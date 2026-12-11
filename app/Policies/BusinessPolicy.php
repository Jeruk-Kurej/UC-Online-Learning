<?php

namespace App\Policies;

use App\Models\Business;
use App\Models\User;
use App\Policies\Concerns\KeepsRefusalText;
use Illuminate\Auth\Access\Response;

class BusinessPolicy
{
    use KeepsRefusalText;

    // --- Abilities ---

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Business $business): bool
    {
        return $business->canBeManagedBy($user);
    }

    public function delete(User $user, Business $business): bool
    {
        return $user->isAdmin() || $business->user_id === $user->id;
    }

    public function manageOfferings(User $user, Business $business): Response
    {
        return $this->allowOnly($business->canBeManagedBy($user), 'Unauthorized action.');
    }
}
