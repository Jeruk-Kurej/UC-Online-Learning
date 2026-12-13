<?php

namespace App\Http\Requests\Admin;

use Illuminate\Validation\Rules;

class UpdateUserRequest extends UserFormRequest
{
    public function rules(): array
    {
        return $this->accountRules('required|string|email|max:255|unique:users,email,'.$this->route('user')->id, ['nullable', 'confirmed', Rules\Password::defaults()])
            + $this->profileRules()
            + $this->photoRules('profile_photo_url', 5120, 'delete_profile_photo_url')
            + $this->documentListRules('activities_docs', 'delete_activities_files', 10240)
            + $this->ownershipRules();
    }
}
