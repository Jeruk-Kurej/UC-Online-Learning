<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\User;
use App\Policies\Concerns\KeepsRefusalText;
use Illuminate\Auth\Access\Response;

class CompanyPolicy
{
    use KeepsRefusalText;

    // --- Abilities ---

    public function update(User $user, Company $company): Response
    {
        return $this->allowOnly($company->canBeManagedBy($user));
    }

    public function delete(User $user, Company $company): Response
    {
        return $this->allowOnly($company->canBeManagedBy($user));
    }

    public function manageAchievements(User $user, Company $company): Response
    {
        return $this->allowOnly($company->canBeManagedBy($user), 'Unauthorized.');
    }
}
