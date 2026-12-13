<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Company;
use Illuminate\View\View;

class ShowcaseController extends Controller
{
    /**
     * Both venture types share /business/{slug}. A business takes precedence if the slugs collide.
     */
    public function resolveShowcase(string $slug): View
    {
        $business = Business::where('slug', $slug)->first();
        if ($business) {
            return app(BusinessController::class)->show($business);
        }

        $company = Company::where('slug', $slug)->first();
        if ($company) {
            return app(CompanyController::class)->show($company);
        }

        abort(404);
    }
}
