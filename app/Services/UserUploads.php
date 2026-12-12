<?php

namespace App\Services;

use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Http\Requests\ProfileUpdateRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class UserUploads
{
    public function __construct(private UploadStorage $storage) {}

    public function forNewUser(StoreUserRequest $request, string $name): array
    {
        $slug = Str::slug($name);
        $data = $this->photo($request, 'profile_photo_url', $slug);
        $document = $request->file('activities_doc_url');
        if ($document instanceof UploadedFile) {
            $data['activities_doc_url'] = $this->storage->store($document, 'student-activities', 'act_'.$slug.'_'.time().'.'.$document->getClientOriginalExtension());
        }

        return $data;
    }

    public function forAdminEdit(UpdateUserRequest $request, User $user, string $name): array
    {
        $slug = Str::slug($name);
        $data = $this->photo($request, 'profile_photo_url', $slug, $user);
        $data['activities_doc_url'] = $this->documents($request, $user, $user->activities_doc_url, 'activities_docs', 'delete_activities_files', 'student-activities', 'act_'.$slug);

        return $data;
    }

    public function syncProfile(ProfileUpdateRequest $request, User $user): void
    {
        $user->fill($this->photo($request, 'profile_photo', Str::slug($user->name, '_'), $user));

        $activities = $this->documents($request, $user, $user->activities_doc_url, 'activities_files', 'delete_activities_files', 'student-activities', 'act_'.$user->id);
        $user->activities_doc_url = $activities ?: null;

        $certificates = $this->documents($request, $user, $user->certification_urls, 'certification_files', 'delete_certification_files', 'student-certificates', 'cert_'.$user->id);
        $user->expertise_certification_url = $certificates ? implode(';', $certificates) : null;
    }

    /**
     * On simultaneous removal and replacement the profile clears the model immediately.
     * Admin edits keep the old address until the controller applies all changes.
     */
    private function photo(Request $request, string $field, string $slug, ?User $user = null): array
    {
        $data = [];
        if ($user && $request->boolean('delete_'.$field)) {
            $user->deleteFileFromStorage($user->profile_photo_url);
            $data['profile_photo_url'] = null;
            if ($request instanceof ProfileUpdateRequest) {
                $user->profile_photo_url = null;
            }
        }

        if (! $user || $request->hasFile($field)) {
            $user?->deleteFileFromStorage($user->profile_photo_url);
            $photo = $request->file($field);
            if ($photo instanceof UploadedFile) {
                $data['profile_photo_url'] = $this->storage->storeImage($photo, 'profile-photos', $slug.'_'.time().'.'.$photo->getClientOriginalExtension());
            }
        }

        return $data;
    }

    /**
     * Admin edits remove one loose match per flag. The profile removes every strict match in stored order.
     */
    private function documents(Request $request, User $user, array $existing, string $field, string $deleteField, string $folder, string $prefix): array
    {
        $remove = (array) $request->input($deleteField, []);
        if ($request instanceof UpdateUserRequest) {
            foreach ($remove as $url) {
                if (($key = array_search($url, $existing)) !== false) {
                    $user->deleteFileFromStorage($url);
                    unset($existing[$key]);
                }
            }
        } else {
            foreach ($existing as $key => $url) {
                if (in_array($url, $remove, true)) {
                    $user->deleteFileFromStorage($url);
                    unset($existing[$key]);
                }
            }
        }

        $kept = array_values($existing);
        if ($request instanceof UpdateUserRequest && ! $request->hasFile($field)) {
            return $kept;
        }

        $files = $request->file($field, []);
        foreach (is_array($files) ? $files : [$files] as $file) {
            if ($file instanceof UploadedFile) {
                $kept[] = $this->storage->store($file, $folder, $prefix.'_'.time().'_'.Str::random(5).'.'.$file->getClientOriginalExtension());
            }
        }

        return $kept;
    }
}
