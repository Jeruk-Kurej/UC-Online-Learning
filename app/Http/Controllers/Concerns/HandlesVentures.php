<?php

namespace App\Http\Controllers\Concerns;

use App\Http\Requests\BusinessFormRequest;
use App\Http\Requests\CompanyRequest;
use App\Models\Business;
use App\Models\Company;
use App\Models\User;
use App\Services\UploadStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

trait HandlesVentures
{
    use ResolvesRegionNames;

    protected function ventureAccess(Business|Company $venture): array
    {
        $canManage = Gate::allows('update', $venture);
        $public = $venture->isPublic();

        abort_unless($public || $canManage, 404);

        return [$canManage, $canManage && ! $public];
    }

    protected function ventureOwners(): Collection
    {
        return $this->currentUserIsAdmin() ? User::nonAdmins()->orderBy('name')->get(['id', 'name', 'email']) : collect();
    }

    /**
     * The business form uses a generated filename. Work profile logos keep the submitted company name.
     */
    protected function logoChanges(BusinessFormRequest|CompanyRequest $request, Business|Company|null $venture = null): array
    {
        $changes = [];
        if ($venture && $request->boolean('delete_logo')) {
            $venture->deleteFileFromStorage($venture->getRawOriginal('logo_url'));
            $changes['logo_url'] = null;
        }

        $workProfile = $request instanceof CompanyRequest;
        $field = $workProfile ? 'logo_url' : 'logo';
        if (($venture || ! $workProfile) && ! $request->hasFile($field)) {
            return $changes;
        }

        if ($venture) {
            $venture->deleteFileFromStorage($venture->getRawOriginal('logo_url'));
        }

        $logo = $request->file($field);
        if ($logo instanceof UploadedFile) {
            $changes['logo_url'] = $workProfile
                ? app(UploadStorage::class)->storeImage($logo, 'company-logos', Str::slug($request->validated('name')).'_'.time().'.'.$logo->getClientOriginalExtension())
                : app(UploadStorage::class)->storeImage($logo, 'logos');
        }

        return $changes;
    }
}
