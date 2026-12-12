<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Collab extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'sender_id',
        'recipient_id',
        'status',
    ];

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
