<?php

namespace App\Providers;

use App\Models\Business;
use App\Models\Collab;
use App\Models\Company;
use App\Models\Message;
use App\Policies\BusinessPolicy;
use App\Policies\CollabPolicy;
use App\Policies\CompanyPolicy;
use App\Policies\MessagePolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        foreach (glob(app_path('Helpers').'/*.php') as $filename) {
            require_once $filename;
        }
    }

    public function boot(): void
    {
        // --- Policies ---
        Gate::policy(Business::class, BusinessPolicy::class);
        Gate::policy(Company::class, CompanyPolicy::class);
        Gate::policy(Collab::class, CollabPolicy::class);
        Gate::policy(Message::class, MessagePolicy::class);

        // --- Showcase rate limiter ---
        RateLimiter::for('showcase', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip() ?: '127.0.0.1');
        });

        // --- Background image upload rate limiter ---
        RateLimiter::for('image-uploads', function (object $job) {
            return Limit::perMinute(30);
        });

        // --- Navigation: the signed-in user and the unread inbox count for the bell ---
        View::composer('layouts.navigation', function ($view) {
            $view->with([
                'authUser' => auth()->user(),
                'unreadInboxCount' => auth()->check() && ! auth()->user()->isAdmin()
                    ? Message::where('recipient_id', auth()->id())->whereNull('read_at')->count()
                    : 0,
            ]);
        });
    }
}
