<?php

namespace App\Http\Controllers;

use App\Http\Requests\CompanyRequest;
use App\Models\Category;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Work profiles (intrapreneurs): public page and owner create/edit.
 */
class CompanyController extends Controller
{
    use Concerns\HandlesVentures;

    public function show(Company $company): View
    {
        $company->load(['user', 'category']);

        [$canManage, $showReviewNotice] = $this->ventureAccess($company);

        return view('work-profiles.show', [
            'company' => $company,
            'student' => $company->user,
            'canManage' => $canManage,
            'showReviewNotice' => $showReviewNotice,
        ]);
    }

    public function create(): View
    {
        return $this->form(null);
    }

    public function store(CompanyRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $isAdmin = $this->currentUserIsAdmin();

        // --- A student adds their own work profile and it waits for approval; an admin adds it for the student picked as owner, approved ---
        $data['user_id'] = $isAdmin ? $data['user_id'] : Auth::id();
        $data['is_visible'] = true;
        $data['approval_status'] = Company::initialApprovalStatusFor(Auth::user());

        $data = array_replace($data, $this->logoChanges($request));

        $company = Company::create($this->resolveRegionNames($data, titleCase: true));

        return redirect()->route('intrapreneurs.show', $company)->with('success', 'Work profile registered successfully!');
    }

    public function edit(Company $company): View
    {
        $this->authorize('update', $company);

        return $this->form($company);
    }

    public function update(Company $company, CompanyRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $data = array_replace($data, $this->logoChanges($request, $company));

        if ($data['name'] !== $company->name) {
            $data['slug'] = $company->freshSlugFor($data['name']);
        }

        $resubmission = $company->resubmissionBy($request->user());

        $company->update(array_merge($this->resolveRegionNames($data, titleCase: true), $resubmission));

        return redirect()->route('intrapreneurs.show', $company)->with('success', $resubmission
            ? 'Work profile updated and sent to the admin team for another review.'
            : 'Work profile updated successfully!');
    }

    public function destroy(Company $company): RedirectResponse
    {
        $this->authorize('delete', $company);

        $company->delete();

        return redirect()->to($this->venturesHomeUrl())->with('success', "\"{$company->name}\" was deleted.");
    }

    // --- Form helpers ---

    private function form(?Company $company): View
    {
        return view('work-profiles.form', [
            'company' => $company,
            'categories' => Category::all(),
            'isAdmin' => $this->currentUserIsAdmin(),
            ...$this->regionFormData($company?->province, $company?->city),
            'companyScales' => Company::SCALES,
            'owners' => $company ? collect() : $this->ventureOwners(),
            'cancelUrl' => $company ? route('intrapreneurs.show', $company) : $this->venturesHomeUrl(),
        ]);
    }
}
