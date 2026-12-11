<?php

namespace App\View\Components\Business;

use App\Models\Business;

/**
 * Box and text classes of the notices about an item's review: red once rejected, amber while it waits for the admin
 * team (pending or sent back for changes), plain otherwise. Tailwind reads this folder, so the class names stay whole.
 */
trait ColoursByApprovalStatus
{
    /**
     * @return array{0: string, 1: string} box classes, text classes
     */
    protected function approvalColours(string $status): array
    {
        return match ($status) {
            Business::APPROVAL_REJECTED => ['border-red-300 bg-red-50', 'text-red-900'],
            Business::APPROVAL_PENDING, Business::APPROVAL_NEEDS_REVISION => ['border-amber-300 bg-amber-50', 'text-amber-900'],
            default => ['border-line bg-white', 'text-gray-900'],
        };
    }
}
