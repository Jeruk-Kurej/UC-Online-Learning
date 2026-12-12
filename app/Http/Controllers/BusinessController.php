<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBusinessRequest;
use App\Http\Requests\UpdateBusinessRequest;
use App\Models\Business;
use App\Models\Category;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Business detail pages and owner forms.
 */
class BusinessController extends Controller
{
    use Concerns\HandlesVentures;
    use Concerns\PreparesCollabAction;

    public function create(): View
    {
        return $this->form(null);
    }

    public function show(Business $business): View
    {
        $business->load(['user', 'category', 'products', 'legalDocuments', 'certifications', 'members']);

        [$canManage, $showReviewNotice] = $this->ventureAccess($business);

        return view('businesses.show', [
            'business' => $business,
            'canManageBusiness' => $canManage,
            'showReviewNotice' => $showReviewNotice,
            ...$this->collabActionData($business->public_owner, $business->user_id),
            'showRevenue' => $canManage,
            'offersProducts' => in_array($business->offering_mode, ['product', 'both']),
            'offersServices' => in_array($business->offering_mode, ['service', 'both']),
            'products' => $business->products->where('type', 'product'),
            'services' => $business->products->where('type', 'service'),
        ]);
    }

    public function edit(Business $business): View
    {
        $this->authorize('update', $business);

        $business->load(['user', 'category', 'products', 'members', 'legalDocuments', 'certifications']);

        return $this->form($business);
    }

    public function update(UpdateBusinessRequest $request, Business $business): RedirectResponse
    {
        $data = $request->businessData();

        // --- Only admins may change visibility, featured status or the primary owner ---
        if (! $this->currentUserIsAdmin()) {
            unset($data['is_visible'], $data['is_featured'], $data['user_id']);
        }

        if ($this->currentUserIsAdmin() && $request->has('is_featured')) {
            $data['is_featured'] = $request->boolean('is_featured');
        }

        $data = array_replace($data, $this->logoChanges($request, $business));

        $resubmission = $business->resubmissionBy($request->user());

        $business->fill(array_merge($this->resolveRegionNames($data), $resubmission));
        $business->save();

        $this->syncMembers($request, $business);

        return redirect()->route('businesses.show', $business)->with('success', $resubmission
            ? 'Business updated and sent to the admin team for another review.'
            : 'Business updated successfully!');
    }

    public function destroy(Business $business): RedirectResponse
    {
        $this->authorize('delete', $business);

        $business->deleteWithOfferings();

        return redirect()->to($this->venturesHomeUrl())->with('success', "\"{$business->name}\" was deleted.");
    }

    public function my(): View
    {
        $user = Auth::user();
        $myBusinesses = Business::with(['category'])->where('user_id', $user->id)->latest()->get();
        $myCompanies = Company::with(['category'])->where('user_id', $user->id)->latest()->get();

        return view('businesses.my', compact('myBusinesses', 'myCompanies'));
    }

    public function store(StoreBusinessRequest $request): RedirectResponse
    {
        $isAdmin = $this->currentUserIsAdmin();

        // --- A student registers their own business and it waits for approval; an admin registers it for the student picked as owner, approved ---
        $data = $request->businessData();
        $data['user_id'] = $isAdmin ? $data['user_id'] : Auth::id();
        $data['type'] = 'entrepreneur';
        $data['is_visible'] = $isAdmin;
        $data['approval_status'] = Business::initialApprovalStatusFor(Auth::user());

        $data = array_replace($data, $this->logoChanges($request));

        $business = Business::create($this->resolveRegionNames($data));

        $this->syncMembers($request, $business);

        if ($isAdmin) {
            return redirect()->route('businesses.show', $business)->with('success', 'Business created successfully!');
        }

        return redirect()->route('businesses.my')->with('success', 'Business submitted for approval! An admin will review it soon.');
    }

    // --- Form helpers ---

    private function form(?Business $business): View
    {
        return view('businesses.form', [
            'business' => $business,
            'categories' => Category::all(),
            'users' => $this->ventureOwners(),
            ...$this->regionFormData($business?->province, $business?->city),
            'memberIds' => $business?->members->modelKeys() ?? [],
            'cancelUrl' => $this->venturesHomeUrl(),
        ]);
    }

    /**
     * Only admins choose who runs a business with its owner; an owner cannot add or remove people through the form.
     */
    private function syncMembers(Request $request, Business $business): void
    {
        if ($this->currentUserIsAdmin() && $request->has('owner_ids')) {
            $business->members()->sync((array) $request->input('owner_ids'));
        }
    }
}
