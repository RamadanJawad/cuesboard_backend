<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Article\Article;
use App\Models\Article\ArticleCategory;
use App\Models\AdminImpersonation;
use App\Models\Competition\Competition;
use App\Models\Matches\CompetitionMatch;
use App\Models\Organizer\Organizer;
use App\Models\Player\Player;
use App\Models\Regions\Country;
use App\Models\Subscription;
use App\Models\SubscriptionPackage;
use App\Models\User;
use App\Models\Venue\Venue;
use App\Services\Admin\AdminUserProvisioningService;
use App\Services\Subscription\SubscriptionAssignmentService;
use App\Support\AdminNavigation;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class AdminDashboardController extends Controller
{
    public function overview()
    {
        $referenceTime = now();
        $sevenDaysFromNow = $referenceTime->copy()->addDays(7);

        $activeSubscriptions = Subscription::query()
            ->where('status', 'active')
            ->whereNotNull('started_at')
            ->where('started_at', '<=', $referenceTime)
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', $referenceTime);
        $activeTrials = Subscription::query()
            ->where('status', 'trialing')
            ->whereNotNull('started_at')
            ->where('started_at', '<=', $referenceTime)
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', $referenceTime);

        $usersCount = User::query()->where('type', 'user')->where('is_placeholder', false)->count();
        $playersCount = Player::query()->where('is_placeholder', false)->count();
        $organizersCount = Organizer::query()->count();
        $tournamentsCount = Competition::query()->where('type', 'tournament')->count();
        $leaguesCount = Competition::query()->where('type', 'league')->count();
        $activeSubscriptionsCount = (clone $activeSubscriptions)->count();
        $activeTrialsCount = (clone $activeTrials)->count();
        $pendingPaymentCount = Subscription::query()->where('status', 'pending_payment')->count();
        $expiredSubscriptionsCount = Subscription::query()
            ->where('status', 'expired')
            ->orWhere(fn ($query) => $query
                ->whereIn('status', ['active', 'trialing'])
                ->whereNotNull('expires_at')
                ->where('expires_at', '<', $referenceTime))
            ->count();
        $expiringSoonCount = Subscription::query()
            ->whereIn('status', ['active', 'trialing'])
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', $referenceTime)
            ->where('expires_at', '<=', $sevenDaysFromNow)
            ->count();
        $pendingArticlesCount = Article::query()->where('status', 'pending_review')->count();
        $activeImpersonationsQuery = AdminImpersonation::query()
            ->where('admin_user_id', auth()->id())
            ->whereNull('revoked_at')
            ->where(function ($query) use ($referenceTime) {
                $query->where(function ($pending) use ($referenceTime) {
                    $pending->whereNull('consumed_at')->where('expires_at', '>', $referenceTime);
                })->orWhere(function ($active) use ($referenceTime) {
                    $active->whereNotNull('consumed_at')
                        ->where(fn ($expiry) => $expiry
                            ->whereNull('session_expires_at')
                            ->orWhere('session_expires_at', '>', $referenceTime));
                });
            });
        $activeImpersonationsCount = (clone $activeImpersonationsQuery)->count();

        return view('admin.overview', [
            'referenceTime' => $referenceTime,
            'platformKpis' => [
                ['label' => 'Total Users', 'value' => $usersCount, 'icon' => 'users', 'tone' => 'maroon'],
                ['label' => 'Players', 'value' => $playersCount, 'icon' => 'player', 'tone' => 'gold'],
                ['label' => 'Organizers', 'value' => $organizersCount, 'icon' => 'building', 'tone' => 'ink'],
                ['label' => 'Tournaments', 'value' => $tournamentsCount, 'icon' => 'trophy', 'tone' => 'gold'],
                ['label' => 'Leagues', 'value' => $leaguesCount, 'icon' => 'medal', 'tone' => 'maroon'],
                ['label' => 'Active Subscriptions', 'value' => $activeSubscriptionsCount, 'icon' => 'card', 'tone' => 'green'],
            ],
            'attentionItems' => [
                ['label' => 'Pending Articles', 'value' => $pendingArticlesCount, 'detail' => 'Awaiting Admin review', 'icon' => 'document', 'tone' => 'gold', 'url' => route('admin.content.index', ['status' => 'pending_review'])],
                ['label' => 'Expiring in 7 Days', 'value' => $expiringSoonCount, 'detail' => 'Active subscriptions and trials', 'icon' => 'clock', 'tone' => 'maroon'],
                ['label' => 'Pending Payment', 'value' => $pendingPaymentCount, 'detail' => 'Subscription records only', 'icon' => 'card', 'tone' => 'ink'],
            ],
            'subscriptionSummary' => [
                ['label' => 'Active Subscriptions', 'value' => $activeSubscriptionsCount, 'tone' => 'green'],
                ['label' => 'Active Trials', 'value' => $activeTrialsCount, 'tone' => 'gold'],
                ['label' => 'Expired Subscriptions', 'value' => $expiredSubscriptionsCount, 'tone' => 'muted'],
                ['label' => 'Pending Payment', 'value' => $pendingPaymentCount, 'tone' => 'maroon'],
            ],
            'recentSubscriptions' => Subscription::query()
                ->with(['user:id,name,email', 'package:id,name,group_key'])
                ->orderByDesc('created_at')->orderByDesc('id')->limit(5)->get([
                    'id', 'user_id', 'subscription_package_id', 'status', 'package_price',
                    'started_at', 'expires_at', 'cancelled_at', 'created_at',
                ]),
            'pendingArticles' => Article::with(['category:id,name', 'organizer:id,name'])
                ->where('status', 'pending_review')
                ->orderByDesc('submitted_at')->orderByDesc('id')->limit(5)->get(),
            'recentUsers' => User::query()->where('type', 'user')
                ->where('is_placeholder', false)
                ->with(['player:id,user_id,full_name', 'organizer:id,user_id,name'])
                ->latest('created_at')->latest('id')->limit(5)
                ->get(['id', 'name', 'email', 'type', 'status', 'created_at']),
            'activeImpersonationsCount' => $activeImpersonationsCount,
            'activeImpersonations' => $activeImpersonationsQuery->with('targetOrganizer:id,name')
                ->orderByDesc('id')->limit(6)->get(),
        ]);
    }

    public function users(Request $request)
    {
        $referenceTime = now();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'role' => ['nullable', Rule::in(['all', 'players', 'organizers'])],
            'subscription' => ['nullable', Rule::in(['all', 'active', 'trial', 'expired', 'none'])],
            'account_status' => ['nullable', Rule::in(['all', 'active', 'blocked'])],
            'joined' => ['nullable', Rule::in(['all', '7', '30', '90'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $visibleUsers = User::query()->where('type', 'user')->where('is_placeholder', false);
        $activeUsers = (clone $visibleUsers)->whereHas('subscriptions', fn ($query) => $this->effectiveSubscriptions($query, 'active', $referenceTime));
        $trialUsers = (clone $visibleUsers)->whereHas('subscriptions', fn ($query) => $this->effectiveSubscriptions($query, 'trialing', $referenceTime));

        $query = User::query()
            ->where('type', 'user')
            ->where('is_placeholder', false)
            ->with(['player:id,user_id', 'organizer:id,user_id'])
            ->withCount([
                'subscriptions',
                'subscriptions as effective_active_subscriptions_count' => fn ($subscriptionQuery) => $this->effectiveSubscriptions($subscriptionQuery, 'active', $referenceTime),
                'subscriptions as effective_trial_subscriptions_count' => fn ($subscriptionQuery) => $this->effectiveSubscriptions($subscriptionQuery, 'trialing', $referenceTime),
                'subscriptions as expired_subscriptions_count' => fn ($subscriptionQuery) => $this->expiredSubscriptions($subscriptionQuery, $referenceTime),
                'subscriptions as pending_payment_subscriptions_count' => fn ($subscriptionQuery) => $subscriptionQuery->where('status', 'pending_payment'),
                'subscriptions as cancelled_subscriptions_count' => fn ($subscriptionQuery) => $subscriptionQuery->where('status', 'cancelled'),
            ])
            ->withMin([
                'subscriptions as next_subscription_expiry' => fn ($subscriptionQuery) => $this->effectiveSubscriptionWindow($subscriptionQuery, $referenceTime),
            ], 'expires_at');

        if ($term = trim((string) ($filters['q'] ?? ''))) {
            $query->where(fn ($search) => $search
                ->where('name', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%"));
        }

        match ($filters['role'] ?? 'all') {
            'players' => $query->whereHas('player'),
            'organizers' => $query->whereHas('organizer'),
            default => null,
        };

        match ($filters['subscription'] ?? 'all') {
            'active' => $query->whereHas('subscriptions', fn ($subscriptionQuery) => $this->effectiveSubscriptions($subscriptionQuery, 'active', $referenceTime)),
            'trial' => $query->whereHas('subscriptions', fn ($subscriptionQuery) => $this->effectiveSubscriptions($subscriptionQuery, 'trialing', $referenceTime)),
            'expired' => $query->whereHas('subscriptions', fn ($subscriptionQuery) => $this->expiredSubscriptions($subscriptionQuery, $referenceTime)),
            'none' => $query->whereDoesntHave('subscriptions'),
            default => null,
        };

        match ($filters['account_status'] ?? 'all') {
            'active' => $query->where('status', 'ACTIVE'),
            'blocked' => $query->where('status', 'BLOCKED'),
            default => null,
        };

        if (($filters['joined'] ?? 'all') !== 'all') {
            $query->where('created_at', '>=', $referenceTime->copy()->subDays((int) $filters['joined']));
        }

        if ($request->filled('page') && (int) $request->query('page') > 1) {
            $lastPage = max(1, (int) ceil((clone $query)->count() / 20));
            if ((int) $request->query('page') > $lastPage) {
                return redirect()->route('admin.users.index', array_merge($request->query(), ['page' => $lastPage]));
            }
        }

        $stats = [
            ['label' => 'Total Users', 'value' => (clone $visibleUsers)->count(), 'description' => 'Visible user accounts', 'icon' => 'users', 'tone' => 'maroon'],
            ['label' => 'Players', 'value' => (clone $visibleUsers)->whereHas('player')->count(), 'description' => 'Accounts with a Player profile', 'icon' => 'player', 'tone' => 'gold'],
            ['label' => 'Organizers', 'value' => (clone $visibleUsers)->whereHas('organizer')->count(), 'description' => 'Accounts with an Organizer profile', 'icon' => 'building', 'tone' => 'ink'],
            ['label' => 'Active Subscribers', 'value' => $activeUsers->count(), 'description' => 'Distinct users with an effective subscription', 'icon' => 'badge', 'tone' => 'green'],
            ['label' => 'Trial Users', 'value' => $trialUsers->count(), 'description' => 'Distinct users with an effective trial', 'icon' => 'clock', 'tone' => 'gold'],
            ['label' => 'Blocked Accounts', 'value' => (clone $visibleUsers)->where('status', 'BLOCKED')->count(), 'description' => 'Blocked at account level', 'icon' => 'shield', 'tone' => 'maroon'],
        ];

        return view('admin.users.index', [
            'title' => 'Users',
            'section' => 'users',
            'users' => $query->orderByDesc('created_at')->orderByDesc('id')->paginate(20)->withQueryString(),
            'stats' => $stats,
            'newUsersLast30Days' => (clone $visibleUsers)
                ->where('created_at', '>=', $referenceTime->copy()->subDays(30))
                ->where('created_at', '<=', $referenceTime)
                ->count(),
            'referenceTime' => $referenceTime,
            'filters' => array_merge([
                'q' => null,
                'role' => 'all',
                'subscription' => 'all',
                'account_status' => 'all',
                'joined' => 'all',
            ], $filters),
        ]);
    }

    private function effectiveSubscriptionWindow($query, $referenceTime)
    {
        return $query
            ->whereIn('status', ['active', 'trialing'])
            ->whereNotNull('started_at')->where('started_at', '<=', $referenceTime)
            ->whereNotNull('expires_at')->where('expires_at', '>', $referenceTime);
    }

    private function effectiveSubscriptions($query, string $status, $referenceTime)
    {
        return $this->effectiveSubscriptionWindow($query, $referenceTime)->where('status', $status);
    }

    private function expiredSubscriptions($query, $referenceTime)
    {
        return $query->where(function ($expired) use ($referenceTime) {
            $expired->where('status', 'expired')
                ->orWhere(fn ($dateExpired) => $dateExpired
                    ->whereIn('status', ['active', 'trialing'])
                    ->whereNotNull('expires_at')
                    ->where('expires_at', '<=', $referenceTime));
        });
    }

    public function createUser(Request $request)
    {
        $profileType = $request->query('profile_type', 'user');
        if (! in_array($profileType, ['user', 'player', 'organizer'], true)) {
            $profileType = 'user';
        }

        return view('admin.users.create', [
            'profileType' => $profileType,
            'countries' => Country::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'flag_emoji']),
            'disciplines' => config('disciplines'),
        ]);
    }

    public function storeUser(Request $request, AdminUserProvisioningService $provisioning)
    {
        $data = $request->validate([
            'profile_type' => ['required', Rule::in(['user', 'player', 'organizer'])],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'not_regex:/@placeholder\\.cuearena\\.invalid$/i', Rule::unique('users', 'email')->withoutTrashed(), Rule::unique('users', 'temp_email')->withoutTrashed()],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'email_verified' => ['nullable', 'boolean'],

            'player.full_name' => ['nullable', 'string', 'max:255'],
            'player.country_id' => ['nullable', 'integer', 'exists:countries,id'],
            'player.city' => ['nullable', 'string', 'max:255'],
            'player.playing_status' => ['nullable', Rule::in(['pro', 'semi-pro', 'amateur'])],
            'player.birthdate' => ['nullable', 'date', 'before_or_equal:today'],
            'player.gender' => ['nullable', Rule::in(['male', 'female'])],
            'player.bio' => ['nullable', 'string', 'max:5000'],
            'player.quote' => ['nullable', 'string', 'max:500'],
            'player.disciplines' => ['nullable', 'array', 'max:20'],
            'player.disciplines.*' => ['integer', 'distinct', 'in:'.implode(',', array_column(config('disciplines'), 'id'))],
            'player.website' => ['nullable', 'url', 'max:2048'],
            'player.facebook' => ['nullable', 'url', 'max:2048'],
            'player.instagram' => ['nullable', 'url', 'max:2048'],
            'player.youtube' => ['nullable', 'url', 'max:2048'],
            'player.image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'player.cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'player.international_rank' => ['nullable', 'integer', 'min:0'],
            'player.cue_rank' => ['nullable', 'integer', 'min:0'],
            'player.billiards_ranking' => ['sometimes', 'integer', 'min:0'],

            'organizer.name' => ['required_if:profile_type,organizer', 'nullable', 'string', 'max:255'],
            'organizer.email' => ['required_if:profile_type,organizer', 'nullable', 'email', 'max:255'],
            'organizer.phone' => ['required_if:profile_type,organizer', 'nullable', 'string', 'max:255'],
            'organizer.country_id' => ['required_if:profile_type,organizer', 'nullable', 'integer', 'exists:countries,id'],
            'organizer.established_at' => ['required_if:profile_type,organizer', 'nullable', 'integer', 'min:1901', 'max:'.now()->year],
            'organizer.tournaments' => ['nullable', 'integer', 'min:0'],
            'organizer.leagues' => ['nullable', 'integer', 'min:0'],
            'organizer.logo' => ['required_if:profile_type,organizer', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'organizer.logo.required_if' => 'An Organizer logo is required when creating an Organizer profile.',
        ]);

        if (User::query()->where('temp_email', $data['email'])->exists()) {
            return back()->withErrors(['email' => 'This email is reserved by an account awaiting email verification.'])->withInput();
        }

        $created = $provisioning->create($data, $request->user());
        $returnTo = AdminNavigation::safeReturnTo($request, $request->input('return_to'), 'admin.users.create');
        $redirect = redirect()->route('admin.users.show', ['user' => $created['user'], 'return_to' => $returnTo])->with('success', 'User account'.($data['profile_type'] === 'user' ? '' : ' and '.ucfirst($data['profile_type'].' profile')).' created.');

        return $redirect;
    }

    public function user(Request $request, User $user)
    {
        abort_if(in_array($user->type, ['admin', 'management'], true) || $user->is_placeholder, 404);
        $user->load(['player.country', 'organizer.country']);
        $user->organizer?->loadCount('competitions');
        $subscriptions = $user->subscriptions()->with('package:id,name,group_key')->latest('created_at')->latest('id')
            ->paginate(10, ['*'], 'subscriptions_page')->withQueryString();

        return view('admin.users.show', compact('user', 'subscriptions'));
    }

    public function editUser(User $user)
    {
        abort_if(in_array($user->type, ['admin', 'management'], true) || $user->is_placeholder, 404);

        return view('admin.users.edit', ['user' => $user]);
    }

    public function updateUser(Request $request, User $user)
    {
        abort_if(in_array($user->type, ['admin', 'management'], true) || $user->is_placeholder, 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'not_regex:/@placeholder\\.cuearena\\.invalid$/i', Rule::unique('users', 'email')->withoutTrashed()->ignore($user->id)],
        ]);

        if (User::query()->where('temp_email', $data['email'])->where('id', '<>', $user->id)->exists()) {
            return back()->withErrors(['email' => 'This email is reserved by another account awaiting verification.'])->withInput();
        }

        $before = $user->only(['name', 'email', 'email_verified_at']);
        $emailChanged = strcasecmp($user->email, $data['email']) !== 0;

        DB::transaction(function () use ($user, $data, $emailChanged, $request, $before) {
            $user->fill($data);
            if ($emailChanged) {
                // An Admin email change must be verified by the account owner again.
                $user->forceFill([
                    'email_verified_at' => null,
                    'verification_code' => null,
                    'verification_code_expires_at' => null,
                    'temp_email' => null,
                    'temp_email_verification_code' => null,
                    'temp_email_verification_code_expires_at' => null,
                ]);
            }
            $user->save();
            if ($emailChanged) $user->tokens()->delete();
            $this->audit($request, 'user.profile_updated', $user, $before, $user->only(['name', 'email', 'email_verified_at']));
        });

        $message = $emailChanged
            ? 'User account updated. The new email must be verified, and existing API tokens were revoked.'
            : 'User account updated.';

        return redirect()->route('admin.users.show', ['user' => $user, 'return_to' => AdminNavigation::parentContext($request)])->with('success', $message);
    }

    public function players(Request $request)
    {
        $query = Player::query()->where('is_placeholder', false)->whereHas('user', fn ($user) => $user->where('is_placeholder', false))
            ->with(['user:id,name,email,status,is_placeholder', 'user.organizer:id,user_id,name', 'country:id,name,iso2,flag_emoji']);
        $filter = $request->query('filter');
        if ($filter === 'verified') {
            $query->whereNotNull('verified_at');
        } elseif ($filter === 'blocked') {
            $query->where('admin_blocked', true);
        } elseif ($filter === 'organizer_accounts') {
            $query->whereHas('user.organizer');
        } else {
            $filter = null;
        }
        if ($term = trim((string) $request->query('q'))) {
            $query->where(fn ($q) => $q->where('full_name', 'like', "%{$term}%")
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")));
        }

        return view('admin.players.index', [
            'title' => 'Players', 'section' => 'players', 'players' => $query->orderBy('full_name')->paginate(20)->withQueryString(),
            'filter' => $filter,
            'stats' => [
                'total' => Player::query()->where('is_placeholder', false)->whereHas('user', fn ($user) => $user->where('is_placeholder', false))->count(),
                'verified' => Player::query()->where('is_placeholder', false)->whereNotNull('verified_at')->count(),
                'blocked' => Player::query()->where('is_placeholder', false)->where('admin_blocked', true)->count(),
                'organizer_accounts' => Player::query()->where('is_placeholder', false)->whereHas('user.organizer')->count(),
            ],
        ]);
    }

    public function player(Request $request, Player $player)
    {
        abort_if($player->is_placeholder || $player->user?->is_placeholder, 404);
        $tab = $request->validate(['tab' => ['nullable', Rule::in(['overview', 'competitions', 'matches'])]])['tab'] ?? 'overview';
        $player->load(['user.organizer:id,user_id,name', 'country', 'verifiedBy:id,name', 'unverifiedBy:id,name']);
        $approvedCompetitionCount = $player->user_id
            ? Competition::query()->whereHas('registrations', fn ($query) => $query->where('user_id', $player->user_id)->where('status', 'approved'))->count()
            : 0;
        $matchesCount = CompetitionMatch::query()->where(fn ($query) => $query->where('player_1_id', $player->id)->orWhere('player_2_id', $player->id))->count();

        $competitions = null;
        $matches = null;
        if ($tab === 'competitions') {
            $competitions = Competition::query()
                ->whereHas('registrations', fn ($query) => $query->where('user_id', $player->user_id)->where('status', 'approved'))
                ->with(['organizer:id,name', 'country:id,name'])
                ->withCount(['registrations as approved_registrations_count' => fn ($query) => $query->where('status', 'approved')])
                ->when(in_array($request->query('type'), ['tournament', 'league'], true), fn ($query) => $query->where('type', $request->query('type')))
                ->when(trim((string) $request->query('q')), fn ($query, $term) => $query->where('name', 'like', '%'.trim($term).'%'))
                ->orderByDesc('start_date')->orderByDesc('id')
                ->paginate(10, ['id','organizer_id','type','name','cover','start_date','process_status','country_id'], 'competitions_page')->withQueryString();
        } elseif ($tab === 'matches') {
            $matchFilters = $request->validate([
                'status' => ['nullable', Rule::in(['waiting_for_players','ready','in_progress','completed'])],
                'competition' => ['nullable', 'string', 'max:120'],
                'q' => ['nullable', 'string', 'max:120'],
            ]);
            $matches = CompetitionMatch::query()
                ->where(fn ($query) => $query->where('player_1_id', $player->id)->orWhere('player_2_id', $player->id))
                ->with(['competition:id,name,type,organizer_id', 'competition.organizer:id,name', 'player1:id,user_id,full_name', 'player1.user:id,name', 'player2:id,user_id,full_name', 'player2.user:id,name'])
                ->withExists('matchDetails')
                ->when($matchFilters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
                ->when(trim((string) ($matchFilters['competition'] ?? '')), fn ($query, $name) => $query->whereHas('competition', fn ($competition) => $competition->where('name', 'like', '%'.trim($name).'%')))
                ->when(trim((string) ($matchFilters['q'] ?? '')), function ($query, $term) use ($player) {
                    $term = trim($term);
                    $query->where(fn ($search) => $search->whereHas('competition', fn ($competition) => $competition->where('name', 'like', '%'.$term.'%'))
                        ->orWhereHas('player1', fn ($opponent) => $opponent->where('id', '<>', $player->id)->where('full_name', 'like', '%'.$term.'%'))
                        ->orWhereHas('player2', fn ($opponent) => $opponent->where('id', '<>', $player->id)->where('full_name', 'like', '%'.$term.'%')));
                })
                ->orderByRaw('scheduled_at IS NULL')->orderByDesc('scheduled_at')->orderByDesc('id')
                ->paginate(10, ['*'], 'matches_page')->withQueryString();
        }

        return view('admin.players.show', compact('player', 'tab', 'competitions', 'matches', 'approvedCompetitionCount', 'matchesCount'));
    }

    public function editPlayer(Player $player)
    {
        abort_if($player->is_placeholder || $player->user?->is_placeholder, 404);
        return view('admin.players.edit', [
            'player' => $player->load(['user', 'country']),
            'countries' => Country::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'flag_emoji']),
            'disciplines' => config('disciplines'),
        ]);
    }

    public function updatePlayer(Request $request, Player $player)
    {
        abort_if($player->is_placeholder || $player->user?->is_placeholder, 404);
        $data = $request->validate([
            'full_name' => ['nullable', 'string', 'max:255'],
            'country_id' => ['nullable', 'integer', 'exists:countries,id'],
            'city' => ['nullable', 'string', 'max:255'],
            'playing_status' => ['nullable', 'in:pro,semi-pro,amateur'],
            'birthdate' => ['nullable', 'date', 'before_or_equal:today'],
            'gender' => ['nullable', 'in:male,female'],
            'bio' => ['nullable', 'string', 'max:5000'],
            'quote' => ['nullable', 'string', 'max:500'],
            'disciplines' => ['nullable', 'array', 'max:20'],
            'disciplines.*' => ['integer', 'distinct', 'in:'.implode(',', array_column(config('disciplines'), 'id'))],
            'website' => ['nullable', 'url', 'max:2048'],
            'facebook' => ['nullable', 'url', 'max:2048'],
            'instagram' => ['nullable', 'url', 'max:2048'],
            'youtube' => ['nullable', 'url', 'max:2048'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'international_rank' => ['nullable', 'integer', 'min:0'],
            'cue_rank' => ['nullable', 'integer', 'min:0'],
            'billiards_ranking' => ['sometimes', 'integer', 'min:0'],
        ]);

        // Distinguish an intentionally cleared selection from an omitted field.
        if ($request->boolean('disciplines_present') && ! $request->exists('disciplines')) {
            $data['disciplines'] = [];
        }

        $auditedFields = ['full_name','country_id','city','playing_status','birthdate','gender','bio','quote','disciplines','website','facebook','instagram','youtube','international_rank','cue_rank','billiards_ranking'];
        $before = $player->only($auditedFields);
        $before['image'] = $player->getRawOriginal('image');
        $before['cover'] = $player->getRawOriginal('cover');
        $newFiles = [];
        $oldFiles = [];
        try {
            foreach (['image', 'cover'] as $imageField) {
                if ($request->hasFile($imageField)) {
                    $old = $player->getRawOriginal($imageField);
                    $player->{$imageField} = $request->file($imageField);
                    $path = $player->getAttributes()[$imageField] ?? null;
                    if (! $path) throw new RuntimeException("Unable to store player {$imageField}.");
                    $newFiles[] = $path;
                    $data[$imageField] = $path;
                    if ($old) $oldFiles[] = $old;
                }
            }
            $player->fill($data)->save();
        } catch (Throwable $exception) {
            if ($newFiles) Storage::disk('uploads')->delete($newFiles);
            throw $exception;
        }
        if ($oldFiles) Storage::disk('uploads')->delete($oldFiles);
        $after = $player->only($auditedFields);
        $after['image'] = $player->getRawOriginal('image');
        $after['cover'] = $player->getRawOriginal('cover');
        $this->audit($request, 'player.updated', $player, $before, $after);

        return redirect()->route('admin.players.show', ['player' => $player, 'return_to' => AdminNavigation::parentContext($request)])->with('success', 'Player profile updated.');
    }

    public function organizers(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'filter' => ['nullable', Rule::in(['active', 'blocked', 'competitions', 'venues'])],
            'package_group' => ['nullable', Rule::in(array_keys(config('subscription_packages.groups', [])))],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Organizer::query()
            ->with([
                'user:id,name,email,status',
                'country:id,name,iso2,flag_emoji',
                'subscriptions' => fn ($subscriptionQuery) => $subscriptionQuery
                    ->effective()
                    ->with('package:id,name')
                    ->latest('id'),
            ])
            ->withCount('competitions');
        $filter = $filters['filter'] ?? null;
        if ($filter === 'active') {
            $query->where('admin_blocked', false);
        } elseif ($filter === 'blocked') {
            $query->where('admin_blocked', true);
        } elseif ($filter === 'competitions') {
            $query->whereHas('competitions');
        } elseif ($filter === 'venues') {
            $query->whereHas('venues');
        } else {
            $filter = null;
        }
        if ($packageGroup = $filters['package_group'] ?? null) {
            $query->whereHas('subscriptions', fn ($subscriptionQuery) => $subscriptionQuery
                ->effective()
                ->whereHas('package', fn ($packageQuery) => $packageQuery->where('group_key', $packageGroup)));
        }
        if ($term = trim((string) ($filters['q'] ?? ''))) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%")
                ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$term}%")));
        }

        return view('admin.organizers.index', [
            'title' => 'Organizers', 'section' => 'organizers', 'organizers' => $query->orderBy('name')->paginate(20)->withQueryString(),
            'filter' => $filter,
            'packageGroup' => $packageGroup,
            'packageGroups' => config('subscription_packages.groups', []),
            'stats' => [
                'total' => Organizer::query()->count(),
                'active' => Organizer::query()->where('admin_blocked', false)->count(),
                'blocked' => Organizer::query()->where('admin_blocked', true)->count(),
                'competitions' => Organizer::query()->whereHas('competitions')->count(),
                'venues' => Organizer::query()->whereHas('venues')->count(),
            ],
        ]);
    }

    public function organizer(Request $request, Organizer $organizer)
    {
        $tab = $request->validate(['tab' => ['nullable', Rule::in(['overview', 'competitions', 'venues', 'subscriptions'])]])['tab'] ?? 'overview';
        abort_if($tab === 'subscriptions' && ! $request->user()->can('subscriptions.view'), 403);
        $organizer->load(['user', 'country'])
            ->loadCount(['competitions', 'articles', 'subscriptions'])
            ->loadCount(['venues' => fn ($query) => $query->withTrashed()]);
        $competitions = null;
        $venues = null;
        $subscriptionHistory = null;
        $currentSubscription = null;
        $latestSubscription = null;
        $subscriptionStatus = null;
        $subscriptionToReplace = null;
        $assignablePackages = collect();

        if ($tab === 'competitions') {
            $competitions = $organizer->competitions()
                ->withCount(['registrations as approved_registrations_count' => fn ($query) => $query->where('status', 'approved')])
                ->when(in_array($request->query('type'), ['tournament', 'league'], true), fn ($query) => $query->where('type', $request->query('type')))
                ->when(trim((string) $request->query('q')), fn ($query, $term) => $query->where('name', 'like', '%'.trim($term).'%'))
                ->orderByDesc('created_at')->orderByDesc('id')
                ->paginate(10, ['id','organizer_id','type','name','cover','game_type','discipline','format','status','process_status','start_date','end_date'], 'competitions_page')->withQueryString();
        } elseif ($tab === 'venues') {
            $venues = Venue::withTrashed()->where('organizer_id', $organizer->id)
                ->with('country:id,name,flag_emoji')->withCount(['matches', 'competitions'])
                ->orderBy('name')->orderBy('id')
                ->paginate(10, ['id','organizer_id','country_id','name','city','address','table_count','image','is_active','is_default','deleted_at'], 'venues_page')->withQueryString();
        } elseif ($tab === 'subscriptions') {
            if ($request->user()->can('subscriptions.assign')) {
                $assignablePackages = SubscriptionPackage::query()->active()
                    ->whereNotNull('number_of_competitions')->where('number_of_competitions', '>=', 1)
                    ->whereNotNull('max_players_per_competition')->where('max_players_per_competition', '>=', 1)
                    ->orderBy('sort_order')->orderBy('name')->get();
            }
            $currentSubscription = $organizer->subscriptions()
                ->effective()
                ->with('package:id,name,group_key')
                ->latest('id')
                ->first();
            $subscriptionToReplace = $organizer->subscriptions()
                ->whereIn('status', ['active', 'trialing'])
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->with('package:id,name,group_key')
                ->latest('id')
                ->first();
            $latestSubscription = $currentSubscription ?? $organizer->subscriptions()
                ->with('package:id,name,group_key')
                ->latest('created_at')->latest('id')
                ->first();
            $subscriptionHistory = $organizer->subscriptions()
                ->with('package:id,name,group_key')
                ->orderByDesc('created_at')->orderByDesc('id')
                ->paginate(10, ['*'], 'subscriptions_page')->withQueryString();

            $subscriptionStatus = match (true) {
                $currentSubscription?->status === 'trialing' => ['label' => 'Trialing', 'class' => 'badge-gold'],
                $currentSubscription !== null => ['label' => 'Active', 'class' => 'badge-green'],
                $latestSubscription === null => ['label' => 'No subscription', 'class' => 'badge-muted'],
                $latestSubscription->status === 'cancelled' => ['label' => 'Cancelled', 'class' => 'badge-muted'],
                in_array($latestSubscription->status, ['active', 'trialing'], true) && $latestSubscription->started_at?->isFuture() => ['label' => 'Scheduled', 'class' => 'badge-gold'],
                $latestSubscription->status === 'expired' || $latestSubscription->expires_at?->isPast() => ['label' => 'Expired', 'class' => 'badge-red'],
                $latestSubscription->status === 'pending_payment' => ['label' => 'Pending payment', 'class' => 'badge-gold'],
                default => ['label' => \Illuminate\Support\Str::headline($latestSubscription->status), 'class' => 'badge-muted'],
            };
        }

        return view('admin.organizers.show', compact('organizer', 'tab', 'competitions', 'venues', 'subscriptionHistory', 'currentSubscription', 'latestSubscription', 'subscriptionStatus', 'subscriptionToReplace', 'assignablePackages'));
    }

    public function assignOrganizerPackage(Request $request, Organizer $organizer, SubscriptionAssignmentService $assignmentService)
    {
        $data = $request->validate([
            'subscription_package_id' => ['required', 'integer', Rule::exists('subscription_packages', 'id')->where('is_active', true)],
            'replace_existing' => ['sometimes', 'boolean'],
        ]);

        $organizer->loadMissing('user');
        if (! $organizer->user) {
            throw ValidationException::withMessages(['subscription_package_id' => 'This Organizer has no linked user account to receive a package.']);
        }

        $subscription = $assignmentService->assign(
            $organizer->user,
            (int) $data['subscription_package_id'],
            $request->user(),
            (bool) ($data['replace_existing'] ?? false),
            null,
            true,
        );

        return redirect()->route('admin.organizers.show', [
            'organizer' => $organizer,
            'tab' => 'subscriptions',
            'return_to' => AdminNavigation::parentContext($request),
        ])->with('success', $subscription->package->name.' assigned to '.$organizer->name.'.');
    }

    public function editOrganizer(Organizer $organizer)
    {
        return view('admin.organizers.edit', [
            'organizer' => $organizer->load(['user', 'country']),
            'countries' => Country::query()->where('is_active', true)
                ->orWhere('id', $organizer->country_id)->orderBy('name')->get(['id', 'name', 'flag_emoji']),
        ]);
    }

    public function updateOrganizer(Request $request, Organizer $organizer)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:255'],
            'country_id' => ['required', 'integer', 'exists:countries,id'],
            'established_at' => ['required', 'integer', 'min:1901', 'max:'.now()->year],
            'tournaments' => ['required', 'integer', 'min:0'],
            'leagues' => ['required', 'integer', 'min:0'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $before = $organizer->only(['name', 'email', 'phone', 'country_id', 'established_at', 'tournaments', 'leagues']);
        $before['logo'] = $organizer->getRawOriginal('logo');
        $oldLogo = $before['logo'];
        $newLogo = null;

        try {
            if ($request->hasFile('logo')) {
                $organizer->logo = $request->file('logo');
                $newLogo = $organizer->getAttributes()['logo'] ?? null;
                if (! $newLogo) throw new RuntimeException('Unable to store Organizer logo.');
                $data['logo'] = $newLogo;
            } else {
                unset($data['logo']);
            }

            DB::transaction(function () use ($organizer, $data, $request, $before) {
                $organizer->fill($data)->save();
                $after = $organizer->only(['name', 'email', 'phone', 'country_id', 'established_at', 'tournaments', 'leagues']);
                $after['logo'] = $organizer->getRawOriginal('logo');
                $this->audit($request, 'organizer.profile_updated', $organizer, $before, $after);
            });
        } catch (Throwable $exception) {
            if ($newLogo) Storage::disk('uploads')->delete($newLogo);
            throw $exception;
        }

        if ($newLogo && $oldLogo && $newLogo !== $oldLogo) Storage::disk('uploads')->delete($oldLogo);

        return redirect()->route('admin.organizers.show', ['organizer' => $organizer, 'return_to' => AdminNavigation::parentContext($request)])->with('success', 'Organizer profile updated.');
    }

    public function competitions(Request $request)
    {
        $query = Competition::query()->with(['organizer:id,name,user_id,logo', 'organizer.user:id,status']);
        if ($request->filled('type') && in_array($request->query('type'), ['tournament', 'league'], true)) $query->where('type', $request->query('type'));
        if ($request->filled('status') && in_array($request->query('status'), ['draft', 'published'], true)) $query->where('status', $request->query('status'));
        if ($term = trim((string) $request->query('q'))) $query->where('name', 'like', "%{$term}%");

        return view('admin.competitions.index', [
            'title' => 'Competitions', 'section' => 'competitions', 'competitions' => $query->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function competition(Competition $competition)
    {
        return view('admin.competitions.show', [
            'competition' => $competition->load(['organizer:id,name,email,user_id,admin_blocked','organizer.user:id,name,email,status','country:id,name,iso2,flag_emoji','primaryVenue:id,name,city'])->loadCount(['registrations','matches']),
        ]);
    }

    public function content(Request $request)
    {
        $query = Article::query()->with(['organizer:id,name,logo', 'category:id,name']);
        if ($request->filled('status') && in_array($request->query('status'), Article::STATUSES, true)) $query->where('status', $request->query('status'));
        if ($term = trim((string) $request->query('q'))) $query->where('title', 'like', "%{$term}%");

        return view('admin.content.index', [
            'title' => 'Content', 'section' => 'content', 'articles' => $query->latest('id')->paginate(20)->withQueryString(),
            'categories' => ArticleCategory::withCount('articles')->orderBy('name')->get(),
        ]);
    }

    public function article(Article $article)
    {
        return view('admin.content.article', ['article' => $article->load(['organizer:id,name','category:id,name','reviewer:id,name'])]);
    }

    private function search($query, Request $request, array $fields): void
    {
        if ($term = trim((string) $request->query('q'))) {
            $query->where(fn ($q) => collect($fields)->each(fn ($field) => $q->orWhere($field, 'like', "%{$term}%")));
        }
    }

    private function audit(Request $request, string $action, $target, ?array $before = null, ?array $after = null): void
    {
        \App\Models\AdminAudit::create([
            'actor_user_id' => $request->user()->id,
            'action' => $action,
            'target_type' => $target::class,
            'target_id' => $target->getKey(),
            'before_state' => $before,
            'after_state' => $after,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 2000),
        ]);
    }
}
