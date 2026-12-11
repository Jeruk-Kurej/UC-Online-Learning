<?php

namespace App\View\Components\Business;

use App\Models\Business;
use Illuminate\Database\Eloquent\Model;
use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * The admin's reason under a rejected or needs-revision item.
 */
class ReviewFeedback extends Component
{
    use ColoursByApprovalStatus;

    // --- Title per outcome ---

    private const TITLES = [
        Business::APPROVAL_REJECTED => 'Why it was rejected',
        Business::APPROVAL_NEEDS_REVISION => 'What to change',
    ];

    public string $boxClass;

    public string $textClass;

    public string $title;

    public function __construct(public Model $item)
    {
        $outcome = $item->status === Business::APPROVAL_REJECTED ? Business::APPROVAL_REJECTED : Business::APPROVAL_NEEDS_REVISION;
        [$this->boxClass, $this->textClass] = $this->approvalColours($outcome);
        $this->title = self::TITLES[$outcome];
    }

    public function render(): View
    {
        return view('components.business.review-feedback');
    }
}
