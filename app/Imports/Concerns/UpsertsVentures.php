<?php

namespace App\Imports\Concerns;

use App\Jobs\UploadImageToCloudinaryJob;
use App\Models\Business;
use App\Models\Company;
use App\Models\User;
use App\Support\ImportProgress;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * Shared write helpers for both importers: fill only empty columns on existing records, match businesses and work
 * profiles by trimmed case-insensitive name (skipping and reporting different names when the person already has one),
 * keep existing member positions, and only queue images that were just filled or still hold the same raw link.
 */
trait UpsertsVentures
{
    private function fillEmptyAttributes(Model $model, array $data): array
    {
        $updates = [];

        foreach ($data as $column => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $stored = $model->getRawOriginal($column);
            if ($stored === null || $stored === '') {
                $updates[$column] = $value;
            }
        }

        if ($updates !== []) {
            $model->update($updates);
        }

        return $updates;
    }

    private function upsertBusiness(User $user, string $name, array $data, array $createOnlyData): ?Business
    {
        return $this->upsertVenture(Business::class, 'business', $user, $name, $data, $createOnlyData);
    }

    private function upsertCompany(User $user, string $name, array $data, array $createOnlyData): ?Company
    {
        return $this->upsertVenture(Company::class, 'work profile', $user, $name, $data, $createOnlyData);
    }

    /**
     * Null when the person already has one under another name: that venture is left out and reported.
     *
     * @template TVenture of Business|Company
     *
     * @param  class-string<TVenture>  $model
     * @return TVenture|null
     */
    private function upsertVenture(string $model, string $label, User $user, string $name, array $data, array $createOnlyData): ?Model
    {
        $owned = $model::where('user_id', $user->id)->get();

        if ($owned->isEmpty()) {
            return $model::create(array_merge($data, $createOnlyData, ['user_id' => $user->id, 'name' => $name]));
        }

        $target = $this->normalizeVentureName($name);
        $match = $owned->first(fn (Model $venture) => $this->normalizeVentureName((string) $venture->getRawOriginal('name')) === $target);

        if (! $match) {
            $this->reportSkippedVenture(
                "Skipped {$label} \"{$name}\" for {$user->email}: person already has another {$label}",
                "Skipped {$label} for user #{$user->id}: person already has another {$label}"
            );

            return null;
        }

        $this->fillEmptyAttributes($match, $data);

        return $match;
    }

    private function attachMemberPosition(Business $business, User $user, ?string $position): void
    {
        $member = $business->members()->where('user_id', $user->id)->first();

        if (! $member) {
            $business->members()->attach($user->id, ['position' => $position]);

            return;
        }

        $stored = $member->pivot->getRawOriginal('position');
        if (($stored === null || $stored === '') && $position !== null && $position !== '') {
            $business->members()->updateExistingPivot($user->id, ['position' => $position]);
        }
    }

    /**
     * Only while the record still holds the link of the sheet: just filled, or left over from a failed upload.
     */
    private function queueImageUpload(Model $model, string $column, ?string $url, string $folder, ?string $identifier): void
    {
        if (! $url || str_contains($url, 'cloudinary.com') || $model->getRawOriginal($column) !== $url) {
            return;
        }

        UploadImageToCloudinaryJob::dispatch($model, $column, $url, $folder, $identifier);
    }

    private function normalizeVentureName(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    private function reportSkippedVenture(string $cardReason, string $logReason): void
    {
        Log::warning($this->skippedLogLine($logReason));

        if ($this->importId) {
            ImportProgress::addError($this->importId, $cardReason);
        }
    }
}
