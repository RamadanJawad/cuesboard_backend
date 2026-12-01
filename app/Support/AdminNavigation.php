<?php

namespace App\Support;

use App\Models\Competition\Competition;
use App\Models\Organizer\Organizer;
use App\Models\Player\Player;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

class AdminNavigation
{
    public static function landingUrl(User $user): string
    {
        foreach ([
            ['admin.overview', 'dashboard.view'],
            ['admin.users.index', 'users.view'],
            ['admin.players.index', 'players.view'],
            ['admin.organizers.index', 'organizers.view'],
            ['admin.competitions.index', 'competitions.view'],
            ['admin.subscription-packages.index', 'subscription_packages.view'],
            ['admin.package-requests.index', 'package_requests.view'],
            ['admin.content.index', 'content.view'],
            ['admin.roles.index', 'roles.view'],
        ] as [$route, $permission]) {
            if ($user->can($permission)) {
                return route($route);
            }
        }

        return route('admin.no-access');
    }

    public static function intendedLandingUrl(Request $request, User $user): string
    {
        $candidate = $request->session()->pull('url.intended');
        if (is_string($candidate)) {
            $parts = parse_url($candidate);
            $path = parse_url($candidate, PHP_URL_PATH) ?: '';
            if (is_array($parts)
                && (! isset($parts['host']) || strtolower($parts['host']) === strtolower($request->getHost()))
                && str_starts_with($path, '/admin/') && ! str_contains(rawurldecode($path), '..')) {
                try {
                    $matched = Route::getRoutes()->match(Request::create($path, 'GET'));
                    if (str_starts_with((string) $matched->getName(), 'admin.') && self::routeCanVisit($matched, $user)) {
                        return $candidate;
                    }
                } catch (\Throwable) {
                    // Fall through to an authorized page.
                }
            }
        }

        return self::landingUrl($user);
    }

    public static function backUrl(Request $request): ?string
    {
        $name = $request->route()?->getName();
        $fallback = self::fallback($name);
        if (! $fallback) {
            return null;
        }

        $returnTo = self::safeReturnTo($request, null, $name);

        return $returnTo ?? $fallback;
    }

    public static function breadcrumbs(Request $request): array
    {
        $route = $request->route();
        if (! $route || ! str_starts_with((string) $route->getName(), 'admin.')) {
            return [];
        }

        return self::crumbsForRoute(
            $route->getName(),
            $route->parameters(),
            $request->query('return_to'),
            0
        );
    }

    public static function safeReturnTo(Request $request, ?string $candidate = null, ?string $currentRoute = null): ?string
    {
        $candidate ??= $request->query('return_to');
        if (! is_string($candidate) || $candidate === '' || str_contains($candidate, "\\") || str_contains($candidate, "\0")) {
            return null;
        }

        $parts = parse_url($candidate);
        if ($parts === false) {
            return null;
        }

        if (isset($parts['host']) && strtolower($parts['host']) !== strtolower($request->getHost())) {
            return null;
        }
        if (isset($parts['scheme']) && ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }

        $path = $parts['path'] ?? '';
        if (! str_starts_with($path, '/admin/') || str_contains(rawurldecode($path), '..') || str_starts_with($path, '//')) {
            return null;
        }

        try {
            $matched = Route::getRoutes()->match(Request::create($path, 'GET'));
        } catch (\Throwable) {
            return null;
        }

        $destination = $matched->getName();
        if (! $destination || ! str_starts_with($destination, 'admin.') || ! self::routeCanVisit($matched, $request->user()) || ! self::isExpectedParent($currentRoute ?? $request->route()?->getName(), $destination, $matched->parameters(), $request)) {
            return null;
        }

        return $path.(isset($parts['query']) && $parts['query'] !== '' ? '?'.$parts['query'] : '');
    }

