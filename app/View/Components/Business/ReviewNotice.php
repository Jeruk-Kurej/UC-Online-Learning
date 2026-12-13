<?php

namespace App\View\Components\Business;

use App\Models\Business;
use Illuminate\Database\Eloquent\Model;
use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * Tells the people who manage a business or work profile why visitors cannot see it yet, and what to do about it.
 */
class ReviewNotice extends Component
{
    use ColoursByApprovalStatus;

    // --- Title and explanation per status (":noun" is "business" or "work profile"); an approved item that is still not public is hidden ---

    private const TEXTS = [
        Business::APPROVAL_PENDING => ['Waiting for approval', 'Only you and the admin team can see this :noun. It appears in the directory once the admin team approves it.'],
        Business::APPROVAL_NEEDS_REVISION => ['Changes requested', 'The admin team asked for changes. Edit the :noun and save it to send it back for review.'],
        Business::APPROVAL_REJECTED => ['Not approved', 'The admin team did not approve this :noun, so only you and the admin team can see it.'],
        'hidden' => ['Hidden from visitors', 'Only you and the admin team can see this :noun right now.'],
    ];

    public string $boxClass;

    public string $textClass;

    public string $title;

    public string $text;

    public ?string $reason;

    public function __construct(public Model $item, string $noun)
    {
        $state = $item->status !== Business::APPROVAL_APPROVED && isset(self::TEXTS[$item->status]) ? $item->status : 'hidden';
        [$this->boxClass, $this->textClass] = $this->approvalColours($state);
        [$this->title, $text] = self::TEXTS[$state];
        $this->text = str_replace(':noun', $noun, $text);
        $this->reason = $item->hasReviewFeedback() ? $item->rejection_reason : null;
    }

    public function render(): View
    {
        return view('components.business.review-notice');
    }
}
