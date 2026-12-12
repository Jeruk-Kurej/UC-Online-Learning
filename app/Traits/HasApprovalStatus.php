<?php

namespace App\Traits;

use App\Models\User;

trait HasApprovalStatus
{
    // --- Statuses an admin can give, with their labels; a reason is kept only when sending an item back ---

    public const APPROVAL_PENDING = 'pending';

    public const APPROVAL_APPROVED = 'approved';

    public const APPROVAL_REJECTED = 'rejected';

    public const APPROVAL_NEEDS_REVISION = 'need_revision';

    public const APPROVAL_STATUS_LABELS = [
        self::APPROVAL_PENDING => 'Pending approval',
        self::APPROVAL_APPROVED => 'Approved',
        self::APPROVAL_REJECTED => 'Rejected',
        self::APPROVAL_NEEDS_REVISION => 'Needs revision',
    ];

    public const APPROVAL_STATUSES_WITH_REASON = [self::APPROVAL_REJECTED, self::APPROVAL_NEEDS_REVISION];

    /**
     * An admin's own submission is approved at once; everyone else's waits for an admin.
     */
    public static function initialApprovalStatusFor(User $creator): string
    {
        return $creator->isAdmin() ? self::APPROVAL_APPROVED : self::APPROVAL_PENDING;
    }

    // --- Accessors ---

    public function getStatusAttribute(): string
    {
        return $this->approval_status ?? ($this->is_visible ? self::APPROVAL_APPROVED : self::APPROVAL_PENDING);
    }

    public function isApproved(): bool
    {
        return $this->status === self::APPROVAL_APPROVED;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::APPROVAL_STATUS_LABELS[$this->status] ?? self::APPROVAL_STATUS_LABELS[self::APPROVAL_PENDING];
    }

    // --- Scopes ---

    public function scopeVisible($query)
    {
        return $query->where('is_visible', true)
            ->where('approval_status', self::APPROVAL_APPROVED)
            ->where(fn ($q) => $this->whereSomeoneVisible($q));
    }

    // --- People ---

    protected function whereSomeoneVisible($query): void
    {
        $query->whereHas('user', fn ($q) => $q->where('is_visible', true));
    }

    public function hasVisiblePeople(): bool
    {
        return (bool) $this->user?->is_visible;
    }

    /**
     * The same rule as the visible scope, for one record: anyone may open it; otherwise only the people who manage it.
     */
    public function isPublic(): bool
    {
        return $this->is_visible && $this->approval_status === self::APPROVAL_APPROVED && $this->hasVisiblePeople();
    }

    // --- Admin decision: only approved items are visible; a reason is kept for rejections and revision requests ---

    public function hasReviewFeedback(): bool
    {
        return in_array($this->status, self::APPROVAL_STATUSES_WITH_REASON) && $this->rejection_reason;
    }

    /**
     * A student who saves an item the admin team sent back for revision hands it in again (pending, feedback cleared); an admin edit keeps the decision, and an approved or rejected item keeps its status.
     */
    public function resubmissionBy(User $editor): array
    {
        return ! $editor->isAdmin() && $this->approval_status === self::APPROVAL_NEEDS_REVISION
            ? ['approval_status' => self::APPROVAL_PENDING, 'rejection_reason' => null]
            : [];
    }

    public function applyApprovalStatus(string $status, ?string $reason): void
    {
        $this->fill([
            'approval_status' => $status,
            'rejection_reason' => in_array($status, self::APPROVAL_STATUSES_WITH_REASON) ? $reason : null,
            'is_visible' => $status === self::APPROVAL_APPROVED,
        ]);
        $this->save();
    }
}
