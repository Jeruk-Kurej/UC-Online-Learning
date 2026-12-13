<?php

namespace App\Policies;

use App\Models\Message;
use App\Models\User;
use App\Policies\Concerns\KeepsRefusalText;
use Illuminate\Auth\Access\Response;

class MessagePolicy
{
    use KeepsRefusalText;

    // --- Abilities ---

    public function viewAny(User $user): Response
    {
        return $this->allowOnly(! $user->isAdmin(), 'Admin accounts have no inbox.');
    }

    public function view(User $user, Message $message): Response
    {
        $inbox = $this->viewAny($user);

        return $inbox->denied() ? $inbox : $this->allowOnly($message->recipient_id === $user->id);
    }
}
