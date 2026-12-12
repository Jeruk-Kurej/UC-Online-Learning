<?php

namespace App\Actions\Collabs;

use App\Models\Collab;
use App\Models\Message;
use App\Models\User;

class AnswerCollabRequest
{
    public function accept(Collab $collab, User $recipient): void
    {
        $collab->update(['status' => Collab::STATUS_ACCEPTED]);

        Message::collabAccepted($recipient, $collab->sender_id);
    }

    public function reject(Collab $collab): void
    {
        $collab->update(['status' => Collab::STATUS_REJECTED]);
    }
}
