<?php

namespace App\Actions\Collabs;

use App\Models\Collab;
use App\Models\Message;
use App\Models\User;

class SendCollabRequest
{
    public function __invoke(User $sender, User $recipient): bool
    {
        $existing = Collab::between($sender->id, $recipient->id)->first();
        if ($existing && ! $existing->isRejected()) {
            return false;
        }

        $attributes = [
            'sender_id' => $sender->id,
            'recipient_id' => $recipient->id,
            'status' => Collab::STATUS_PENDING,
        ];

        if ($existing) {
            $existing->update($attributes);
        } else {
            Collab::create($attributes);
        }

        Message::collabInvite($sender, $recipient);

        return true;
    }
}
