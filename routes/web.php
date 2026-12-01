<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminActionController;
use App\Http\Controllers\Admin\AdminContentController;
use App\Http\Controllers\Admin\AdminImpersonationController;
use App\Http\Controllers\Admin\SubscriptionPackageController;
use App\Http\Controllers\Admin\PackageRequestController;
use App\Http\Controllers\Admin\AdminRoleController;
use App\Http\Controllers\Admin\AdminManagementUserController;

Route::get('/auth/google/redirect', [\App\Http\Controllers\Auth\GoogleAuthController::class, 'redirect'])->middleware('throttle:auth');
Route::get('/auth/google/callback', [\App\Http\Controllers\Auth\GoogleAuthController::class, 'callback'])->middleware('throttle:auth');

Route::get('/auth/facebook/redirect', [\App\Http\Controllers\Auth\FacebookAuthController::class, 'redirect'])->middleware('throttle:auth');
Route::get('/auth/facebook/callback', [\App\Http\Controllers\Auth\FacebookAuthController::class, 'callback'])->middleware('throttle:auth');

Route::get('/', function () {
    return view('welcome');
});

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('login', [AdminAuthController::class, 'showLogin'])->name('login');
    Route::post('login', [AdminAuthController::class, 'login'])->middleware('throttle:10,1')->name('login.store');
    Route::post('logout', [AdminAuthController::class, 'logout'])->middleware('auth')->name('logout');
    Route::middleware(['auth', 'admin.web'])->group(function () {
        Route::get('/', [AdminDashboardController::class, 'overview'])->middleware('admin.permission:dashboard.view')->name('overview');
        Route::get('no-access', fn () => view('admin.no-access'))->name('no-access');
        Route::get('users', [AdminDashboardController::class, 'users'])->middleware('admin.permission:users.view')->name('users.index');
        Route::get('users/create', [AdminDashboardController::class, 'createUser'])->middleware('admin.permission:users.create')->name('users.create');
        Route::post('users', [AdminDashboardController::class, 'storeUser'])->middleware('admin.permission:users.create')->name('users.store');
        Route::get('users/{user}', [AdminDashboardController::class, 'user'])->middleware('admin.permission:users.view')->name('users.show');
        Route::get('users/{user}/edit', [AdminDashboardController::class, 'editUser'])->middleware('admin.permission:users.update')->name('users.edit');
        Route::put('users/{user}', [AdminDashboardController::class, 'updateUser'])->middleware('admin.permission:users.update')->name('users.update');
        Route::post('users/{user}/block', [AdminActionController::class, 'userBlock'])->middleware('admin.permission:users.change_status')->name('users.block');
        Route::post('users/{user}/unblock', [AdminActionController::class, 'userUnblock'])->middleware('admin.permission:users.change_status')->name('users.unblock');
        Route::delete('users/{user}', [AdminActionController::class, 'deleteUser'])->middleware('admin.permission:users.delete')->name('users.destroy');
        Route::get('players', [AdminDashboardController::class, 'players'])->middleware('admin.permission:players.view')->name('players.index');
        Route::get('players/{player}', [AdminDashboardController::class, 'player'])->middleware('admin.permission:players.view')->name('players.show');
        Route::get('players/{player}/edit', [AdminDashboardController::class, 'editPlayer'])->middleware('admin.permission:players.update')->name('players.edit');
        Route::put('players/{player}', [AdminDashboardController::class, 'updatePlayer'])->middleware('admin.permission:players.update')->name('players.update');
        Route::post('players/{player}/verify', [AdminActionController::class, 'verifyPlayer'])->middleware('admin.permission:players.verify')->name('players.verify');
        Route::post('players/{player}/unverify', [AdminActionController::class, 'unverifyPlayer'])->middleware('admin.permission:players.verify')->name('players.unverify');
        Route::post('players/{player}/block', [AdminActionController::class, 'playerBlock'])->middleware('admin.permission:players.change_status')->name('players.block');
        Route::post('players/{player}/unblock', [AdminActionController::class, 'playerUnblock'])->middleware('admin.permission:players.change_status')->name('players.unblock');
        Route::delete('players/{player}', [AdminActionController::class, 'deletePlayer'])->middleware('admin.permission:players.delete')->name('players.destroy');
        Route::get('organizers', [AdminDashboardController::class, 'organizers'])->middleware('admin.permission:organizers.view')->name('organizers.index');
        Route::get('organizers/{organizer}', [AdminDashboardController::class, 'organizer'])->middleware('admin.permission:organizers.view')->name('organizers.show');
        Route::post('organizers/{organizer}/assign-package', [AdminDashboardController::class, 'assignOrganizerPackage'])->middleware('admin.permission:subscriptions.assign')->name('organizers.assign-package');
        Route::get('organizers/{organizer}/edit', [AdminDashboardController::class, 'editOrganizer'])->middleware('admin.permission:organizers.update')->name('organizers.edit');
        Route::put('organizers/{organizer}', [AdminDashboardController::class, 'updateOrganizer'])->middleware('admin.permission:organizers.update')->name('organizers.update');
        Route::post('organizers/{organizer}/block', [AdminActionController::class, 'organizerBlock'])->middleware('admin.permission:organizers.change_status')->name('organizers.block');
        Route::post('organizers/{organizer}/unblock', [AdminActionController::class, 'organizerUnblock'])->middleware('admin.permission:organizers.change_status')->name('organizers.unblock');
        Route::delete('organizers/{organizer}', [AdminActionController::class, 'deleteOrganizer'])->middleware('admin.permission:organizers.delete')->name('organizers.destroy');
        // Impersonation remains a separate permission through all handoff stages.
        Route::post('organizers/{organizer}/impersonate', [AdminImpersonationController::class, 'begin'])->middleware('admin.permission:organizers.impersonate')->name('organizers.impersonate');
        Route::post('impersonation/exchange', [AdminImpersonationController::class, 'exchange'])->middleware('admin.permission:organizers.impersonate')->name('impersonation.exchange');
        Route::post('impersonations/{handoff}/revoke', [AdminImpersonationController::class, 'revoke'])->middleware('admin.permission:organizers.impersonate')->name('impersonations.revoke');
        Route::get('package-requests', [PackageRequestController::class, 'index'])->middleware('admin.permission:package_requests.view')->name('package-requests.index');
        Route::get('package-requests/{packageRequest}', [PackageRequestController::class, 'show'])->middleware('admin.permission:package_requests.view')->name('package-requests.show');
        Route::patch('package-requests/{packageRequest}/read', [PackageRequestController::class, 'read'])->middleware('admin.permission:package_requests.update')->name('package-requests.read');
        Route::post('package-requests/{packageRequest}/approve', [PackageRequestController::class, 'approve'])->middleware(['admin.permission:package_requests.update', 'admin.permission:subscriptions.assign'])->name('package-requests.approve');
        Route::post('package-requests/{packageRequest}/reject', [PackageRequestController::class, 'reject'])->middleware('admin.permission:package_requests.update')->name('package-requests.reject');
        Route::get('subscription-packages', [SubscriptionPackageController::class, 'index'])->middleware('admin.permission:subscription_packages.view')->name('subscription-packages.index');
        Route::get('subscription-packages/create', [SubscriptionPackageController::class, 'create'])->middleware('admin.permission:subscription_packages.create')->name('subscription-packages.create');
        Route::post('subscription-packages', [SubscriptionPackageController::class, 'store'])->middleware('admin.permission:subscription_packages.create')->name('subscription-packages.store');
        Route::get('subscription-packages/{package}/edit', [SubscriptionPackageController::class, 'edit'])->middleware('admin.permission:subscription_packages.update')->name('subscription-packages.edit');
        Route::put('subscription-packages/{package}', [SubscriptionPackageController::class, 'update'])->middleware('admin.permission:subscription_packages.update')->name('subscription-packages.update');
        Route::patch('subscription-packages/{package}/status', [SubscriptionPackageController::class, 'setStatus'])->middleware('admin.permission:subscription_packages.change_status')->name('subscription-packages.status');
        Route::delete('subscription-packages/{package}', [SubscriptionPackageController::class, 'destroy'])->middleware('admin.permission:subscription_packages.delete')->name('subscription-packages.destroy');
        Route::get('competitions', [AdminDashboardController::class, 'competitions'])->middleware('admin.permission:competitions.view')->name('competitions.index');
        Route::get('competitions/{competition}', [AdminDashboardController::class, 'competition'])->middleware('admin.permission:competitions.view')->name('competitions.show');
        Route::delete('competitions/{competition}', [AdminActionController::class, 'deleteCompetition'])->middleware('admin.permission:competitions.delete')->name('competitions.destroy');
        Route::get('content', [AdminDashboardController::class, 'content'])->middleware('admin.permission:content.view')->name('content.index');
        Route::get('content/articles/{article}', [AdminDashboardController::class, 'article'])->middleware('admin.permission:content.view')->name('content.articles.show');
        Route::post('content/articles/{article}/approve', [AdminContentController::class, 'approve'])->middleware('admin.permission:content.articles.moderate')->name('content.articles.approve');
        Route::post('content/articles/{article}/reject', [AdminContentController::class, 'reject'])->middleware('admin.permission:content.articles.moderate')->name('content.articles.reject');
        Route::patch('content/articles/{article}/featured', [AdminContentController::class, 'feature'])->middleware('admin.permission:content.articles.feature')->name('content.articles.featured');
        Route::delete('content/articles/{article}', [AdminActionController::class, 'deleteArticle'])->middleware('admin.permission:content.articles.delete')->name('content.articles.destroy');
        Route::post('content/categories', [AdminContentController::class, 'createCategory'])->middleware('admin.permission:content.categories.create')->name('categories.store');
        Route::patch('content/categories/{category}', [AdminContentController::class, 'updateCategory'])->middleware('admin.permission:content.categories.update')->name('categories.update');
        Route::delete('content/categories/{category}', [AdminActionController::class, 'deleteCategory'])->middleware('admin.permission:content.categories.delete')->name('categories.destroy');
        Route::delete('venues/{venue}', [AdminActionController::class, 'deleteVenue'])->middleware('admin.permission:venues.delete')->name('venues.destroy');

        Route::get('roles', [AdminRoleController::class, 'index'])->middleware('admin.permission:roles.view')->name('roles.index');
        Route::get('roles/create', [AdminRoleController::class, 'create'])->middleware(['admin.account', 'admin.permission:roles.create'])->name('roles.create');
        Route::post('roles', [AdminRoleController::class, 'store'])->middleware(['admin.account', 'admin.permission:roles.create'])->name('roles.store');
        Route::get('roles/{role}/edit', [AdminRoleController::class, 'edit'])->middleware(['admin.account', 'admin.permission:roles.update'])->name('roles.edit');
        Route::put('roles/{role}', [AdminRoleController::class, 'update'])->middleware(['admin.account', 'admin.permission:roles.update'])->name('roles.update');
        Route::delete('roles/{role}', [AdminRoleController::class, 'destroy'])->middleware(['admin.account', 'admin.permission:roles.delete'])->name('roles.destroy');
        Route::put('roles/staff/{user}', [AdminRoleController::class, 'assign'])->middleware(['admin.account', 'admin.permission:roles.assign'])->name('roles.assign');

        Route::middleware('admin.account')->prefix('management-users')->name('management-users.')->group(function () {
            Route::get('/', [AdminManagementUserController::class, 'index'])->name('index');
            Route::get('/create', [AdminManagementUserController::class, 'create'])->name('create');
            Route::post('/', [AdminManagementUserController::class, 'store'])->name('store');
            Route::get('/{user}/edit', [AdminManagementUserController::class, 'edit'])->name('edit');
            Route::put('/{user}', [AdminManagementUserController::class, 'update'])->name('update');
            Route::patch('/{user}/status', [AdminManagementUserController::class, 'setStatus'])->name('status');
        });
    });
});
