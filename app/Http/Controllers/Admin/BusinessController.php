<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\QueuesImports;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ApprovalStatusRequest;
use App\Models\Business;
use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Admin moderation of businesses and work profiles: lists, approval, featuring, deletion and import.
 */
class BusinessController extends Controller
{
    use QueuesImports;

    public function index(Request $request): View|Response
    {
        $viewType = $request->get('type') === 'intrapreneur' ? 'intrapreneur' : 'entrepreneur';
        $businesses = $this->filteredList($request, $viewType)->newestFirst()->paginate(10)->withQueryString();

        if ($request->ajax()) {
            return $this->listPartial('businesses.admin.partials.list', compact('businesses', 'viewType'));
        }

        return view('businesses.admin.index', [
            'businesses' => $businesses,
            'viewType' => $viewType,
            'status' => $this->textInput($request, 'status'),
            'search' => $this->textInput($request, 'search'),
            'featured' => $this->textInput($request, 'featured'),
            'statusLabels' => Business::APPROVAL_STATUS_LABELS,
            'statusesWithReason' => Business::APPROVAL_STATUSES_WITH_REASON,
            'statusDialogLabels' => array_replace(array_flip([Business::APPROVAL_PENDING, Business::APPROVAL_APPROVED, Business::APPROVAL_NEEDS_REVISION, Business::APPROVAL_REJECTED]), Business::APPROVAL_STATUS_LABELS),
        ] + $this->listStats($viewType));
    }

    public function updateStatus(ApprovalStatusRequest $request, Business $business): RedirectResponse
    {
        return $this->applyStatus($request, $business, 'Business');
    }

    public function updateCompanyStatus(ApprovalStatusRequest $request, Company $company): RedirectResponse
    {
        return $this->applyStatus($request, $company, 'Company');
    }

    public function toggleFeatured(Request $request, Business $business): RedirectResponse|JsonResponse
    {
        if ($business->approval_status !== Business::APPROVAL_APPROVED) {
            return $this->reply($request, 'Only approved businesses can be featured.', false, errorField: 'approval');
        }

        $business->is_featured = ! $business->is_featured;
        $business->save();

        return $this->reply($request, $business->is_featured
            ? "\"{$business->name}\" is now featured."
            : "\"{$business->name}\" removed from featured.", data: ['is_featured' => $business->is_featured]);
    }

    public function import(Request $request): RedirectResponse|JsonResponse
    {
        $this->validate($request, [
            'file' => 'required|mimes:xlsx,xls,csv|max:20480',
        ]);

        return $this->startImport($request, 'active_import', 'Import error',
            queuedText: fn (string $format) => "Import queued! Format: {$format}.",
            queuedRedirect: fn (string $importId, string $format) => back()
                ->with('success', "Import queued! Format: {$format}. Processing ~1500 rows in background...")
                ->with('importId', $importId),
            failedRedirect: fn (\Throwable $e) => back()->withErrors(['error' => $e->getMessage()]),
        );
    }

    // --- List and statistics (entrepreneur businesses or intrapreneur work profiles) ---

    private function filteredList(Request $request, string $viewType): Builder
    {
        $query = $viewType === 'intrapreneur'
            ? Company::with(['user', 'category'])
            : Business::with(['user', 'category'])->entrepreneur();

        if ($status = $this->textInput($request, 'status')) {
            $query->where('approval_status', $status);
        }

        if ($viewType === 'entrepreneur' && in_array($request->get('featured'), ['yes', 'no'], true)) {
            $query->where('is_featured', $request->get('featured') === 'yes');
        }

        if ($search = $this->textInput($request, 'search')) {
            $query->where(function ($q) use ($search, $viewType) {
                $q->where('name', 'LIKE', "%{$search}%");
                if ($viewType === 'intrapreneur') {
                    $q->orWhere('position', 'LIKE', "%{$search}%");
                }
                $q->orWhereHas('user', function ($uq) use ($search) {
                    $uq->where('name', 'LIKE', "%{$search}%");
                });
            });
        }

        return $query;
    }

    /**
     * @return array<string, int>
     */
    private function listStats(string $viewType): array
    {
        $isIntrapreneur = $viewType === 'intrapreneur';
        $withReason = Business::APPROVAL_STATUSES_WITH_REASON;
        $inReason = implode(', ', array_fill(0, count($withReason), '?'));

        $row = ($isIntrapreneur ? Company::query() : Business::entrepreneur())
            ->selectRaw('COUNT(*) as totalBusinesses')
            ->selectRaw('SUM(CASE WHEN approval_status = ? THEN 1 ELSE 0 END) as approvedBusinesses', [Business::APPROVAL_APPROVED])
            ->selectRaw('SUM(CASE WHEN approval_status = ? THEN 1 ELSE 0 END) as pendingBusinesses', [Business::APPROVAL_PENDING])
            ->selectRaw("SUM(CASE WHEN approval_status IN ({$inReason}) THEN 1 ELSE 0 END) as rejectedBusinesses", $withReason)
            ->selectRaw($isIntrapreneur ? '0 as featuredBusinessesCount' : 'SUM(CASE WHEN is_featured = 1 THEN 1 ELSE 0 END) as featuredBusinessesCount')
            ->first();

        return array_map(fn ($count) => (int) $count, $row->only(['totalBusinesses', 'approvedBusinesses', 'pendingBusinesses', 'rejectedBusinesses', 'featuredBusinessesCount']));
    }

    // --- Helpers ---

    private function applyStatus(ApprovalStatusRequest $request, Business|Company $item, string $noun): RedirectResponse
    {
        $status = $request->input('status');
        $item->applyApprovalStatus($status, $request->input('rejection_reason'));

        return back()->with('success', $noun.' status updated to '.ucfirst(str_replace('_', ' ', (string) $status)));
    }
}
