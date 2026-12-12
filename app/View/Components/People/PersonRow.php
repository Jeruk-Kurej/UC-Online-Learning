<?php

namespace App\View\Components\People;

use App\Models\User;
use Illuminate\View\Component;
use Illuminate\View\View;

class PersonRow extends Component
{
    public ?string $photo;

    public string $size;

    public string $textSize;

    public string $rowClass;

    public function __construct(public User $person, public string $variant = 'inbox')
    {
        $useInitial = in_array($variant, ['admin', 'byline']) && ! $person->has_profile_photo;
        $this->photo = $useInitial ? null : $person->profile_photo_url;

        [$this->size, $this->textSize] = match ($variant) {
            'byline' => ['h-9 w-9', 'text-sm'],
            'admin' => ['h-10 w-10', 'text-base'],
            'profile' => ['h-16 w-16', 'text-2xl'],
            default => ['h-14 w-14', 'text-xl'],
        };

        $this->rowClass = match ($variant) {
            'byline' => 'mt-auto flex items-center gap-2 pt-4',
            'admin' => 'flex min-w-0 items-center gap-3 text-left',
            'testimony' => 'flex items-start gap-4',
            default => 'flex items-center gap-4',
        };
    }

    public function render(): View
    {
        return view('components.people.person-row');
    }
}
