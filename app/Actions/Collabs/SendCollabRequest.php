<?php

namespace App\Actions\Collabs;

use App\Models\Collab;
use App\Models\Message;
use App\Models\User;

class SendCollabRequest
{
    /**
     * Returns null when sent, or the reason it was refused.
     */
    public function __invoke(User $sender, User $recipient, ?int $businessId, ?string $message = null): ?string
    {
        $existing = Collab::between($sender->id, $recipient->id)->first();

        $attributes = [
            'sender_id' => $sender->id,
            'recipient_id' => $recipient->id,
            'status' => Collab::STATUS_PENDING,
            'business_id' => $businessId,
            'message' => $message,
            'reject_reason' => null,
            'reject_note' => null,
        ];

        if ($existing) {
            if ($refusal = $this->refusal($existing, $sender)) {
                return $refusal;
            }

            // --- The waiting period binds only the person who was declined; asking from the other side or after an ended collab starts fresh ---
            $sameDirection = $existing->sender_id === $sender->id;
            $keepCount = $sameDirection && ($existing->isRejected() || $existing->isCancelled());
            $attributes['reject_count'] = $keepCount ? $existing->reject_count : 0;
            $attributes['rejected_at'] = $attributes['reject_count'] ? $existing->rejected_at : null;

            $existing->update($attributes);
        } else {
            Collab::create($attributes);
        }

        Message::collabInvite($sender, $recipient);

        return null;
    }

    private function refusal(Collab $existing, User $sender): ?string
    {
        if ($existing->isPending()) {
            return 'A collab request already exists.';
        }

        if ($existing->isAccepted()) {
            return 'You are already collaborating.';
        }

        // --- Cancelling is not a way round the waiting period: the same person may ask again a day after cancelling ---
        if ($existing->isCancelled() && $existing->sender_id === $sender->id && $existing->updated_at->addDay()->isFuture()) {
            return 'You can ask this person again '.$existing->updated_at->addDay()->diffForHumans().'.';
        }

        if ($existing->isRejected() && $existing->sender_id === $sender->id && $existing->reject_count > 0) {
            $retryAt = $existing->retryAt();

            if ($retryAt === null) {
                return 'This person declined your requests and you can no longer ask them.';
            }

            if ($retryAt->isFuture()) {
                return 'You can ask this person again '.$retryAt->diffForHumans().'.';
            }
        }

        return null;
    }
}
