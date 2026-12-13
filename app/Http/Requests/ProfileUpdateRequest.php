<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ProfileFieldRules;
use Illuminate\Foundation\Http\FormRequest;

class ProfileUpdateRequest extends FormRequest
{
    use ProfileFieldRules;

    private const PROFILE_COLUMNS = [
        'prefix_title', 'name', 'suffix_title',
        'personal_email', 'phone_number', 'mobile_number', 'whatsapp', 'linkedin',
        'show_contact_details',
        'current_status', 'year_of_enrollment', 'graduate_year', 'activities_caption',
    ];

    /**
     * The password changes only through the password form (it asks for the current one), the testimony only through My testimony.
     */
    public function rules(): array
    {
        return $this->profileFieldRules(...self::PROFILE_COLUMNS)
            + $this->photoRules('profile_photo', 10240, 'delete_profile_photo')
            + $this->documentListRules('activities_files', 'delete_activities_files', 50120)
            + ['skills' => ['nullable', 'string', 'max:1000']]
            + $this->documentListRules('certification_files', 'delete_certification_files', 10240);
    }

    /**
     * Validated text columns for User::fill() (contact sharing and uploaded files are handled separately).
     *
     * @return array<string, mixed>
     */
    public function profileData(): array
    {
        return collect($this->validated())
            ->only(array_diff(self::PROFILE_COLUMNS, ['show_contact_details']))
            ->all();
    }
}
