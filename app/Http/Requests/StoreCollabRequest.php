<?php

namespace App\Http\Requests;

use App\Models\Business;
use App\Models\Collab;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Ask someone to collaborate: the business is one of the sender's own public ones, required whenever they have one.
 */
class StoreCollabRequest extends FormRequest
{
    public function authorize(): Response|bool
    {
        $recipient = $this->route('user');

        // --- Asking yourself is answered by the controller with its own message ---
        return $this->user()->is($recipient) ? true : Gate::inspect('create', [Collab::class, $recipient]);
    }

    public function rules(): array
    {
        $ids = Business::visible()->runBy($this->user())->pluck('id');

        return [
            'business_id' => [Rule::requiredIf($ids->isNotEmpty()), 'nullable', 'integer', Rule::in($ids)],
            'message' => ['nullable', 'string', 'max:300'],
        ];
    }

    public function messages(): array
    {
        return ['business_id.in' => 'Choose one of your public businesses to collaborate with.'];
    }
}