    public static function parentContext(Request $request): ?string
    {
        $routeName = match ($request->route()?->getName()) {
            'admin.users.update' => 'admin.users.edit',
            'admin.players.update' => 'admin.players.edit',
            'admin.organizers.update' => 'admin.organizers.edit',
            default => $request->route()?->getName(),
        };
        $target = self::safeReturnTo($request, $request->input('return_to'), $routeName);
        if (! $target) {
            return null;
        }
        $parts = parse_url($target);
        parse_str($parts['query'] ?? '', $query);
        if (! isset($query['return_to']) || ! is_string($query['return_to'])) {
            return null;
        }

        try {
            $route = Route::getRoutes()->match(Request::create($parts['path'] ?? '', 'GET'));
        } catch (\Throwable) {
            return null;
        }

        return self::safeReturnTo($request, $query['return_to'], $route->getName());
    }

    private static function isExpectedParent(?string $current, string $destination, array $destinationParams, Request $request): bool
    {
        $sameId = static fn (string $key): bool => (string) ($destinationParams[$key] ?? '') === (string) ($request->route($key)?->getRouteKey() ?? $request->route($key) ?? '');

        return match ($current) {
            'admin.users.destroy' => $destination === 'admin.users.index',
            'admin.players.destroy' => $destination === 'admin.players.index',
            'admin.organizers.destroy' => $destination === 'admin.organizers.index',
            'admin.competitions.destroy' => $destination === 'admin.competitions.index',
            'admin.content.articles.destroy' => $destination === 'admin.content.index',
            'admin.users.show' => $destination === 'admin.users.index'
                || ($destination === 'admin.players.show' && self::playerPageBelongsToCurrentUser($request, $destinationParams))
                || ($destination === 'admin.organizers.show' && self::organizerPageBelongsToCurrentUser($request, $destinationParams)),
            'admin.users.create' => $destination === 'admin.users.index'
                || ($request->input('profile_type', $request->query('profile_type')) === 'player' && $destination === 'admin.players.index')
                || ($request->input('profile_type', $request->query('profile_type')) === 'organizer' && $destination === 'admin.organizers.index'),
            'admin.users.edit' => ($destination === 'admin.users.show' && $sameId('user'))
                || ($destination === 'admin.players.show' && self::playerPageBelongsToCurrentUser($request, $destinationParams)),
            'admin.users.update' => ($destination === 'admin.users.show' && $sameId('user'))
                || ($destination === 'admin.players.show' && self::playerPageBelongsToCurrentUser($request, $destinationParams)),
            'admin.players.show' => $destination === 'admin.players.index'
                || ($destination === 'admin.users.show' && self::playerBelongsToUser($request, $destinationParams))
                || ($destination === 'admin.organizers.show' && self::linkedPlayerOrganizer($request, $destinationParams)),
            'admin.players.edit' => $destination === 'admin.players.show' && $sameId('player'),
            'admin.players.update' => $destination === 'admin.players.show' && $sameId('player'),
            'admin.organizers.show' => $destination === 'admin.organizers.index'
                || ($destination === 'admin.users.show' && self::organizerBelongsToUser($request, $destinationParams))
                || ($destination === 'admin.players.show' && self::linkedPlayerOrganizer($request, $destinationParams)),
            'admin.organizers.assign-package' => $destination === 'admin.organizers.show' && $sameId('organizer'),
            'admin.organizers.edit' => $destination === 'admin.organizers.show' && $sameId('organizer'),
            'admin.organizers.update' => $destination === 'admin.organizers.show' && $sameId('organizer'),
            'admin.competitions.show' => $destination === 'admin.competitions.index'
                || ($destination === 'admin.organizers.show' && self::competitionBelongsToOrganizer($request, $destinationParams)),
            'admin.content.articles.show' => $destination === 'admin.content.index',
            'admin.subscription-packages.create', 'admin.subscription-packages.edit' => $destination === 'admin.subscription-packages.index',
            default => false,
        };
    }

