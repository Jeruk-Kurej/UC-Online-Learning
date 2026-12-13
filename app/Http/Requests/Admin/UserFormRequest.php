<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\ProfileFieldRules;
use App\Models\User;
use App\Support\StudentStatus;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Fields shared by the admin create-user and edit-user forms. The routes sit behind the admin middleware.
 */
abstract class UserFormRequest extends FormRequest
{
    use ProfileFieldRules;

    public function authorize(): bool
    {
        return true;
    }

    // --- Rule groups (kept in form order so error messages keep their order) ---

    protected function accountRules(string $email, array $password): array
    {
        return $this->profileFieldRules('name') + [
            'email' => $email,
            'password' => $password,
            'role' => 'required|in:'.User::ROLE_USER.','.User::ROLE_ADMIN,
            'student_status' => 'required_if:role,'.User::ROLE_USER.'|nullable|string|in:'.implode(',', array_keys(StudentStatus::LABELS)),
        ];
    }

    protected function profileRules(): array
    {
        return $this->profileFieldRules(
            'prefix_title',
            'suffix_title',
            'personal_email',
            'phone_number',
            'mobile_number',
            'whatsapp',
            'linkedin',
        ) + [
            'nis' => ['nullable', 'string', 'max:255'],
        ] + $this->profileFieldRules(
            'year_of_enrollment',
            'graduate_year',
        ) + [
            'major' => ['nullable', 'string', 'max:255'],
        ] + $this->profileFieldRules(
            'current_status',
        ) + [
            'testimony' => ['nullable', 'string'],
        ] + $this->profileFieldRules(
            'activities_caption',
            'show_contact_details',
        );
    }

    protected function ownershipRules(): array
    {
        return [
            'is_visible' => 'nullable|boolean',
            'owned_businesses' => 'nullable|array',
            'owned_businesses.*' => 'exists:businesses,id',
        ];
    }

    // --- Profile columns taken from the form (empty fields are stored as null; admins get the default status) ---

    public function profileData(): array
    {
        $validated = $this->validated();
        $data = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
            'student_status' => $validated['role'] === User::ROLE_ADMIN ? 'active' : $validated['student_status'],
        ];

        foreach (['prefix_title', 'suffix_title', 'personal_email', 'phone_number', 'mobile_number', 'whatsapp', 'linkedin',
            'nis', 'year_of_enrollment', 'graduate_year', 'major', 'current_status', 'testimony', 'activities_caption'] as $field) {
            $data[$field] = $validated[$field] ?? null;
        }

        return $data;
    }
}
