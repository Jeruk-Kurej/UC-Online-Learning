<?php

namespace App\Actions\Users;

use App\Models\User;

class SetUserVisibility
{
    /**
     * Show or hide a person's profile: hiding also removes them from the home page; work profiles follow their
     * person, and businesses hide through the visible scope (re-activating restores ones hidden earlier).
     */
    public function __invoke(User $user, bool $visible): User
    {
        $updateData = ['is_visible' => $visible];

        if (! $visible) {
            $updateData['is_featured'] = false;
        }

        $user->fill($updateData);
        $user->save();

        $user->companies()->update(['is_visible' => $visible]);
        if ($visible) {
            $user->businesses()->update(['is_visible' => true]);
        }

        return $user;
    }
}