    private static function playerBelongsToUser(Request $request, array $params): bool
    {
        $player = $request->route('player');
        $userId = $player instanceof Player ? $player->user_id : Player::query()->whereKey($player)->value('user_id');

        return (string) $userId !== '' && (string) $userId === (string) ($params['user'] ?? '');
    }

    private static function organizerBelongsToUser(Request $request, array $params): bool
    {
        $organizer = $request->route('organizer');
        $userId = $organizer instanceof Organizer ? $organizer->user_id : Organizer::query()->whereKey($organizer)->value('user_id');

        return (string) $userId !== '' && (string) $userId === (string) ($params['user'] ?? '');
    }

    private static function playerPageBelongsToCurrentUser(Request $request, array $params): bool
    {
        $user = $request->route('user');
        $userId = $user instanceof User ? $user->id : $user;
        $playerKey = $params['player'] ?? null;
        if (! is_numeric($userId) || ! is_numeric($playerKey)) {
            return false;
        }
        $playerUserId = Player::query()->whereKey($playerKey)->value('user_id');

        return $playerUserId !== null && (string) $userId === (string) $playerUserId;
    }

    private static function organizerPageBelongsToCurrentUser(Request $request, array $params): bool
    {
        $user = $request->route('user');
        $userId = $user instanceof User ? $user->id : $user;
        $organizerKey = $params['organizer'] ?? null;
        if (! is_numeric($userId) || ! is_numeric($organizerKey)) {
            return false;
        }
        $organizerUserId = Organizer::query()->whereKey($organizerKey)->value('user_id');

        return $organizerUserId !== null && (string) $userId === (string) $organizerUserId;
    }

    private static function linkedPlayerOrganizer(Request $request, array $destinationParams): bool
    {
        if ($request->route()?->getName() === 'admin.players.show') {
            $player = $request->route('player');
            $playerUserId = $player instanceof Player ? $player->user_id : Player::query()->whereKey($player)->value('user_id');
            $organizerUserId = Organizer::query()->whereKey($destinationParams['organizer'] ?? null)->value('user_id');
            return $playerUserId !== null && (string) $playerUserId === (string) $organizerUserId;
        }
        $organizer = $request->route('organizer');
        $organizerUserId = $organizer instanceof Organizer ? $organizer->user_id : Organizer::query()->whereKey($organizer)->value('user_id');
        $playerUserId = Player::query()->whereKey($destinationParams['player'] ?? null)->value('user_id');

        return $organizerUserId !== null && (string) $organizerUserId === (string) $playerUserId;
    }

    private static function competitionBelongsToOrganizer(Request $request, array $params): bool
    {
        $competition = $request->route('competition');
        $organizerId = $competition instanceof Competition ? $competition->organizer_id : Competition::query()->whereKey($competition)->value('organizer_id');

        return (string) $organizerId !== '' && (string) $organizerId === (string) ($params['organizer'] ?? '');
    }

    private static function fallback(?string $name): ?string
    {
        return match (true) {
            $name === 'admin.users.show' => route('admin.users.index'),
            $name === 'admin.users.edit' => route('admin.users.show', request()->route('user')),
            $name === 'admin.users.create' => match (request()->query('profile_type')) {
                'player' => route('admin.players.index'),
                'organizer' => route('admin.organizers.index'),
                default => route('admin.users.index'),
            },
            $name === 'admin.players.show' => route('admin.players.index'),
            $name === 'admin.players.edit' => route('admin.players.show', request()->route('player')),
            $name === 'admin.organizers.show' => route('admin.organizers.index'),
            $name === 'admin.organizers.edit' => route('admin.organizers.show', request()->route('organizer')),
            $name === 'admin.competitions.show' => route('admin.competitions.index'),
            $name === 'admin.content.articles.show' => route('admin.content.index'),
            $name === 'admin.subscription-packages.create', $name === 'admin.subscription-packages.edit' => route('admin.subscription-packages.index'),
            default => null,
        };
    }

