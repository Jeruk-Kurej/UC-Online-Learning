<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Category;
use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class VentureDirectoryController extends Controller
{
    public function index(Request $request): View|Response
    {
        $viewType = $this->textInput($request, 'view', 'entrepreneur');

        $businesses = $this->directoryQuery($request, $viewType)->newestFirst()->paginate(6)->withQueryString();

        if ($request->ajax()) {
            Category::attachTo($businesses->getCollection());

            return $this->listPartial('businesses.partials.list', compact('businesses', 'viewType'));
        }

        $categories = Category::all();
        Category::attachTo($businesses->getCollection(), $categories);
        $locations = $this->directoryLocations($viewType);

        return view('businesses.index', [
            'businesses' => $businesses,
            'categories' => $categories,
            'viewType' => $viewType,
            'availableProvinces' => $this->uniqueNames($locations->pluck('province'))->sort(),
            'directoryState' => $this->directoryState($request, $viewType, $locations),
            'filters' => $this->textInputs($request, ['search', 'category']),
        ]);
    }

    // --- Directory list: visible ventures of the chosen type, narrowed by the search box and the filters ---

    private function directoryQuery(Request $request, string $viewType): Builder
    {
        $query = $viewType === 'intrapreneur'
            ? Company::visible()->with(['user'])
            : Business::visible()->with(['user', 'members', 'products'])->entrepreneur();

        if ($search = $this->textInput($request, 'search')) {
            $query->where(fn (Builder $matches) => $this->searchDirectory($matches, $search, $viewType));
        }
        if ($category = $this->textInput($request, 'category')) {
            $query->where('category_id', $category);
        }
        if ($city = $this->textInput($request, 'city')) {
            $query->where('city', 'LIKE', "%{$city}%");
        }
        if ($province = $this->textInput($request, 'province')) {
            $query->where('province', 'LIKE', "%{$province}%");
        }

        return $query;
    }

    /**
     * The name or the person's name, then the text columns of the venture type.
     */
    private function searchDirectory(Builder $query, $search, string $viewType): void
    {
        $query->where('name', 'LIKE', "%{$search}%")
            ->orWhereHas('user', fn (Builder $users) => $users->where('name', 'LIKE', "%{$search}%"));

        $columns = $viewType === 'entrepreneur'
            ? ['description', 'city', 'province']
            : ['job_description', 'position', 'achievement', 'city', 'province'];

        foreach ($columns as $column) {
            $query->orWhere($column, 'LIKE', "%{$search}%");
        }
    }

    // --- Directory filters: one query for every distinct (province, city) of the visible ventures; names compare as MySQL did (case and trailing spaces ignored, the first spelling kept) ---

    private function directoryLocations(string $viewType): Collection
    {
        $query = $viewType === 'intrapreneur' ? Company::visible() : Business::visible();

        return $query->where(fn (Builder $located) => $located->whereNotNull('province')->orWhereNotNull('city'))
            ->select('province', 'city')
            ->distinct()
            ->toBase()
            ->get();
    }

    private function uniqueNames(Collection $names): Collection
    {
        return $names->filter(fn ($name) => $name !== null)->unique(fn (string $name) => self::sameName($name));
    }

    private static function sameName(?string $name): string
    {
        return mb_strtolower(rtrim((string) $name));
    }

    /**
     * Initial state of the directory's Alpine component (tabs, province → city dropdown).
     */
    private function directoryState(Request $request, string $viewType, Collection $locations): array
    {
        $selectedProvince = $this->textInput($request, 'province');
        $cityRows = $selectedProvince
            ? $locations->filter(fn ($row) => self::sameName($row->province) === self::sameName($selectedProvince))
            : $locations;

        return [
            'viewType' => $viewType,
            'isPending' => $this->textInput($request, 'status') === Business::APPROVAL_PENDING,
            'provinceCityMap' => $locations
                ->filter(fn ($row) => $row->province !== null && $row->city !== null)
                ->groupBy('province')
                ->map(fn ($items) => $items->pluck('city')->sort()->values())
                ->toArray(),
            'selectedProvince' => (string) $selectedProvince,
            'selectedCity' => $this->textInput($request, 'city'),
            'availableCities' => $this->uniqueNames($cityRows->pluck('city'))->sort()->values(),
        ];
    }
}
