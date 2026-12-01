@extends('admin.layout')
@section('title', 'Overview')
@section('content')
<div class="overview-page">
    <div class="overview-heading">
        <div>
            <div class="eyebrow">CueBoard · Platform administration</div>
            <h1>Platform Overview</h1>
            <p>A clear view of platform scale, subscription operations, and work that needs attention.</p>
        </div>
        <div class="overview-date"><span class="overview-date-mark">{{ $referenceTime->format('d') }}</span><span><strong>{{ $referenceTime->format('F Y') }}</strong><small>Current overview</small></span></div>
    </div>

    <section class="overview-section overview-kpi-section" aria-label="Platform statistics">
        <div class="overview-kpi-grid">
            @foreach($platformKpis as $kpi)
                <article class="overview-kpi-card tone-{{ $kpi['tone'] }}">
                    <div class="overview-kpi-top"><span class="overview-icon">@include('admin.overview._icon', ['name' => $kpi['icon']])</span><span class="overview-kpi-accent" aria-hidden="true"></span></div>
                    <div class="overview-kpi-value">{{ number_format($kpi['value']) }}</div>
                    <div class="overview-kpi-label">{{ $kpi['label'] }}</div>
                </article>
            @endforeach
        </div>
    </section>

    <section class="overview-section" aria-labelledby="attention-heading">
        <div class="overview-section-heading"><div><div class="eyebrow">Operational focus</div><h2 id="attention-heading">Needs Attention</h2></div><span class="overview-section-note">Items requiring a timely look</span></div>
        <div class="overview-attention-grid">
            @foreach($attentionItems as $attention)
                @if(isset($attention['url']))<a class="overview-attention-card tone-{{ $attention['tone'] }}" href="{{ $attention['url'] }}">@else<div class="overview-attention-card tone-{{ $attention['tone'] }}">@endif
                    <span class="overview-attention-icon">@include('admin.overview._icon', ['name' => $attention['icon']])</span>
                    <span class="overview-attention-copy"><strong>{{ $attention['label'] }}</strong><small>{{ $attention['detail'] }}</small></span>
                    <span class="overview-attention-value">{{ number_format($attention['value']) }}</span>
                    @if(isset($attention['url']))<span class="overview-attention-arrow" aria-hidden="true">@include('admin.overview._icon', ['name' => 'arrow'])</span>@endif
                @if(isset($attention['url']))</a>@else</div>@endif
            @endforeach
        </div>
    </section>

    <section class="panel overview-panel overview-subscriptions" aria-labelledby="subscription-heading">
        <div class="overview-panel-heading">
            <div class="overview-panel-title"><span class="overview-heading-icon">@include('admin.overview._icon', ['name' => 'card'])</span><div><div class="eyebrow">Commercial operations</div><h2 id="subscription-heading">Subscription Overview</h2></div></div>
            <span class="overview-readonly">Read only</span>
        </div>
        <div class="overview-subscription-summary">
            @foreach($subscriptionSummary as $metric)
                <div class="overview-summary-metric tone-{{ $metric['tone'] }}"><span class="overview-summary-dot"></span><span class="overview-summary-label">{{ $metric['label'] }}</span><strong>{{ number_format($metric['value']) }}</strong></div>
            @endforeach
        </div>
        @can('subscriptions.view')<div class="overview-table-heading"><div><h3>Recent Subscriptions</h3><p>Latest records, with their stored price snapshot</p></div></div>
        <div class="table-wrap overview-table-wrap">
            <table class="overview-table">
                <thead><tr><th>User</th><th>Package</th><th>Package Price</th><th>Status</th><th>Expiration</th></tr></thead>
                <tbody>
                @forelse($recentSubscriptions as $subscription)
                    @php
                        $displayStatus = $subscription->status;
                        if (in_array($subscription->status, ['active', 'trialing'], true)) {
                            if ($subscription->expires_at && $subscription->expires_at->lte($referenceTime)) {
                                $displayStatus = 'expired';
                            } elseif (! $subscription->started_at || ! $subscription->expires_at) {
                                $displayStatus = 'dates_unavailable';
                            } elseif ($subscription->started_at->gt($referenceTime)) {
                                $displayStatus = 'not_started';
                            }
                        }
                        $statusClass = match ($displayStatus) {
                            'active' => 'badge-green',
                            'trialing' => 'badge-gold',
                            'pending_payment' => 'badge-maroon',
                            'expired' => 'badge-red',
                            'cancelled' => 'badge-muted',
                            default => 'badge-muted',
                        };
                        $userName = $subscription->user?->name ?? 'User unavailable';
                        $userInitials = collect(preg_split('/\s+/', trim($userName)))->filter()->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
                    @endphp
                    <tr>
                        <td><div class="overview-identity"><span class="overview-avatar">{{ $userInitials ?: 'U' }}</span><span><strong>{{ $userName }}</strong><small>{{ $subscription->user?->email ?? '—' }}</small></span></div></td>
                        <td><strong>{{ $subscription->package?->name ?? 'Package unavailable' }}</strong>@if($subscription->package?->group_key)<small class="overview-secondary">{{ str_replace('_', ' ', ucfirst($subscription->package->group_key)) }}</small>@endif</td>
                        <td><strong class="overview-price">${{ number_format((float) $subscription->package_price, 2, '.', ',') }}</strong><small class="overview-secondary">Price snapshot · USD</small></td>
                        <td><span class="badge {{ $statusClass }}">{{ str($displayStatus)->replace('_', ' ')->title() }}</span></td>
                        <td>{{ $subscription->expires_at?->format('M j, Y') ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="overview-empty"><span class="overview-empty-icon">@include('admin.overview._icon', ['name' => 'card'])</span><strong>No subscriptions yet</strong><span>Subscription records will appear here when they are created.</span></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @endcan
    </section>

    <section class="overview-preview-grid" aria-label="Recent platform activity">
        @can('content.view')<article class="panel overview-panel overview-preview-panel">
            <div class="overview-panel-heading">
                <div class="overview-panel-title"><span class="overview-heading-icon tone-gold">@include('admin.overview._icon', ['name' => 'document'])</span><div><div class="eyebrow">Editorial review</div><h2>Pending Articles</h2></div></div>
                @can('content.view')<a class="overview-text-link" href="{{ route('admin.content.index', ['status' => 'pending_review']) }}">Review queue <span aria-hidden="true">→</span></a>@endcan
            </div>
            <div class="overview-compact-list">
                @forelse($pendingArticles as $article)
                    @can('content.view')<a class="overview-article-row" href="{{ route('admin.content.articles.show', $article) }}">
                        <span class="overview-row-mark">@include('admin.overview._icon', ['name' => 'document'])</span>
                        <span class="overview-row-content"><strong>{{ $article->title ?: 'Untitled article' }}</strong><small>{{ $article->category?->name ?? 'Uncategorized' }} <span class="overview-row-separator">·</span> {{ $article->organizer?->name ?? 'Organizer unavailable' }}</small></span>
                        <span class="overview-row-meta"><span class="badge badge-gold">Pending</span><small>{{ $article->submitted_at?->format('M j') ?? '—' }}</small></span>
                    </a>@else<div class="overview-article-row">
                        <strong>{{ $article->title ?: 'Untitled article' }}</strong>
                    </div>@endcan
                @empty
                    <div class="overview-empty overview-empty-compact"><span class="overview-empty-icon">@include('admin.overview._icon', ['name' => 'document'])</span><strong>Review queue is clear</strong><span>No articles are awaiting moderation.</span></div>
                @endforelse
            </div>
        </article>@endcan

        @can('users.view')<article class="panel overview-panel overview-preview-panel">
            <div class="overview-panel-heading">
                <div class="overview-panel-title"><span class="overview-heading-icon tone-maroon">@include('admin.overview._icon', ['name' => 'users'])</span><div><div class="eyebrow">Platform accounts</div><h2>Recent Users</h2></div></div>
                @can('users.view')<a class="overview-text-link" href="{{ route('admin.users.index') }}">All users <span aria-hidden="true">→</span></a>@endcan
            </div>
            <div class="overview-compact-list">
                @forelse($recentUsers as $user)
                    @php
                        $nameParts = collect(preg_split('/\s+/', trim($user->name)))->filter();
                        $initials = $nameParts->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
                        $profileLabels = collect([$user->player ? 'Player' : null, $user->organizer ? 'Organizer' : null])->filter()->implode(' · ');
                    @endphp
                    @can('users.view')<a class="overview-user-row" href="{{ route('admin.users.show', $user) }}">
                        <span class="overview-avatar">{{ $initials ?: 'U' }}</span>
                        <span class="overview-row-content"><strong>{{ $user->name }}</strong><small>{{ $user->email }}</small></span>
                        <span class="overview-user-meta"><span class="overview-type">{{ ucfirst($user->type) }}</span>@if($profileLabels)<small>{{ $profileLabels }}</small>@endif</span>
                        <span class="badge {{ $user->status === 'ACTIVE' ? 'badge-green' : 'badge-red' }}">{{ ucfirst(strtolower($user->status)) }}</span>
                    </a>@else<div class="overview-user-row"><strong>{{ $user->name }}</strong><small>{{ $user->email }}</small></div>@endcan
                @empty
                    <div class="overview-empty overview-empty-compact"><span class="overview-empty-icon">@include('admin.overview._icon', ['name' => 'users'])</span><strong>No user accounts yet</strong><span>New platform users will appear here.</span></div>
                @endforelse
            </div>
        </article>@endcan
    </section>

    @can('organizers.impersonate')<section class="panel overview-panel overview-sessions" aria-labelledby="sessions-heading">
        <div class="overview-panel-heading">
            <div class="overview-panel-title"><span class="overview-heading-icon tone-ink">@include('admin.overview._icon', ['name' => 'shield'])</span><div><div class="eyebrow">Secure delegated access</div><h2 id="sessions-heading">Organizer Access Sessions</h2><p>Admin access stays active until it is ended or revoked.</p></div></div>
            <span class="overview-session-count">{{ number_format($activeImpersonationsCount) }} <span>available</span></span>
        </div>
        @if($activeImpersonations->isNotEmpty())
            <div class="overview-session-list">
                @foreach($activeImpersonations as $handoff)
                    @php
                        $organizerName = $handoff->targetOrganizer?->name ?? 'Organizer unavailable';
                        $organizerInitial = mb_strtoupper(mb_substr(trim($organizerName), 0, 1));
                    @endphp
                    <div class="overview-session-row">
                        <span class="overview-avatar overview-avatar-session">{{ $organizerInitial ?: 'O' }}</span>
                        <span class="overview-row-content"><strong>{{ $organizerName }}</strong><small>{{ $handoff->consumed_at ? ($handoff->session_expires_at ? 'Expires '.$handoff->session_expires_at->format('M j, Y · H:i') : 'Active until ended') : 'Handoff code expires '.$handoff->expires_at?->format('M j, Y · H:i') }}</small></span>
                        <span class="badge {{ $handoff->consumed_at ? 'badge-green' : 'badge-gold' }}">{{ $handoff->consumed_at ? 'In use' : 'Waiting for handoff' }}</span>
                        <form method="POST" action="{{ route('admin.impersonations.revoke', $handoff) }}" data-confirm data-confirm-title="Revoke this Organizer session?" data-confirm-text="The temporary access token will stop working immediately." data-confirm-button="Revoke session">@csrf<button class="btn btn-small btn-danger" type="submit">Revoke</button></form>
                    </div>
                @endforeach
            </div>
        @else
            <div class="overview-empty overview-session-empty"><span class="overview-empty-icon">@include('admin.overview._icon', ['name' => 'shield'])</span><strong>No active access sessions</strong><span>There are no waiting or active Organizer sessions right now.</span></div>
        @endif
    </section>@endcan
</div>
@endsection
