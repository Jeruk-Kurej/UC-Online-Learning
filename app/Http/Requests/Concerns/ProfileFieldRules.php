<?php

namespace App\Http\Requests\Concerns;

trait ProfileFieldRules
{
    // --- Rules shared by the member profile form and the admin user forms (each caller keeps its own field order and upload limits) ---

    private const PROFILE_FIELD_RULES = [
        'name' => ['required', 'string', 'max:255'],
        'prefix_title' => ['nullable', 'string', 'max:255'],
        'suffix_title' => ['nullable', 'string', 'max:255'],
        'personal_email' => ['nullable', 'email', 'max:255'],
        'phone_number' => ['nullable', 'string', 'max:50'],
        'mobile_number' => ['nullable', 'string', 'max:50'],
        'whatsapp' => ['nullable', 'string', 'max:50'],
        'linkedin' => ['nullable', 'string', 'max:255'],
        'current_status' => ['nullable', 'string', 'max:255'],
        'year_of_enrollment' => ['nullable', 'string', 'max:50'],
        'graduate_year' => ['nullable', 'string', 'max:50'],
        'activities_caption' => ['nullable', 'string'],
        'show_contact_details' => ['nullable', 'boolean'],
    ];

    /**
     * @return array<string, array<int, string>>
     */
    protected function profileFieldRules(string ...$fields): array
    {
        $rules = [];
        foreach ($fields as $field) {
            $rules[$field] = self::PROFILE_FIELD_RULES[$field];
        }

        return $rules;
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function photoRules(string $field, int $maxKilobytes, ?string $deleteField = null): array
    {
        $rules = [$field => ['nullable', 'image', 'max:'.$maxKilobytes]];
        if ($deleteField !== null) {
            $rules[$deleteField] = ['nullable', 'boolean'];
        }

        return $rules;
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function documentListRules(string $filesField, string $deleteField, int $maxKilobytes): array
    {
        return [
            $filesField => ['nullable', 'array'],
            $filesField.'.*' => ['file', 'mimes:pdf,jpeg,png,jpg,webp', 'max:'.$maxKilobytes],
            $deleteField => ['nullable', 'array'],
            $deleteField.'.*' => ['string'],
        ];
    }
}
