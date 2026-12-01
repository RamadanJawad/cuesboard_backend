<?php

namespace App\Providers;

use App\Http\Middleware\ApiRequestLogger;
use App\Mixins\ResponseMixins;
use App\Models\Competition\Competition;
use App\Models\Challenge;
use App\Models\User;
use App\Policies\Competition\CompetitionPolicy;
use App\Policies\ChallengePolicy;
use App\Support\AdminPermissionCatalog;
use App\Repositories\Contracts\DashboardRepositoryInterface;
use App\Repositories\Contracts\ProjectRepositoryInterface;
use App\Repositories\Contracts\TaskRepositoryInterface;
use App\Repositories\Eloquent\DashboardRepository;
use App\Repositories\Eloquent\ProjectRepository;
use App\Repositories\Eloquent\TaskRepository;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Event;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {

    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(RequestHandled::class, function (RequestHandled $event): void {
            app(ApiRequestLogger::class)
                ->logCompleted($event->request, $event->response);
        });

        Gate::policy(Competition::class, CompetitionPolicy::class);
        Gate::policy(Challenge::class, ChallengePolicy::class);
        foreach (array_keys(AdminPermissionCatalog::all()) as $permission) {
            Gate::define($permission, fn (User $user): bool => $user->hasAdminPermission($permission));
        }
        Response::mixin(new ResponseMixins());
        RateLimiter::for('auth', function (Request $request) {
            $route = $request->route()?->uri();
            $limits = [Limit::perMinute(5)->by('ip|'.$request->ip().'|'.$route)];
            $identity = $request->user()?->getAuthIdentifier() ?? $request->input('email');
            if (is_string($identity) || is_int($identity)) {
                $limits[] = Limit::perMinute(5)->by('account|'.hash('sha256', mb_strtolower((string) $identity)).'|'.$route);
            }
            return $limits;
        });
        RateLimiter::for('shared-scoring-read', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('shared-scoring-submit', fn (Request $request) => Limit::perMinute(15)->by($request->ip()));
    }
}
