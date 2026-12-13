<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Users\SetUserVisibility;
use App\Http\Controllers\Concerns\QueuesImports;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\Business;
use App\Models\User;
use App\Services\UserUploads;
use App\Support\StudentStatus;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * Admin management of student and alumni accounts: list, create, edit, featuring, activation and import.
 */
class UserController extends Controller
{
    use QueuesImports;

    private const FILTER_KEYS = ['search', 'sort_name', 'sort_year', 'student_status', 'current_status', 'major', 'year_of_enrollment'];

    private const SORT_DIRECTIONS = ['asc', 'desc'];

    public function index(Request $request): View|Response
    {
        $filters = $this->textInputs($request, self::FILTER_KEYS);
        $users = $this->filteredUsers($request, $filters);
        $hasActiveFilters = $request->anyFilled(array_values(array_diff(self::FILTER_KEYS, ['current_status'])));

        if ($request->ajax()) {
            return $this->listPartial('users.partials.list', compact('users', 'hasActiveFilters'));
        }

        return view('users.index', [
            'filters' => $filters,
            'users' => $users,
            'hasActiveFilters' => $hasActiveFilters,
        ] + $this->listStats() + $this->filterOptions());
    }

    /**
     * Live stats counts as JSON for the counter refresh during import.
     */
    public function stats(): JsonResponse
    {
        return new JsonResponse($this->userStats());
    }

    public function create(): View
    {
        return $this->userForm();
    }

    public function store(StoreUserRequest $request, UserUploads $uploads): RedirectResponse
    {
        $userData = $request->profileData() + [
            'password' => Hash::make($request->validated('password')),
            'show_contact_details' => $request->boolean('show_contact_details'),
            'is_visible' => $request->boolean('is_visible', true),
            'email_verified_at' => now(),
        ];

        $userData += $uploads->forNewUser($request, $userData['name']);

        $newUser = User::create($userData);
        $this->assignBusinesses($request, $newUser);

        return redirect()
            ->route('users.index')
            ->with('success', "Success! The profile for '{$newUser->name}' has been created.");
    }

    public function edit(User $user): View
    {
        return $this->userForm($user);
    }

    public function update(UpdateUserRequest $request, User $user, UserUploads $uploads): RedirectResponse
    {
        $userData = $request->profileData();

        foreach (['is_visible', 'show_contact_details'] as $flag) {
            if ($request->has($flag)) {
                $userData[$flag] = $request->boolean($flag);
            }
        }

        if (! empty($request->validated('password'))) {
            $userData['password'] = Hash::make($request->validated('password'));
        }

        $userData += $uploads->forAdminEdit($request, $user, $userData['name']);

        $user->fill($userData);
        $user->save();

        $this->assignBusinesses($request, $user);

        return redirect()
            ->route('users.show', $user)
            ->with('success', "Success! The profile for '{$user->name}' has been updated.");
    }

    public function toggleFeatured(Request $request, User $user): RedirectResponse|JsonResponse
    {
        if (! $user->is_visible && ! $user->is_featured) {
            return $this->reply($request, 'Cannot feature an inactive user. Please activate the user first.', false);
        }

        $user->is_featured = ! $user->is_featured;
        $user->save();

        $status = $user->is_featured ? 'added to' : 'removed from';

        return $this->reply($request, "User '{$user->name}' has been {$status} featured list.", data: ['is_featured' => $user->is_featured]);
    }

    public function toggleStatus(Request $request, User $user, SetUserVisibility $setUserVisibility): RedirectResponse|JsonResponse
    {
        $setUserVisibility($user, ! $user->is_visible);

        $status = $user->is_visible ? 'activated' : 'deactivated';

        return $this->reply($request, "User '{$user->name}' has been {$status} successfully.", data: [
            'is_visible' => $user->is_visible,
            'is_featured' => $user->is_featured,
        ]);
    }

    public function import(Request $request): RedirectResponse|JsonResponse
    {
        $request->validate([
            'file' => 'required|mimes:xlsx,xls,csv,txt|max:10240',
        ]);

        // --- Large imports need more time and memory ---
        set_time_limit(300);
        ini_set('memory_limit', '512M');

        return $this->startImport($request, 'active_user_import_id', 'User import exception',
            queuedText: fn (string $format) => "Import started ({$format})! Format auto-detected.",
            queuedRedirect: fn (string $importId, string $format) => back()
                ->with('import_success', "Import started ({$format})! Format auto-detected. Please wait."),
            failedRedirect: fn (\Throwable $e) => redirect()
                ->route('users.index')
                ->with('error', 'Import failed: '.$e->getMessage()),
        );
    }

    // --- List, filters and statistics ---

