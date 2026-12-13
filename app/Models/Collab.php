<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Collab extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_ENDED = 'ended';

    /**
     * Preset reasons a recipient can give when declining.
     */
    public const REJECT_REASONS = [
        'not_a_fit' => 'Not a fit for my business right now',
        'not_looking' => 'I am not looking for collaborations',
        'different_field' => 'Our fields are too different',
        'bad_timing' => 'The timing is not right',
        'other' => 'Other',
    ];

    /**
     * Days a sender waits before asking again after the 1st, 2nd and 3rd decline; a 4th decline closes the door.
     */
    public const RETRY_DAYS = [1, 3, 7];

    protected $fillable = [
        'sender_id',
        'recipient_id',
        'status',
        'business_id',
        'message',
        'reject_reason',
        'reject_note',
        'rejected_at',
        'reject_count',
    ];

    protected function casts(): array
    {
        return ['rejected_at' => 'datetime'];
    }

    public function business()
    {
        return $this->belongsTo(Business::class);
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function recipient()
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isAccepted(): bool
    {
        return $this->status === self::STATUS_ACCEPTED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function isEnded(): bool
    {
        return $this->status === self::STATUS_ENDED;
    }

    public function rejectReasonLabel(): ?string
    {
        return $this->reject_reason ? (self::REJECT_REASONS[$this->reject_reason] ?? null) : null;
    }

    /**
     * When the sender may ask again after being declined: null when the door is closed for good.
     */
    public function retryAt(): ?Carbon
    {
        $days = self::RETRY_DAYS[$this->reject_count - 1] ?? null;

        return $days === null ? null : $this->rejected_at?->copy()->addDays($days);
    }

    public function scopeAccepted(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACCEPTED);
    }

    public function scopeInvolving(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $pair) => $pair->where('sender_id', $user->id)
            ->orWhere('recipient_id', $user->id));
    }

    /**
     * Requests between two users, whoever sent them.
     */
    public function scopeBetween(Builder $query, int $firstId, int $secondId): Builder
    {
        return $query->where(function ($pair) use ($firstId, $secondId) {
            $pair->where(fn ($q) => $q->where('sender_id', $firstId)->where('recipient_id', $secondId))
                ->orWhere(fn ($q) => $q->where('sender_id', $secondId)->where('recipient_id', $firstId));
        });
    }

    /**
     * The other person in this connection, seen from the given user.
     */
    public function partnerFor(User $user): ?User
    {
        return $this->sender_id === $user->id ? $this->recipient : $this->sender;
    }
}