    private static function crumbsForRoute(string $name, array $params, ?string $returnTo, int $depth): array
    {
        if ($depth > 8) {
            return [['label' => 'Admin', 'url' => route('admin.overview')]];
        }

        $parent = self::safeReturnTo(request(), $returnTo, $name);
        $parentCrumbs = $parent ? self::crumbsForUrl($parent, $depth + 1) : [];
        if ($parentCrumbs && $parent && self::urlCanVisit($parent)) {
            $parentCrumbs[array_key_last($parentCrumbs)]['url'] = $parent;
        }
        $admin = self::crumb('Admin', 'admin.overview');
        $users = self::crumb('All Users', 'admin.users.index');
        $players = self::crumb('Players', 'admin.players.index');
        $organizers = self::crumb('Organizers', 'admin.organizers.index');
        $competitions = self::crumb('Competitions', 'admin.competitions.index');
        $packages = self::crumb('Subscription Packages', 'admin.subscription-packages.index');
        $content = self::crumb('Content Management', 'admin.content.index');

        if (in_array($name, ['admin.users.index', 'admin.players.index', 'admin.organizers.index', 'admin.competitions.index', 'admin.content.index', 'admin.subscription-packages.index', 'admin.package-requests.index'], true)) {
            $labels = [
                'admin.users.index' => 'All Users', 'admin.players.index' => 'Players', 'admin.organizers.index' => 'Organizers',
                'admin.competitions.index' => 'Competitions', 'admin.content.index' => 'Content Management',
                'admin.subscription-packages.index' => 'Subscription Packages', 'admin.package-requests.index' => 'Package Requests',
            ];

            return [$admin, ['label' => $labels[$name], 'url' => route($name), 'current' => true]];
        }
        if ($name === 'admin.overview') {
            return [$admin, ['label' => 'Overview', 'current' => true]];
        }
        if ($name === 'admin.users.show') {
            return [...($parentCrumbs ?: [$admin, $users]), ['label' => self::namedModelLabel('User Details', User::class, $params['user'] ?? null), 'current' => true]];
        }
        if ($name === 'admin.users.edit') {
            return [...($parentCrumbs ?: [$admin, $users, ['label' => self::namedModelLabel('User Details', User::class, $params['user'] ?? null), 'url' => route('admin.users.show', $params['user'])]]), ['label' => 'Edit User', 'current' => true]];
        }
        if ($name === 'admin.users.create') {
            $createLabel = match (request()->query('profile_type')) {
                'player' => 'Create Player Account',
                'organizer' => 'Create Organizer Account',
                default => 'Create Account',
            };

            return [...($parentCrumbs ?: [$admin, $users]), ['label' => $createLabel, 'current' => true]];
        }
        if ($name === 'admin.players.show') {
            $base = $parentCrumbs ?: [$admin, $players];
            return [...$base, ['label' => self::namedModelLabel('Player Profile', Player::class, $params['player'] ?? null), 'current' => true]];
        }
        if ($name === 'admin.players.edit') {
            $base = $parentCrumbs ?: [$admin, $players, ['label' => self::namedModelLabel('Player Profile', Player::class, $params['player'] ?? null), 'url' => route('admin.players.show', $params['player'])]];
            return [...$base, ['label' => 'Edit Player', 'current' => true]];
        }
        if ($name === 'admin.organizers.show') {
            $base = $parentCrumbs ?: [$admin, $organizers];
            return [...$base, ['label' => self::namedModelLabel('Organizer Profile', Organizer::class, $params['organizer'] ?? null), 'current' => true]];
        }
        if ($name === 'admin.organizers.edit') {
            $base = $parentCrumbs ?: [$admin, $organizers, ['label' => self::namedModelLabel('Organizer Profile', Organizer::class, $params['organizer'] ?? null), 'url' => route('admin.organizers.show', $params['organizer'])]];
            return [...$base, ['label' => 'Edit Organizer', 'current' => true]];
        }
        if ($name === 'admin.competitions.show') {
            $base = $parentCrumbs ?: [$admin, $competitions];
            return [...$base, ['label' => self::modelLabel(Competition::class, $params['competition'] ?? null, 'Competition details'), 'current' => true]];
        }
        if ($name === 'admin.content.articles.show') {
            return [$admin, $content, ['label' => self::modelLabel(\App\Models\Article\Article::class, $params['article'] ?? null, 'Article details'), 'current' => true]];
        }
        if ($name === 'admin.package-requests.show') {
            return [$admin, self::crumb('Package Requests', 'admin.package-requests.index'), ['label' => 'Request details', 'current' => true]];
        }
        if (str_starts_with($name, 'admin.subscription-packages.')) {
            $label = $name === 'admin.subscription-packages.create' ? 'Add Package' : 'Edit Package';
            return [$admin, $packages, ['label' => $label, 'current' => true]];
        }

        return [$admin, ['label' => 'Admin', 'current' => true]];
    }

