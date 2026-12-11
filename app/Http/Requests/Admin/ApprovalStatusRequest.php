<?php

namespace App\Http\Requests\Admin;

use App\Models\Business;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An admin's decision on a business or work profile (the routes sit behind the admin middleware).
 */
class ApprovalStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(array_keys(Business::APPROVAL_STATUS_LABELS))],
            'rejection_reason' => 'required_if:status,'.implode(',', Business::APPROVAL_STATUSES_WITH_REASON),
        ];
    }
}
