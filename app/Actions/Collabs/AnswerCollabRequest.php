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

    public function reject(Collab $collab, User $recipient, ?string $reason = null, ?string $note = null): void
    {
        $collab->update([
            'status' => Collab::STATUS_REJECTED,
            'reject_reason' => $reason,
            'reject_note' => $note,
            'rejected_at' => now(),
            'reject_count' => $collab->reject_count + 1,
        ]);

        Message::collabRejected($recipient, $collab);
    }

    public function cancel(Collab $collab): void
    {
        $collab->update(['status' => Collab::STATUS_CANCELLED]);
    }

    public function end(Collab $collab, User $by): void
    {
        $collab->update(['status' => Collab::STATUS_ENDED, 'reject_count' => 0, 'rejected_at' => null]);

        Message::collabEnded($by, $collab->partnerFor($by)->id);
    }
}
