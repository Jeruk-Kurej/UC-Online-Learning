<?php

namespace App\Policies;

use App\Models\Collab;
use App\Models\User;
use App\Policies\Concerns\KeepsRefusalText;
use Illuminate\Auth\Access\Response;

class CollabPolicy
{
    use KeepsRefusalText;

    // --- Abilities ---

    public function create(User $sender, User $recipient): Response
    {
        return $this->allowOnly($sender->canCollabWith($recipient));
    }

    public function answer(User $user, Collab $collab): Response
    {
        return $this->allowOnly($collab->recipient_id === $user->id);
    }
}
