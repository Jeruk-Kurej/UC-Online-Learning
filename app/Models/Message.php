<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Message extends Model
{
    use HasFactory, \App\Traits\OrdersNewestFirst;

    public const TYPE_COLLAB_INVITE = 'collab_invite';

    public const TYPE_COLLAB_ACCEPTED = 'collab_accepted';

    public const TYPE_COLLAB_REJECTED = 'collab_rejected';

    public const TYPE_COLLAB_ENDED = 'collab_ended';

    protected $fillable = [
        'sender_id',
        'recipient_id',
        'subject',
        'body',
        'type',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
        ];
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public static function collabInvite(User $sender, User $recipient, ?string $note = null): void
    {
        self::create([
            'sender_id' => $sender->id,
            'recipient_id' => $recipient->id,
            'subject' => 'Collab request from '.$sender->name,
            'body' => $sender->name.' would like to connect with you on UC Online Learning. Open the request to accept or decline it.'.($note ? "\n\n\"".$note.'"' : ''),
            'type' => self::TYPE_COLLAB_INVITE,
        ]);
    }

    public static function collabAccepted(User $recipient, int $senderId): void
    {
        self::create([
            'sender_id' => $recipient->id,
            'recipient_id' => $senderId,
            'subject' => 'Collab request accepted',
            'body' => $recipient->name.' accepted your collab request. You are now collaborating.',
            'type' => self::TYPE_COLLAB_ACCEPTED,
        ]);
    }

    public static function collabRejected(User $recipient, Collab $collab): void
    {
        $body = $recipient->name.' declined your collab request.';
        if ($label = $collab->rejectReasonLabel()) {
            $body .= "\n\nReason: ".$label;
        }
        if ($collab->reject_note) {
            $body .= "\n\n\"".$collab->reject_note.'"';
        }
        $retryAt = $collab->retryAt();
        $body .= $retryAt
            ? "\n\nYou can ask again ".$retryAt->diffForHumans().'.'
            : "\n\nYou can no longer send this person a request.";

        self::create([
            'sender_id' => $recipient->id,
            'recipient_id' => $collab->sender_id,
            'subject' => 'Collab request declined',
            'body' => $body,
            'type' => self::TYPE_COLLAB_REJECTED,
        ]);
    }

    public static function collabEnded(User $by, int $otherId): void
    {
        self::create([
            'sender_id' => $by->id,
            'recipient_id' => $otherId,
            'subject' => 'Collaboration ended',
            'body' => $by->name.' ended the collaboration with you.',
            'type' => self::TYPE_COLLAB_ENDED,
        ]);
    }

    public function isCollabInvite(): bool
    {
        return $this->type === self::TYPE_COLLAB_INVITE;
    }

    /**
     * A resend can reverse the same row. An earlier invitation only matches its original direction.
     */
    public function invitedCollab(): ?Collab
    {
        if (! $this->isCollabInvite()) {
            return null;
        }

        return Collab::where('sender_id', $this->sender_id)
            ->where('recipient_id', $this->recipient_id)
            ->first();
    }

    public function getExcerptAttribute(): string
    {
        return Str::limit(strip_tags($this->body), 150);
    }

    public function markAsRead(): void
    {
        if (is_null($this->read_at)) {
            $this->update(['read_at' => now()]);
        }
    }
}
