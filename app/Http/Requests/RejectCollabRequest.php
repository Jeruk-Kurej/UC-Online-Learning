<?php

namespace App\Http\Requests;

use App\Models\Collab;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Decline a collab request, with an optional preset reason and note.
 */
class RejectCollabRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reject_reason' => ['nullable', Rule::in(array_keys(Collab::REJECT_REASONS))],
            'reject_note' => ['nullable', 'string', 'max:300'],
        ];
    }
}
