@extends('admin.layout')
@section('title', 'Organizer preview')
@section('content')
<div class="profile-admin-page">
    <header class="profile-hero organizer-profile-hero">
        <div class="profile-identity">
            <div class="profile-player-avatar profile-organizer-avatar">@if($organizer->logo)<img src="{{ $organizer->logo }}" alt="{{ $organizer->name }} logo">@else{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($organizer->name ?: 'O', 0, 1)) }}@endif</div>
            <div class="organizer-hero-copy"><div class="eyebrow">Organizer profile <span>#{{ $organizer->id }}</span></div><h1>{{ $organizer->name }}</h1><p><span>@include('admin.overview._icon', ['name' => 'mail'])</span>{{ $organizer->email }}@if($organizer->phone)<span class="organizer-hero-divider">·</span><span>@include('admin.overview._icon', ['name' => 'phone'])</span>{{ $organizer->phone }}@endif</p><div class="profile-badges"><span class="badge {{ $organizer->admin_blocked ? 'badge-red' : 'badge-green' }}">{{ $organizer->admin_blocked ? 'Blocked' : 'Active' }}</span>@if($organizer->country)<span class="badge badge-muted organizer-country-badge"><span>@include('admin.overview._icon', ['name' => 'map-pin'])</span><x-admin.country-label :country="$organizer->country" /></span>@endif</div></div>
        </div>
        <div class="profile-actions organizer-profile-actions">@can('organizers.update')<a class="btn" href="{{ route('admin.organizers.edit',['organizer'=>$organizer,'return_to'=>request()->fullUrl()]) }}"><span>@include('admin.overview._icon', ['name' => 'edit'])</span>Edit Organizer</a>@endcan @can('organizers.impersonate')<form method="POST" action="{{ route('admin.organizers.impersonate',$organizer) }}">@csrf<button class="btn btn-primary" type="submit" @disabled($organizer->admin_blocked || $organizer->user?->status !== 'ACTIVE')><span>@include('admin.overview._icon', ['name' => 'log-in'])</span>Manage as Organizer</button></form>@endcan</div>
    </header>
    @if(session('success'))<div class="admin-flash-success">{{ session('success') }}</div>@endif
    @php
        $organizerTabs = ['overview' => ['Overview', 'dashboard'], 'competitions' => ['Competitions', 'trophy'], 'venues' => ['Venues', 'building']];
    @endphp
    <nav class="profile-tabs organizer-profile-tabs" aria-label="Organizer profile sections">
        @foreach($organizerTabs as $key => $tabInfo)
            <a class="{{ $tab === $key ? 'is-active' : '' }}" href="{{ request()->fullUrlWithQuery(['tab' => $key, 'competitions_page' => null, 'venues_page' => null, 'subscriptions_page' => null]) }}" @if($tab === $key) aria-current="page" @endif>
                <span class="organizer-tab-icon">@include('admin.overview._icon', ['name' => $tabInfo[1]])</span>{{ $tabInfo[0] }}
                @if($key === 'competitions')<span class="organizer-tab-count">{{ number_format($organizer->competitions_count) }}</span>
                @elseif($key === 'venues')<span class="organizer-tab-count">{{ number_format($organizer->venues_count) }}</span>@endif
            </a>
        @endforeach
        @can('subscriptions.view')
            <a class="{{ $tab === 'subscriptions' ? 'is-active' : '' }}" href="{{ request()->fullUrlWithQuery(['tab' => 'subscriptions', 'competitions_page' => null, 'venues_page' => null, 'subscriptions_page' => null]) }}" @if($tab === 'subscriptions') aria-current="page" @endif>
                <span class="organizer-tab-icon">@include('admin.overview._icon', ['name' => 'card'])</span>Subscriptions<span class="organizer-tab-count">{{ number_format($organizer->subscriptions_count) }}</span>
            </a>
        @endcan
    </nav>
    @if($tab==='overview')
        @php
            $organizerDetails = [
                ['Organizer name', $organizer->name, 'building'],
                ['Contact email', $organizer->email, 'mail'],
                ['Phone', $organizer->phone, 'phone'],
                ['Country', $organizer->country?->name, 'map-pin'],
                ['Established year', $organizer->established_at, 'calendar'],
                ['Linked user', $organizer->user?->name, 'users'],
                ['User email', $organizer->user?->email, 'mail'],
                ['User account status', $organizer->user?->status ? \Illuminate\Support\Str::headline(strtolower($organizer->user->status)) : null, 'shield'],
            ];
        @endphp
        <section class="profile-section organizer-overview-section">
            <div class="profile-section-heading organizer-overview-heading"><div><span class="eyebrow">Organizer workspace</span><h2>Overview</h2><p>Profile details, linked account, and platform activity at a glance.</p></div>@can('organizers.update')<a class="profile-text-link" href="{{ route('admin.organizers.edit',['organizer'=>$organizer,'return_to'=>request()->fullUrl()]) }}"><span>@include('admin.overview._icon', ['name' => 'edit'])</span>Edit profile</a>@endcan</div>
            <div class="profile-content-grid organizer-overview-grid">
                <section class="panel profile-detail-panel organizer-details-panel">
                    <div class="panel-header organizer-panel-heading"><span class="organizer-panel-icon">@include('admin.overview._icon', ['name' => 'building'])</span><div><h2>Organization details</h2><p>Public profile and linked account information</p></div></div>
                    <div class="organizer-detail-grid">@foreach($organizerDetails as [$label,$value,$icon])<article class="organizer-detail-card"><span class="organizer-detail-icon">@include('admin.overview._icon', ['name' => $icon])</span><div><span class="organizer-detail-label">{{ $label }}</span><strong>@if($label === 'Country' && $organizer->country)<x-admin.country-label :country="$organizer->country"/>@else{{ $value ?: '—' }}@endif</strong></div></article>@endforeach</div>
                </section>
                <section class="panel profile-detail-panel organizer-workspace-panel">
                    <div class="panel-header organizer-panel-heading"><span class="organizer-panel-icon">@include('admin.overview._icon', ['name' => 'dashboard'])</span><div><h2>Workspace summary</h2><p>Current records connected to this Organizer</p></div></div>
                    <div class="organizer-stat-grid">
                        <article class="organizer-stat-card"><span class="organizer-stat-icon">@include('admin.overview._icon', ['name' => 'trophy'])</span><span class="organizer-stat-label">Competitions</span><strong>{{ number_format($organizer->competitions_count) }}</strong></article>
                        <article class="organizer-stat-card"><span class="organizer-stat-icon">@include('admin.overview._icon', ['name' => 'building'])</span><span class="organizer-stat-label">Venues</span><strong>{{ number_format($organizer->venues_count) }}</strong></article>
                        <article class="organizer-stat-card"><span class="organizer-stat-icon">@include('admin.overview._icon', ['name' => 'document'])</span><span class="organizer-stat-label">Articles</span><strong>{{ number_format($organizer->articles_count) }}</strong></article>
                        <article class="organizer-stat-card"><span class="organizer-stat-icon">@include('admin.overview._icon', ['name' => 'medal'])</span><span class="organizer-stat-label">Tournament total</span><strong>{{ number_format((int)$organizer->tournaments) }}</strong></article>
                    </div>
                    <div class="organizer-workspace-note"><span>@include('admin.overview._icon', ['name' => 'badge'])</span>Competition and article content is managed from the Organizer workspace.</div>
                </section>
            </div>
        </section>
    @elseif($tab==='competitions')
        <section class="panel organizer-competitions-panel">
            <div class="panel-header organizer-competitions-heading">
                <div class="organizer-competitions-title"><span class="organizer-panel-icon">@include('admin.overview._icon', ['name' => 'trophy'])</span><div><h2>Organizer competitions</h2><p>Browse this Organizer’s tournaments and leagues. Editing stays in the Organizer workspace.</p></div></div>
                <span class="content-count-pill">{{ number_format($competitions->total()) }} {{ \Illuminate\Support\Str::plural('competition', $competitions->total()) }}</span>
            </div>
            <form class="profile-filter-bar organizer-competition-filters" method="GET" role="search" aria-label="Filter Organizer competitions">
                <input type="hidden" name="tab" value="competitions">
                <label class="organizer-competition-search"><span class="organizer-filter-icon">@include('admin.overview._icon', ['name' => 'search'])</span><span class="sr-only">Search competition</span><input class="field" type="search" name="q" value="{{ request('q') }}" placeholder="Search competitions by name"></label>
                <label class="organizer-competition-type-filter"><span class="sr-only">Filter by competition type</span><select class="select" name="type"><option value="">All types</option><option value="tournament" @selected(request('type')==='tournament')>Tournaments</option><option value="league" @selected(request('type')==='league')>Leagues</option></select></label>
                <button class="btn btn-primary" type="submit"><span>@include('admin.overview._icon', ['name' => 'filter'])</span>Apply filters</button>
                @if(request()->filled('q') || request()->filled('type'))<a class="btn organizer-clear-filter" href="{{ request()->fullUrlWithQuery(['tab'=>'competitions','q'=>null,'type'=>null,'competitions_page'=>null]) }}">Clear</a>@endif
            </form>
            <div class="organizer-competition-table-wrap">
                <table class="organizer-competition-table">
                    <thead><tr><th>Competition</th><th>Type</th><th>Publication</th><th>Process</th><th>Schedule</th><th>Approved players</th><th class="organizer-competition-actions-heading">Actions</th></tr></thead>
                    <tbody>
                        @forelse($competitions as $competition)
                            @php
                                $isTournament = $competition->type === 'tournament';
                            @endphp
                            <tr>
                                <td data-label="Competition"><div class="organizer-competition-identity">
                                    @if($competition->cover)<img class="organizer-competition-thumb" src="{{ $competition->cover }}" alt="" loading="lazy">@else<span class="organizer-competition-thumb organizer-competition-thumb-placeholder {{ $isTournament?'is-tournament':'is-league' }}">@include('admin.overview._icon', ['name' => $isTournament ? 'trophy' : 'calendar'])</span>@endif
                                    <span class="organizer-competition-copy"><a href="{{ route('admin.competitions.show',['competition'=>$competition,'return_to'=>request()->fullUrl()]) }}">{{ $competition->name ?: 'Untitled competition' }}</a><small>#{{ $competition->id }} <span>·</span> {{ $competition->game_type ?: 'Game not set' }}@if($competition->discipline)<span>·</span>{{ $competition->discipline }}@endif</small></span>
                                </div></td>
                                <td data-label="Type"><span class="organizer-competition-type-cell"><span>@include('admin.overview._icon', ['name' => $isTournament ? 'trophy' : 'calendar'])</span>{{ ucfirst($competition->type) }}</span><small class="organizer-competition-format-cell">{{ $competition->format ? \Illuminate\Support\Str::headline($competition->format) : 'Format not set' }}</small></td>
                                <td data-label="Publication"><span class="badge {{ $competition->status==='published'?'badge-green':($competition->status==='draft'?'badge-muted':'badge-gold') }}">{{ \Illuminate\Support\Str::headline($competition->status) }}</span></td>
                                <td data-label="Process"><span class="organizer-process-cell"><span class="organizer-process-dot {{ $competition->process_status==='in_progress'?'is-live':($competition->process_status==='completed'?'is-complete':'') }}"></span>{{ \Illuminate\Support\Str::headline($competition->process_status ?: 'unknown') }}</span></td>
                                <td data-label="Schedule"><span class="organizer-schedule-cell">@include('admin.overview._icon', ['name' => 'calendar'])<span>{{ $competition->start_date?->format('M j, Y') ?? 'Date not set' }}@if($competition->end_date)<small>to {{ $competition->end_date->format('M j, Y') }}</small>@endif</span></span></td>
                                <td data-label="Approved players"><span class="organizer-approved-count"><span>@include('admin.overview._icon', ['name' => 'users'])</span>{{ number_format($competition->approved_registrations_count) }}</span></td>
                            <td data-label="Actions" class="organizer-competition-actions-cell"><div class="admin-row-actions organizer-competition-actions" role="group" aria-label="Actions for {{ $competition->name ?: 'Untitled competition' }}">@can('competitions.view')<x-admin.icon-action icon="eye" label="View {{ $competition->name ?: 'Untitled competition' }}" :href="route('admin.competitions.show',['competition'=>$competition,'return_to'=>request()->fullUrl()])" />@endcan @can('organizers.impersonate')<form method="POST" action="{{ route('admin.organizers.impersonate',$organizer) }}">@csrf<x-admin.icon-action icon="log-in" label="Manage as {{ $organizer->name }}" type="submit" :disabled="$organizer->admin_blocked || $organizer->user?->status !== 'ACTIVE'" /></form>@endcan</div></td>
                            </tr>
                        @empty
                            <tr><td colspan="7"><div class="profile-empty profile-empty-inline organizer-competition-empty"><span class="organizer-competition-empty-icon">@include('admin.overview._icon', ['name' => 'trophy'])</span><strong>No competitions found</strong><span>Try adjusting the filters or check back when this Organizer creates a competition.</span></div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-admin.pagination :paginator="$competitions" noun="competitions" />
        </section>
    @elseif($tab==='venues')
        <section class="panel profile-table-panel organizer-venues-panel">
            <div class="panel-header organizer-venues-heading"><div class="organizer-venues-title"><span class="organizer-panel-icon">@include('admin.overview._icon', ['name' => 'building'])</span><div><h2>Organizer venues</h2><p>Venue locations and competition activity for {{ $organizer->name }}.</p></div></div><span class="content-count-pill">{{ number_format($venues->total()) }} {{ \Illuminate\Support\Str::plural('venue', $venues->total()) }}</span></div>
            <div class="organizer-venues-table-wrap"><table class="organizer-venues-table">
                <thead><tr><th>Venue</th><th>Location</th><th>Capacity</th><th>Activity</th><th>Status</th><th class="organizer-venue-actions-heading">Actions</th></tr></thead>
                <tbody>
                    @forelse($venues as $venue)
                        <tr>
                            <td data-label="Venue"><div class="organizer-venue-identity">@if($venue->image)<img class="organizer-venue-image" src="{{ $venue->image }}" alt="{{ $venue->name }}" loading="lazy">@else<span class="organizer-venue-image organizer-venue-image-placeholder">@include('admin.overview._icon', ['name' => 'building'])</span>@endif<span class="organizer-venue-name"><strong>{{ $venue->name }}</strong><small>Venue #{{ $venue->id }}</small>@if($venue->is_default)<span class="organizer-venue-default">@include('admin.overview._icon', ['name' => 'badge'])Default</span>@endif</span></div></td>
                            <td data-label="Location"><div class="organizer-venue-location"><span>@include('admin.overview._icon', ['name' => 'map-pin'])</span><div><strong>{{ $venue->city ?: 'City not set' }}</strong>@if($venue->country)<x-admin.country-label :country="$venue->country" class="organizer-venue-country"/>@else<span class="organizer-venue-country">Country not set</span>@endif @if($venue->address)<small>{{ $venue->address }}</small>@endif</div></div></td>
                            <td data-label="Capacity"><span class="organizer-venue-capacity"><span>@include('admin.overview._icon', ['name' => 'layers'])</span><strong>{{ $venue->table_count ?? '—' }}</strong><small>tables</small></span></td>
                            <td data-label="Activity"><div class="organizer-venue-activity"><span><span>@include('admin.overview._icon', ['name' => 'trophy'])</span><strong>{{ number_format($venue->competitions_count) }}</strong> competitions</span><span><span>@include('admin.overview._icon', ['name' => 'activity'])</span><strong>{{ number_format($venue->matches_count) }}</strong> matches</span></div></td>
                            <td data-label="Status"><span class="badge {{ $venue->trashed()?'badge-red':($venue->is_active?'badge-green':'badge-muted') }}"><span class="organizer-venue-status-dot"></span>{{ $venue->trashed()?'Archived':($venue->is_active?'Active':'Inactive') }}</span></td>
                            <td data-label="Actions" class="organizer-venue-actions-cell"><div class="admin-row-actions organizer-venue-actions" role="group" aria-label="Actions for {{ $venue->name }}">@can('venues.delete')@unless($venue->trashed())<form class="inline-form" method="POST" action="{{ route('admin.venues.destroy',$venue) }}" data-confirm data-confirm-title="Archive {{ $venue->name }}?" data-confirm-text="Venues linked to Matches or Competitions cannot be archived. Existing schedules are preserved." data-confirm-button="Archive venue">@csrf @method('DELETE')<x-admin.icon-action icon="trash" label="Archive {{ $venue->name }}" variant="danger" type="submit" /></form>@else<span class="organizer-venue-archived-label">Archived</span>@endunless @endcan</div></td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="profile-empty profile-empty-inline organizer-venue-empty"><span class="organizer-venue-empty-icon">@include('admin.overview._icon', ['name' => 'building'])</span><strong>No venues yet</strong><span>This Organizer has no venue locations yet.</span></div></td></tr>
                    @endforelse
                </tbody>
            </table></div>
            <x-admin.pagination :paginator="$venues" noun="venues" />
        </section>
    @elseif($tab === 'subscriptions')
        @php
            $displaySubscription = $currentSubscription ?? $latestSubscription;
        @endphp
        <section class="profile-section organizer-subscriptions-section">
            <div class="profile-section-heading organizer-subscriptions-heading">
                <div><span class="eyebrow">Billing</span><h2>Subscription history</h2><p>Current package access and all subscription records for {{ $organizer->name }}.</p></div>
                @can('subscriptions.assign')
                    <a class="btn btn-primary organizer-assign-package-shortcut" href="#organizer-assign-package"><span>@include('admin.overview._icon', ['name' => 'plus'])</span>Assign package</a>
                @else
                    <span class="profile-readonly">Read only</span>
                @endcan
            </div>

            <section class="panel organizer-subscription-current-panel" aria-labelledby="organizer-current-subscription-title">
                <div class="panel-header organizer-subscription-panel-heading">
                    <span class="organizer-panel-icon">@include('admin.overview._icon', ['name' => 'card'])</span>
                    <div><h2 id="organizer-current-subscription-title">Current subscription status</h2><p>{{ $currentSubscription ? 'Package access currently available to this Organizer.' : 'No subscription currently grants package access.' }}</p></div>
                    <span class="badge {{ $subscriptionStatus['class'] }} organizer-subscription-status-badge">{{ $subscriptionStatus['label'] }}</span>
                </div>
                <div class="organizer-subscription-summary-grid">
                    <article class="organizer-subscription-summary-card"><span>@include('admin.overview._icon', ['name' => 'card']){{ $currentSubscription ? 'Current package' : 'Most recent package' }}</span><strong>{{ $displaySubscription?->package?->name ?? ($displaySubscription ? 'Package unavailable' : '—') }}</strong>@if($displaySubscription?->package?->group_key)<small>{{ \Illuminate\Support\Str::headline($displaySubscription->package->group_key) }}</small>@endif</article>
                    <article class="organizer-subscription-summary-card"><span>@include('admin.overview._icon', ['name' => 'calendar']){{ $currentSubscription ? 'Started' : 'Last started' }}</span><strong>{{ $displaySubscription?->started_at?->format('M j, Y') ?? '—' }}</strong></article>
                    <article class="organizer-subscription-summary-card"><span>@include('admin.overview._icon', ['name' => 'clock']){{ $currentSubscription ? 'Expires' : 'Last expiry' }}</span><strong>{{ $displaySubscription?->expires_at?->format('M j, Y') ?? ($displaySubscription ? 'No expiry date' : '—') }}</strong></article>
                </div>
            </section>

            @can('subscriptions.assign')
                <section class="panel organizer-assign-package-panel" id="organizer-assign-package" aria-labelledby="organizer-assign-package-title">
                    <div class="panel-header organizer-assign-package-heading">
                        <span class="organizer-panel-icon">@include('admin.overview._icon', ['name' => 'plus'])</span>
                        <div><h2 id="organizer-assign-package-title">Assign a package</h2><p>Choose an active package to grant access to {{ $organizer->name }}.</p></div>
                    </div>
                    @if(! $organizer->user || strtoupper((string) $organizer->user->status) !== 'ACTIVE')
                        <div class="organizer-assign-package-notice"><span>@include('admin.overview._icon', ['name' => 'badge'])</span><p>{{ $organizer->user ? 'The linked account must be active before it can receive a package.' : 'This Organizer needs a linked user account before a package can be assigned.' }}</p></div>
                    @elseif($assignablePackages->isEmpty())
                        <div class="organizer-assign-package-notice"><span>@include('admin.overview._icon', ['name' => 'badge'])</span><p>No active packages with configured limits are available to assign.</p></div>
                    @else
                        <form class="organizer-assign-package-form" method="POST" action="{{ route('admin.organizers.assign-package', $organizer) }}">
                            @csrf
                            <input type="hidden" name="return_to" value="{{ request()->fullUrl() }}">
                            <input type="hidden" name="replace_existing" value="0">
                            <div class="organizer-assign-package-fields">
                                <label class="organizer-assign-package-select" for="subscription_package_id"><span>Package</span><select class="select" id="subscription_package_id" name="subscription_package_id" required>
                                    <option value="">Select a package</option>
                                    @foreach($assignablePackages as $package)
                                        <option value="{{ $package->id }}" @selected((string) old('subscription_package_id') === (string) $package->id)>{{ $package->name }} · ${{ number_format((float) $package->price, 2) }} · {{ $package->duration_value }} {{ \Illuminate\Support\Str::plural($package->duration_unit, $package->duration_value) }}{{ $package->is_trial ? ' · Trial' : '' }}</option>
                                    @endforeach
                                </select></label>
                                <button class="btn btn-primary" type="submit"><span>@include('admin.overview._icon', ['name' => 'check'])</span>Assign package</button>
                            </div>
                            @error('subscription_package_id')<p class="organizer-assign-package-error">{{ $message }}</p>@enderror
                            @if($subscriptionToReplace)
                                <label class="organizer-replace-confirmation"><input type="checkbox" name="replace_existing" value="1" @checked(old('replace_existing')) required><span><strong>Replace {{ $subscriptionToReplace->package?->name ?? 'the existing package' }}</strong><small>Its current access will end and the selected package will start immediately.</small></span></label>
                                @error('replace_existing')<p class="organizer-assign-package-error">{{ $message }}</p>@enderror
                            @endif
                        </form>
                    @endif
                </section>
            @endcan

            <section class="panel profile-table-panel organizer-subscription-history-panel" aria-labelledby="organizer-subscription-history-title">
                <div class="panel-header organizer-subscription-history-heading"><div class="organizer-subscription-history-title"><span class="organizer-panel-icon">@include('admin.overview._icon', ['name' => 'layers'])</span><div><h2 id="organizer-subscription-history-title">Subscription records</h2><p>Most recent records appear first.</p></div></div><span class="content-count-pill">{{ number_format($subscriptionHistory->total()) }} {{ \Illuminate\Support\Str::plural('record', $subscriptionHistory->total()) }}</span></div>
                <div class="profile-table-wrap organizer-subscription-table-wrap"><table class="profile-table organizer-subscription-history-table">
                    <thead><tr><th>Package</th><th>Package group</th><th>Price snapshot</th><th>Multiple scoreboard devices</th><th>Set score after match completed</th><th>Custom bracket seeding</th><th>Status</th><th>Started</th><th>Expires</th></tr></thead>
                    <tbody>
                        @forelse($subscriptionHistory as $subscription)
                            @php
                                $subscriptionWasExpired = in_array($subscription->status, ['active', 'trialing'], true) && $subscription->expires_at?->isPast();
                                $subscriptionIsScheduled = in_array($subscription->status, ['active', 'trialing'], true) && $subscription->started_at?->isFuture();
                                $historyStatusLabel = $subscriptionWasExpired ? 'Expired' : ($subscriptionIsScheduled ? 'Scheduled' : \Illuminate\Support\Str::headline($subscription->status));
                                $historyStatusClass = $subscriptionWasExpired || $subscription->status === 'expired' ? 'badge-red' : (in_array($subscription->status, ['active', 'trialing'], true) ? ($subscription->status === 'trialing' || $subscriptionIsScheduled ? 'badge-gold' : 'badge-green') : ($subscription->status === 'pending_payment' ? 'badge-gold' : 'badge-muted'));
                            @endphp
                            <tr>
                                <td><strong>{{ $subscription->package?->name ?? 'Package unavailable' }}</strong><small>Subscription #{{ $subscription->id }}</small></td>
                                <td>{{ $subscription->package?->group_key ? \Illuminate\Support\Str::headline($subscription->package->group_key) : '—' }}</td>
                                <td>${{ number_format((float) $subscription->package_price, 2) }}</td>
                                <td>{{ $subscription->allow_multiple_scoreboard_devices ? 'Allowed' : 'Not allowed' }}</td>
                                <td>{{ $subscription->is_set_score_after_match_completed === null ? 'Not set' : ($subscription->is_set_score_after_match_completed ? 'Yes' : 'No') }}</td>
                                <td>{{ $subscription->allow_use_customize_bracket_seed === null ? 'Not set' : ($subscription->allow_use_customize_bracket_seed ? 'Yes' : 'No') }}</td>
                                <td><span class="badge {{ $historyStatusClass }}">{{ $historyStatusLabel }}</span>@if($subscriptionWasExpired)<small>Stored as {{ \Illuminate\Support\Str::headline($subscription->status) }}</small>@endif</td>
                                <td>{{ $subscription->started_at?->format('M j, Y') ?? '—' }}</td>
                                <td>{{ $subscription->expires_at?->format('M j, Y') ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="9"><div class="profile-empty profile-empty-inline organizer-subscription-empty"><span class="organizer-subscription-empty-icon">@include('admin.overview._icon', ['name' => 'card'])</span><strong>No subscription history</strong><span>This Organizer has no subscription records yet.</span></div></td></tr>
                        @endforelse
                    </tbody>
                </table></div>
                <x-admin.pagination :paginator="$subscriptionHistory" noun="subscription records" />
            </section>
        </section>
    @endif
    <section class="profile-admin-controls organizer-access-panel"><div class="panel"><div class="panel-header organizer-panel-heading"><span class="organizer-panel-icon">@include('admin.overview._icon', ['name' => 'shield'])</span><div><h2>Organizer access</h2><p>Control this account’s platform access.</p></div></div><div class="panel-body organizer-access-body"><div class="organizer-access-status"><span class="organizer-access-status-icon {{ $organizer->admin_blocked ? 'is-blocked' : '' }}">@include('admin.overview._icon', ['name' => $organizer->admin_blocked ? 'shield-off' : 'shield'])</span><div><strong>{{ $organizer->admin_blocked ? 'Access is blocked' : 'Account is active' }}</strong><span>{{ $organizer->admin_blocked ? 'Restore access to let this Organizer manage their workspace.' : 'This Organizer can access their CueBoard workspace.' }}</span></div></div>@if(auth()->user()->can('organizers.change_status') || auth()->user()->can('organizers.delete'))<div class="actions organizer-access-actions">@can('organizers.change_status')@if($organizer->admin_blocked)<form method="POST" action="{{ route('admin.organizers.unblock',$organizer) }}" data-confirm data-confirm-title="Restore Organizer access?" data-confirm-button="Unblock">@csrf<button class="btn" type="submit"><span>@include('admin.overview._icon', ['name' => 'unlock'])</span>Unblock Organizer</button></form>@else<form method="POST" action="{{ route('admin.organizers.block',$organizer) }}" data-confirm data-confirm-title="Block Organizer access?" data-confirm-text="Published competitions and existing records remain unchanged." data-confirm-button="Block">@csrf<button class="btn" type="submit"><span>@include('admin.overview._icon', ['name' => 'shield-off'])</span>Block Organizer</button></form>@endif @endcan @can('organizers.delete')<form method="POST" action="{{ route('admin.organizers.destroy',$organizer) }}" data-confirm data-confirm-title="Archive {{ $organizer->name }}?" data-confirm-text="Competitions, articles, and historical records remain stored." data-confirm-phrase="DELETE" data-confirm-button="Archive Organizer">@csrf @method('DELETE')<input type="hidden" name="return_to" value="{{ \App\Support\AdminNavigation::backUrl(request()) }}"><button class="btn btn-danger" type="submit"><span>@include('admin.overview._icon', ['name' => 'trash'])</span>Archive Organizer</button></form>@endcan</div>@endif</div></div></section>
</div>
@endsection
