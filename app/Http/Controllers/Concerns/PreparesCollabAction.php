<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Business;
use App\Models\User;

trait PreparesCollabAction
{
    /**
     * The page owner can differ from the visible co-owner who receives the request.
     */
    protected function collabActionData(?User $person, ?int $ownerId): array
    {
        $viewer = auth()->user();

        return [
            'collabPerson' => $person && $viewer?->canCollabWith($person) ? $person : null,
            'collabBusinesses' => $viewer && $person && $viewer->canCollabWith($person) ? Business::visible()->runBy($viewer)->orderBy('name')->get(['id', 'name']) : collect(),
            'collabStatus' => $viewer && $ownerId && $viewer->id !== $ownerId ? $viewer->collabStatusWith($person) : null,
        ];
    }
}