    /**
     * @param  array<string, string>  $filters
     */
    private function filteredUsers(Request $request, array $filters): LengthAwarePaginator
    {
        $search = trim($filters['search']);
        $sortName = in_array($request->get('sort_name'), self::SORT_DIRECTIONS, true) ? $request->get('sort_name') : null;
        $sortYear = in_array($request->get('sort_year'), self::SORT_DIRECTIONS, true) ? $request->get('sort_year') : null;
        $studentStatus = in_array($request->get('student_status'), array_keys(StudentStatus::LABELS), true) ? $request->get('student_status') : null;

        return User::withCount('businesses')
            ->nonAdmins()
            ->when($search !== '', function (Builder $query) use ($search) {
                $query->where(function (Builder $inner) use ($search) {
                    $inner->where('name', 'LIKE', "%{$search}%")
                        ->orWhere('email', 'LIKE', "%{$search}%")
                        ->orWhere('nis', 'LIKE', "%{$search}%");
                });
            })
            ->when($studentStatus, fn (Builder $query) => $query->whereIn('student_status', StudentStatus::storedValues($studentStatus)))
            ->when($filters['current_status'], fn (Builder $query, string $career) => $query->career($career))
            ->when($filters['major'], fn (Builder $query, string $major) => $query->where('major', $major))
            ->when($filters['year_of_enrollment'], fn (Builder $query, string $year) => $query->where('year_of_enrollment', $year))
            ->when($sortName, fn (Builder $query) => $query->orderBy('name', $sortName))
            ->when($sortYear, fn (Builder $query) => $query->orderByEnrollmentYear($sortYear))
            ->newestFirst()
            ->paginate(10);
    }

    /**
     * @return array{availableMajors: Collection, availableEnrollmentYears: Collection}
     */
    private function filterOptions(): array
    {
        return [
            'availableMajors' => User::filledColumn('major')->distinct()->orderBy('major')->pluck('major'),
            'availableEnrollmentYears' => User::filledColumn('year_of_enrollment')->distinct()->orderByEnrollmentYear('DESC')->pluck('year_of_enrollment'),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function listStats(): array
    {
        $stats = $this->userStats();

        return [
            'totalUsers' => $stats['total'],
            'totalEntrepreneurs' => $stats['entrepreneurs'],
            'totalIntrapreneurs' => $stats['intrapreneurs'],
            'totalAlumni' => $stats['alumni'],
            'featuredUserCount' => $stats['featured'],
            'featuredIntrapreneurCount' => $stats['featured_intrapreneurs'],
            'featuredEntrepreneurCount' => $stats['featured_entrepreneurs'],
        ];
    }

    /**
     * Counts shown on the list page and answered by the stats endpoint (everyone except admins).
     *
     * @return array<string, int>
     */
    private function userStats(): array
    {
        $featured = $this->featuredUserCounts();

        return [
            'total' => User::nonAdmins()->count(),
            'entrepreneurs' => User::nonAdmins()->career(User::CAREER_ENTREPRENEUR)->count(),
            'intrapreneurs' => User::nonAdmins()->career(User::CAREER_INTRAPRENEUR)->count(),
            'alumni' => User::nonAdmins()->whereIn('student_status', StudentStatus::storedValues('alumni'))->count(),
            'featured' => $featured['total'],
            'featured_intrapreneurs' => $featured['intrapreneurs'],
            'featured_entrepreneurs' => $featured['entrepreneurs'],
        ];
    }

    /**
     * @return array{total: int, intrapreneurs: int, entrepreneurs: int}
     */
    private function featuredUserCounts(): array
    {
        $row = User::nonAdmins()
            ->where('is_featured', true)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN LOWER(current_status) = ? THEN 1 ELSE 0 END) as intrapreneurs', [User::CAREER_INTRAPRENEUR])
            ->selectRaw('SUM(CASE WHEN LOWER(current_status) = ? THEN 1 ELSE 0 END) as entrepreneurs', [User::CAREER_ENTREPRENEUR])
            ->first();

        return [
            'total' => (int) ($row?->total ?? 0),
            'intrapreneurs' => (int) ($row?->intrapreneurs ?? 0),
            'entrepreneurs' => (int) ($row?->entrepreneurs ?? 0),
        ];
    }

    // --- Form data and helpers ---

    private function userForm(?User $user = null): View
    {
        $availableBusinesses = Business::select(['id', 'name', 'user_id'])
            ->with('user:id,name')
            ->when($user, fn (Builder $query) => $query->where('user_id', '!=', $user->id))
            ->get();

        return view('users.form', [
            'userToEdit' => $user,
            'studentStatus' => StudentStatus::canonical($user?->student_status) ?? 'active',
            'availableBusinesses' => $availableBusinesses,
        ]);
    }

    /**
     * Give the businesses picked in the form to this user (it only adds, it never takes businesses away).
     */
    private function assignBusinesses(Request $request, User $user): void
    {
        $ownedBusinesses = (array) $request->input('owned_businesses');
        if (! empty($ownedBusinesses)) {
            Business::whereIn('id', $ownedBusinesses)
                ->update(['user_id' => $user->id]);
        }
    }
}
