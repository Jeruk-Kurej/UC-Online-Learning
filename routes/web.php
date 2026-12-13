<?php

use App\Http\Controllers\AboutController;
use App\Http\Controllers\Admin\BusinessController as AdminBusinessController;
use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\UcTestimonyController as AdminUcTestimonyController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\CollabController;
use App\Http\Controllers\CompanyAchievementController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\FeaturedController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RegencyController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\ShowcaseController;
use App\Http\Controllers\UcTestimonyController;
use App\Http\Controllers\UserProfileController;
use App\Http\Controllers\VentureDirectoryController;
use Illuminate\Support\Facades\Route;

// --- Public routes ---

Route::redirect('/featured', '/', 301)->name('featured');

Route::middleware(['throttle:showcase'])->group(function () {
    Route::get('/', [FeaturedController::class, 'index'])->name('home');
    Route::get('/about', AboutController::class)->name('about');
    Route::get('/business', [VentureDirectoryController::class, 'index'])->name('businesses.index');
});

// --- Member routes ---

Route::middleware(['auth'])->group(function () {
    // --- Profile and account ---
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::get('/my-testimony', [UcTestimonyController::class, 'my'])->name('uc-testimonies.my');
    Route::post('/uc-testimonies', [UcTestimonyController::class, 'store'])->name('uc-testimonies.store');
    Route::get('/api/regencies', [RegencyController::class, 'index'])->name('api.regencies');

    // --- Inbox and collabs ---
    Route::get('/inbox', [InboxController::class, 'index'])->name('inbox.index');
    Route::get('/inbox/{message}', [InboxController::class, 'show'])->name('inbox.show');
    Route::post('/collabs/{user}', [CollabController::class, 'store'])->name('collabs.store');
    Route::post('/collabs/{collab}/accept', [CollabController::class, 'accept'])->name('collabs.accept');
    Route::post('/collabs/{collab}/reject', [CollabController::class, 'reject'])->name('collabs.reject');
    Route::post('/collabs/{collab}/cancel', [CollabController::class, 'cancel'])->name('collabs.cancel');
    Route::post('/collabs/{collab}/end', [CollabController::class, 'end'])->name('collabs.end');

    // --- Businesses and offerings ---
    Route::get('/my-business', [BusinessController::class, 'my'])->name('businesses.my');
    Route::get('/business/create', [BusinessController::class, 'create'])->name('businesses.create');
    Route::post('/business', [BusinessController::class, 'store'])->name('businesses.store');
    Route::get('/business/{business}/edit', [BusinessController::class, 'edit'])->name('businesses.edit');
    Route::put('/business/{business}', [BusinessController::class, 'update'])->name('businesses.update');
    Route::delete('/business/{business}', [BusinessController::class, 'destroy'])->name('businesses.destroy');
    Route::resource('business.products', ProductController::class)->parameters(['business' => 'business'])->names('businesses.products')->except(['index', 'show']);
    Route::resource('business.services', ServiceController::class)->parameters(['business' => 'business'])->names('businesses.services')->except(['index', 'show']);

    // --- Work profiles and achievements ---
    Route::get('/intrapreneurs/create', [CompanyController::class, 'create'])->name('intrapreneurs.create');
    Route::post('/intrapreneurs', [CompanyController::class, 'store'])->name('intrapreneurs.store');
    Route::get('/intrapreneurs/{company}/edit', [CompanyController::class, 'edit'])->name('intrapreneurs.edit');
    Route::put('/intrapreneurs/{company}', [CompanyController::class, 'update'])->name('intrapreneurs.update');
    Route::delete('/intrapreneurs/{company}', [CompanyController::class, 'destroy'])->name('intrapreneurs.destroy');
    Route::get('/intrapreneurs/{company}/achievements/create', [CompanyAchievementController::class, 'create'])->name('intrapreneurs.create_achievement');
    Route::post('/intrapreneurs/{company}/achievements', [CompanyAchievementController::class, 'store'])->name('intrapreneurs.add_achievement');
    Route::delete('/intrapreneurs/{company}/achievements', [CompanyAchievementController::class, 'destroy'])->name('intrapreneurs.delete_achievement');
});

// --- Admin routes ---

Route::middleware(['auth', 'admin'])->group(function () {
    // --- Import progress (kept without /admin prefix; /check must stay above /{sessionId}) ---
    Route::get('/import-progress/check', [ImportController::class, 'checkActive'])->name('import.check');
    Route::get('/import-progress/{sessionId}', [ImportController::class, 'progress'])->name('import.progress');
    Route::post('/clear-active-import', [ImportController::class, 'clearActive'])->name('import.clear');

    Route::prefix('admin')->group(function () {
        // --- Users ---
        Route::get('/users/stats', [AdminUserController::class, 'stats'])->name('users.stats');
        Route::post('/users/import', [AdminUserController::class, 'import'])->name('users.import');
        Route::resource('users', AdminUserController::class)->except(['show', 'destroy']);
        Route::post('/users/{user}/toggle-featured', [AdminUserController::class, 'toggleFeatured'])->name('users.toggle-featured');
        Route::post('/users/{user}/toggle-status', [AdminUserController::class, 'toggleStatus'])->name('users.toggle-status');

        // --- Businesses and work profiles ---
        Route::get('/business', [AdminBusinessController::class, 'index'])->name('businesses.admin');
        Route::post('/business/import', [AdminBusinessController::class, 'import'])->name('businesses.import');
        Route::post('/business/{business}/status', [AdminBusinessController::class, 'updateStatus'])->name('businesses.update-status');
        Route::post('/business/{business}/toggle-featured', [AdminBusinessController::class, 'toggleFeatured'])->name('businesses.toggle-featured');
        Route::post('/intrapreneurs/{company}/status', [AdminBusinessController::class, 'updateCompanyStatus'])->name('intrapreneurs.update-status');

        // --- Testimonies ---
        Route::get('/testimonies', [AdminUcTestimonyController::class, 'adminIndex'])->name('uc-testimonies.admin');
        Route::post('/testimonies/{user:id}/toggle-featured', [AdminUcTestimonyController::class, 'toggleFeatured'])->name('uc-testimonies.toggle-featured');

        // --- Pages ---
        Route::get('/pages/{page:slug}/edit', [PageController::class, 'edit'])->name('pages.edit');
        Route::put('/pages/{page:slug}', [PageController::class, 'update'])->name('pages.update');
    });
});

// --- Authentication routes ---

require __DIR__.'/auth.php';

// --- Public parameterized routes (after fixed paths so /business/create and auth pages win; /{user} must stay last) ---

Route::middleware(['throttle:showcase'])->group(function () {
    // --- Venture showcase resolver, followed by same-URI routes kept only for route() URL generation ---
    Route::get('/business/{slug}', [ShowcaseController::class, 'resolveShowcase'])->name('showcase.resolve');
    Route::get('/business/{company}', [CompanyController::class, 'show'])->name('intrapreneurs.show');
    Route::get('/business/{business}', [BusinessController::class, 'show'])->name('businesses.show');

    // --- Catch-all user profile route: must stay last ---
    Route::get('/{user}', [UserProfileController::class, 'show'])->name('users.show');
});
