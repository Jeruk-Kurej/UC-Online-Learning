<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Register or edit a work profile (intrapreneur company). Editing is for its owner and admins.
 */
class CompanyRequest extends FormRequest
{
    public function authorize(): Response|bool
    {
        $company = $this->route('company');

        return $company ? Gate::inspect('update', $company) : true;
    }

    public function rules(): array
    {
        return $this->ownerRules() + [
            'name' => 'required|string|max:255',
            'category_id' => 'required|exists:categories,id',
            'position' => 'required|string|max:255',
            'level_position' => 'nullable|string|max:255',
            'company_scale' => 'nullable|string|max:255',
            'province' => 'nullable',
            'city' => 'nullable',
            'year_started_working' => 'nullable|integer|min:1900|max:'.(date('Y') + 1),
            'job_description' => 'required|string|min:10',
            'logo_url' => 'nullable|image|max:5120',
        ];
    }

    // --- An admin adds a work profile for a student (never for an admin account); a student always adds their own ---

    private function ownerRules(): array
    {
        if ($this->route('company') || ! $this->user()->isAdmin()) {
            return [];
        }

        return [
            'user_id' => ['required', Rule::exists('users', 'id')->where(fn ($users) => $users->where('role', '!=', User::ROLE_ADMIN))],
        ];
    }
}
