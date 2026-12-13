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

    /**
     * @return array{business: Business, filled: array, created: bool}|null
     */
    private function upsertBusiness(User $user, string $name, array $data, array $createOnlyData = []): ?array
    {
        $owned = Business::where('user_id', $user->id)->get();
        $target = $this->normalizeVentureName($name);
        $match = $owned->first(fn (Business $b) => $this->normalizeVentureName((string) $b->getRawOriginal('name')) === $target);

        if ($match) {
            return [
                'business' => $match,
                'filled' => $this->fillEmptyAttributes($match, $data),
                'created' => false,
            ];
        }

        if ($owned->isNotEmpty()) {
            $this->reportSkippedVenture(
                "Skipped business \"{$name}\" for {$user->email}: person already owns another business",
                "Skipped business for user #{$user->id}: person already owns another business"
            );

            return null;
        }

        $business = Business::create(array_merge($data, $createOnlyData, ['user_id' => $user->id, 'name' => $name]));

        return ['business' => $business, 'filled' => [], 'created' => true];
    }

    /**
     * @return array{company: Company, filled: array, created: bool}|null
     */
    private function upsertCompany(User $user, string $name, array $data, array $createOnlyData = []): ?array
    {
        $owned = Company::where('user_id', $user->id)->get();
        $target = $this->normalizeVentureName($name);
        $match = $owned->first(fn (Company $c) => $this->normalizeVentureName((string) $c->getRawOriginal('name')) === $target);

        if ($match) {
            return [
                'company' => $match,
                'filled' => $this->fillEmptyAttributes($match, $data),
                'created' => false,
            ];
        }

        if ($owned->isNotEmpty()) {
            $this->reportSkippedVenture(
                "Skipped work profile \"{$name}\" for {$user->email}: person already has another work profile",
                "Skipped work profile for user #{$user->id}: person already has another work profile"
            );

            return null;
        }

        $company = Company::create(array_merge($data, $createOnlyData, ['user_id' => $user->id, 'name' => $name]));

        return ['company' => $company, 'filled' => [], 'created' => true];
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

    private function queueImageUpload(Model $model, string $column, ?string $url, string $folder, ?string $identifier, bool $justFilled = false): void
    {
        if (! $url || str_contains($url, 'cloudinary.com') || str_starts_with($url, '/storage/') || str_starts_with($url, 'storage/')) {
            return;
        }

        if (! $justFilled && $model->getRawOriginal($column) !== $url) {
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
