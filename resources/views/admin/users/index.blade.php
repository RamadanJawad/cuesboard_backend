@extends('admin.layout')
@section('title', 'All Users')
@section('content')
<div class="users-directory-page">
    <header class="users-directory-heading">
        <div>
            <div class="eyebrow">Account administration</div>
            <h1>All Users</h1>
            <p>Manage platform accounts, roles, and subscriptions.</p>
        </div>
        <div class="users-heading-actions">
            <div class="users-new-users" aria-label="New users in the last 30 days">
                <span class="users-new-users-icon">@include('admin.overview._icon', ['name' => 'player'])</span>
                <span><small>New Users — Last 30 Days</small><strong>{{ number_format($newUsersLast30Days) }}</strong></span>
            </div>
            @can('users.create')<a class="btn btn-primary" href="{{ route('admin.users.create', ['return_to' => request()->fullUrl()]) }}">Create account <span aria-hidden="true">＋</span></a>@endcan
        </div>
    </header>

    @include('admin.partials.user-tabs')

    <section class="users-kpi-grid" aria-label="User account statistics">
        @foreach($stats as $stat)
            <article class="users-kpi-card tone-{{ $stat['tone'] }}">
                <div class="users-kpi-top"><span class="users-kpi-icon">@include('admin.overview._icon', ['name' => $stat['icon']])</span><span class="users-kpi-dash" aria-hidden="true"></span></div>
                <strong class="users-kpi-value">{{ number_format($stat['value']) }}</strong>
                <span class="users-kpi-label">{{ $stat['label'] }}</span>
                <small>{{ $stat['description'] }}</small>
            </article>
        @endforeach
    </section>

    <section class="panel users-directory-panel" aria-labelledby="users-table-title">
        <div class="users-table-heading">
            <div><div class="eyebrow">Account directory</div><h2 id="users-table-title">Platform accounts</h2><p>{{ number_format($users->total()) }} matching {{ \Illuminate\Support\Str::plural('account', $users->total()) }}</p></div>
            <span class="users-reference-time">As of {{ $referenceTime->format('M j, Y · H:i') }}</span>
        </div>

        <form class="users-filter-toolbar" method="GET" action="{{ route('admin.users.index') }}">
            <label class="users-search-field">
                <span class="users-search-icon">@include('admin.overview._icon', ['name' => 'search'])</span>
                <span class="sr-only">Search users by name or email</span>
                <input class="field" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Search by name or email" autocomplete="off">
            </label>
            <label class="users-filter-field"><span>Role</span><select class="select" name="role">
                <option value="all" @selected($filters['role'] === 'all')>All Roles</option>
                <option value="players" @selected($filters['role'] === 'players')>Players</option>
                <option value="organizers" @selected($filters['role'] === 'organizers')>Organizers</option>
            </select></label>
            <label class="users-filter-field"><span>Subscription</span><select class="select" name="subscription">
                <option value="all" @selected($filters['subscription'] === 'all')>All Subscriptions</option>
                <option value="active" @selected($filters['subscription'] === 'active')>Has Active Subscription</option>
                <option value="trial" @selected($filters['subscription'] === 'trial')>Has Active Trial</option>
                <option value="expired" @selected($filters['subscription'] === 'expired')>Has Expired Subscription</option>
                <option value="none" @selected($filters['subscription'] === 'none')>No Subscription</option>
            </select></label>
            <label class="users-filter-field"><span>Account status</span><select class="select" name="account_status">
                <option value="all" @selected($filters['account_status'] === 'all')>All Accounts</option>
                <option value="active" @selected($filters['account_status'] === 'active')>Active</option>
                <option value="blocked" @selected($filters['account_status'] === 'blocked')>Blocked</option>
            </select></label>
            <label class="users-filter-field"><span>Joined</span><select class="select" name="joined">
                <option value="all" @selected($filters['joined'] === 'all')>All Time</option>
                <option value="7" @selected($filters['joined'] === '7')>Last 7 Days</option>
                <option value="30" @selected($filters['joined'] === '30')>Last 30 Days</option>
                <option value="90" @selected($filters['joined'] === '90')>Last 90 Days</option>
            </select></label>
            <button class="btn btn-primary users-apply-filters" type="submit">Apply filters</button>
            @if(collect($filters)->except('page')->contains(fn ($value) => filled($value) && $value !== 'all'))
                <a class="users-clear-filters" href="{{ route('admin.users.index') }}">Clear filters</a>
            @endif
        </form>

        <div class="table-wrap users-table-wrap">
            <table class="users-table">
                <thead><tr><th scope="col">User</th><th scope="col">Role</th><th scope="col">Subscriptions</th><th scope="col">Next Expiry</th><th scope="col">Account Status</th><th scope="col">Joined</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                @forelse($users as $user)
                    @php
                        $nameParts = collect(preg_split('/\s+/', trim($user->name)))->filter();
                        $initials = $nameParts->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
                        $activeSubscriptionCount = (int) $user->effective_active_subscriptions_count;
                        $trialSubscriptionCount = (int) $user->effective_trial_subscriptions_count;
                        $expiredSubscriptionCount = (int) $user->expired_subscriptions_count;
                        $pendingPaymentCount = (int) $user->pending_payment_subscriptions_count;
                        $cancelledSubscriptionCount = (int) $user->cancelled_subscriptions_count;
                        $hasCurrentSubscription = $activeSubscriptionCount > 0 || $trialSubscriptionCount > 0;
                        $knownSubscriptionCount = $activeSubscriptionCount + $trialSubscriptionCount + $expiredSubscriptionCount + $pendingPaymentCount + $cancelledSubscriptionCount;
                        $otherSubscriptionCount = max(0, (int) $user->subscriptions_count - $knownSubscriptionCount);
                        $joinedAt = $user->getRawOriginal('created_at');
                        $nextExpiry = $user->next_subscription_expiry;
                    @endphp
                    <tr>
                        <td data-label="User">
                            <a class="users-identity" href="{{ route('admin.users.show', ['user' => $user, 'return_to' => request()->fullUrl()]) }}">
                                <span class="users-avatar" aria-hidden="true">{{ $initials ?: 'U' }}</span>
                                <span class="users-identity-copy"><strong>{{ $user->name }}</strong><small>{{ $user->email }}</small></span>
                            </a>
                        </td>
                        <td data-label="Role"><div class="users-role-list">
                            @if($user->player)<span class="users-role-badge role-player">Player</span>@endif
                            @if($user->organizer)<span class="users-role-badge role-organizer">Organizer</span>@endif
                            @if(!$user->player && !$user->organizer)<span class="users-role-badge role-user">User</span>@endif
                        </div></td>
                        <td data-label="Subscriptions">
                            <div class="users-subscription-summary">
                                @if($hasCurrentSubscription)
                                    @if($activeSubscriptionCount > 0)<span class="users-subscription-badge subscription-active">{{ $activeSubscriptionCount }} Active</span>@endif
                                    @if($trialSubscriptionCount > 0)<span class="users-subscription-badge subscription-trial">{{ $trialSubscriptionCount }} Trial</span>@endif
                                @elseif($expiredSubscriptionCount > 0)
                                    <span class="users-subscription-badge subscription-expired">Expired</span>
                                @elseif($pendingPaymentCount > 0 && $cancelledSubscriptionCount > 0)
                                    <span class="users-subscription-badge subscription-pending">Pending Payment · Cancelled</span>
                                @elseif($pendingPaymentCount > 0)
                                    <span class="users-subscription-badge subscription-pending">Pending Payment</span>
                                @elseif($cancelledSubscriptionCount > 0)
                                    <span class="users-subscription-badge subscription-cancelled">Cancelled</span>
                                @elseif($otherSubscriptionCount > 0)
                                    <span class="users-subscription-badge subscription-muted">{{ $otherSubscriptionCount }} Other</span>
                                @elseif((int) $user->subscriptions_count > 0)
                                    <span class="users-subscription-badge subscription-muted">No active access</span>
                                @else
                                    <span class="users-subscription-badge subscription-muted">No Subscription</span>
                                @endif
                            </div>
                        </td>
                        <td data-label="Next Expiry">@if($nextExpiry)<span class="users-date">{{ \Illuminate\Support\Carbon::parse($nextExpiry)->format('M j, Y') }}</span>@else<span class="users-no-date">—</span>@endif</td>
                        <td data-label="Account Status">
                            @if($user->status === 'ACTIVE')<span class="badge badge-green">Active</span>
                            @elseif($user->status === 'BLOCKED')<span class="badge badge-red">Blocked</span>
                            @else<span class="badge badge-gold">{{ ucfirst(strtolower($user->status)) }}</span>@endif
                        </td>
                        <td data-label="Joined">{{ $joinedAt ? \Illuminate\Support\Carbon::parse($joinedAt)->format('M j, Y') : '—' }}</td>
                        <td class="users-actions-cell" data-label="Actions">
                            <details class="users-row-actions">
                                <summary aria-label="Actions for {{ $user->name }}"><span class="sr-only">Actions for {{ $user->name }}</span>@include('admin.overview._icon', ['name' => 'more'])</summary>
                                <div class="users-actions-menu">
                                    @can('users.view')
                                    <a href="{{ route('admin.users.show', ['user' => $user, 'return_to' => request()->fullUrl()]) }}"><span>@include('admin.overview._icon', ['name' => 'search'])</span>View User</a>
                                    @endcan
                                    @can('users.update')
                                    <a href="{{ route('admin.users.edit', ['user' => $user, 'return_to' => route('admin.users.show', ['user' => $user, 'return_to' => request()->fullUrl()])]) }}"><span>@include('admin.overview._icon', ['name' => 'edit'])</span>Edit User</a>
                                    @endcan
                                    @can('users.change_status')
                                    @if($user->status === 'BLOCKED')
                                        <form method="POST" action="{{ route('admin.users.unblock', $user) }}" data-confirm data-confirm-title="Unblock {{ $user->name }}?" data-confirm-text="This restores account access for {{ $user->name }}." data-confirm-button="Unblock account">
                                            @csrf<button type="submit"><span>@include('admin.overview._icon', ['name' => 'unlock'])</span>Unblock User</button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('admin.users.block', $user) }}" data-confirm data-confirm-title="Block {{ $user->name }}?" data-confirm-text="This blocks the account and revokes its existing API tokens." data-confirm-button="Block account">
                                            @csrf<button type="submit"><span>@include('admin.overview._icon', ['name' => 'shield'])</span>Block User</button>
                                        </form>
                                    @endif
                                    @endcan
                                    @can('users.delete')
                                    <form method="POST" action="{{ route('admin.users.destroy', $user) }}" data-confirm data-confirm-title="Delete {{ $user->name }}?" data-confirm-text="This soft-deletes the account and revokes its API tokens. Subscription and historical records are retained." data-confirm-phrase="DELETE" data-confirm-button="Delete account">
                                        @csrf @method('DELETE')<input type="hidden" name="return_to" value="{{ request()->fullUrl() }}"><button class="users-delete-action" type="submit"><span>@include('admin.overview._icon', ['name' => 'trash'])</span>Delete User</button>
                                    </form>
                                    @endcan
                                </div>
                            </details>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="users-empty-state"><span class="users-empty-icon">@include('admin.overview._icon', ['name' => 'users'])</span><strong>No users match these filters</strong><span>Adjust or clear the search and filters to see accounts.</span><a class="btn" href="{{ route('admin.users.index') }}">Clear filters</a></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <x-admin.pagination :paginator="$users" noun="users" />
    </section>
    <p class="users-admin-note">Admin accounts are protected and remain outside the All Users directory.</p>
</div>
@endsection