    private static function crumbsForUrl(string $url, int $depth): array
    {
        $parts = parse_url($url);
        $path = $parts['path'] ?? '';
        try {
            $route = Route::getRoutes()->match(Request::create($path, 'GET'));
        } catch (\Throwable) {
            return [];
        }
        if (! str_starts_with((string) $route->getName(), 'admin.')) {
            return [];
        }
        parse_str($parts['query'] ?? '', $query);

        return self::crumbsForRoute($route->getName(), $route->parameters(), $query['return_to'] ?? null, $depth + 1);
    }

    private static function crumb(string $label, string $routeName): array
    {
        $route = Route::getRoutes()->getByName($routeName);
        return ['label' => $label, 'url' => $route && self::routeCanVisit($route, request()->user()) ? route($routeName) : null];
    }

    private static function urlCanVisit(string $url): bool
    {
        try {
            $path = parse_url($url, PHP_URL_PATH) ?: '';
            $route = Route::getRoutes()->match(Request::create($path, 'GET'));
            return self::routeCanVisit($route, request()->user());
        } catch (\Throwable) {
            return false;
        }
    }

    private static function routeCanVisit(\Illuminate\Routing\Route $route, ?User $user): bool
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (str_contains($middleware, class_basename(\App\Http\Middleware\EnsureAdminAccount::class))) {
                if ($user?->type !== 'admin' || $user?->status !== 'ACTIVE') return false;
            }
            $prefix = class_basename(\App\Http\Middleware\EnsureAdminPermission::class).':';
            $at = strpos($middleware, $prefix);
            if ($at !== false) {
                $permission = substr($middleware, $at + strlen($prefix));
                if (! ($user?->can($permission) ?? false)) return false;
            }
        }
        return true;
    }

    private static function modelLabel(string $model, mixed $key, string $fallback): string
    {
        if ($key instanceof $model) {
            $label = $key->name ?? $key->full_name ?? $key->title;

            return is_string($label) && $label !== '' ? $label : $fallback;
        }
        if (! is_numeric($key) || ! class_exists($model)) {
            return $fallback;
        }
        $instance = $model::query()->select(['id', ...match ($model) {
            User::class => ['name'], Player::class => ['full_name'], Organizer::class => ['name'], Competition::class => ['name'],
            default => ['title'],
        }])->find($key);
        $label = $instance?->name ?? $instance?->full_name ?? $instance?->title;

        return is_string($label) && $label !== '' ? $label : $fallback;
    }

    private static function namedModelLabel(string $prefix, string $model, mixed $key): string
    {
        $fallback = match ($model) {
            User::class => 'Account',
            Player::class => 'Player',
            Organizer::class => 'Organizer',
            default => 'Details',
        };

        return $prefix.' · '.self::modelLabel($model, $key, $fallback);
    }
}
