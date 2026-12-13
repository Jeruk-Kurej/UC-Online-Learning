<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Auth\PasswordController;
use App\Http\Requests\ProfileUpdateRequest;
use App\Models\User;
use App\Services\UserUploads;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    private function getUser(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }

    public function edit(Request $request): RedirectResponse|View
    {
        $user = $this->getUser($request);
        $needsCurrentPassword = PasswordController::needsCurrentPassword();

        if ($user->isAdmin()) {
            return view('profile.account', ['user' => $user, 'needsCurrentPassword' => $needsCurrentPassword]);
        }

        return view('profile.edit', ['user' => $user, 'needsCurrentPassword' => $needsCurrentPassword]);
    }

    public function update(ProfileUpdateRequest $request, UserUploads $uploads): RedirectResponse
    {
        $user = $this->getUser($request);

        $user->fill($request->profileData());
        $user->show_contact_details = $request->boolean('show_contact_details');

        $uploads->syncProfile($request, $user);
        $user->save();

        if ($request->has('skills')) {
            $user->syncSkillNames($request->validated('skills'));
        }

        return Redirect::route('profile.edit')->with('success', 'Profile updated!');
    }
}
