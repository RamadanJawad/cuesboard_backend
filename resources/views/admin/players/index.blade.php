@extends('admin.layout')
@section('title', 'Players')
@section('content')
<div class="players-directory-page">
    <div class="page-heading players-directory-heading">
        <div>
            <div class="eyebrow">Users management / Players</div>
            <h1>Players</h1>
            <p>Review player profiles, verification and access across CueBoard.</p>
        </div>
        @can('users.create')<a class="btn btn-primary" href="{{ route('admin.users.create', ['profile_type' => 'player', 'return_to' => request()->fullUrl()]) }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
            Create Player
        </a>@endcan
    </div>

    @include('admin.partials.user-tabs')

    <section class="players-directory-overview" aria-label="Player account overview">
        <div class="players-overview-copy"><span>Directory overview</span><p>Choose a metric to filter the player list.</p></div>
        <div class="players-kpi-grid">
            @foreach([
                ['Total players', 'total', null, 'M12 20h9 M12 4h9 M4 9h2 M4 5h2 M4 13h2 M4 17h2 M12 9h9'],
                ['Verified', 'verified', 'verified', 'm5 12 4 4L19 6'],
                ['Blocked', 'blocked', 'blocked', 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM4.9 4.9l14.2 14.2'],
                ['Also organizers', 'organizer_accounts', 'organizer_accounts', 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M20 8v6 M23 11h-6'],
            ] as [$label, $key, $filterKey, $icon])
                <a class="players-kpi-card {{ $filter === $filterKey ? 'is-active' : '' }}" href="{{ route('admin.players.index', array_filter(['filter' => $filterKey, 'q' => request('q')], fn ($value) => $value !== null && $value !== '')) }}" @if($filter === $filterKey) aria-current="true" @endif>
                    <span class="players-kpi-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icon }}"/></svg></span>
                    <span class="players-kpi-content"><span class="players-kpi-label">{{ $label }}</span><strong class="players-kpi-value">{{ number_format($stats[$key]) }}</strong></span>
                    <span class="players-kpi-indicator" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m9 18 6-6-6-6"/></svg></span>
                </a>
            @endforeach
        </div>
    </section>

    <section class="players-directory-panel">
        <div class="players-list-heading">
            <div><h2>Player directory</h2><p>Search profiles and manage account access.</p></div>
            <span class="players-result-count"><strong>{{ number_format($players->total()) }}</strong> {{ \Illuminate\Support\Str::plural('player', $players->total()) }}</span>
        </div>
        <form class="players-search-toolbar" method="GET" role="search">
            @if($filter)<input type="hidden" name="filter" value="{{ $filter }}">@endif
            <label class="players-search-field" for="players-search">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
                <input id="players-search" name="q" value="{{ request('q') }}" placeholder="Search by player name or account email" aria-label="Search players">
            </label>
            <button class="btn btn-primary" type="submit">Search</button>
            @if(request('q') || $filter)<a class="btn" href="{{ route('admin.players.index') }}">Clear filters</a>@endif
        </form>

        <div class="players-table-wrap">
            <table class="players-table">
                <thead><tr><th>Player</th><th>Location</th><th>Ranks</th><th>Verification</th><th>Access</th><th>Actions</th></tr></thead>
                <tbody>
                @forelse($players as $player)
                    <tr>
                        <td data-label="Player">
                            <div class="players-table-identity">
                                <span class="players-table-avatar">
                                    @if($player->image)<img src="{{ $player->image }}" alt="">@else<span>{{ mb_substr($player->full_name ?: $player->user?->name ?: 'P', 0, 1) }}</span>@endif
                                </span>
                                <span class="players-table-copy"><strong>{{ $player->full_name ?: $player->user?->name }}</strong>@if($player->user?->organizer)<a class="badge badge-gold players-organizer-badge" href="{{ route('admin.organizers.show', ['organizer' => $player->user->organizer, 'return_to' => request()->fullUrl()]) }}">Also Organizer</a>@endif<span>{{ $player->user?->email }}</span></span>
                            </div>
                        </td>
                        <td data-label="Location"><div class="players-location-cell">
                            <span class="players-location-copy"><strong>{{ $player->city ?: 'City not set' }}</strong>@if($player->country)<x-admin.country-label :country="$player->country" class="players-country-label"/>@else<span class="players-cell-secondary players-country-label">Country not set</span>@endif</span>
                        </div></td>
                        <td data-label="Ranks"><strong>{{ $player->international_rank ? '#'.number_format($player->international_rank) : '—' }}</strong><span class="players-cell-secondary">CueBoard {{ $player->cue_rank ? '#'.number_format($player->cue_rank) : '—' }}</span><span class="players-cell-secondary">Billiards {{ $player->billiards_ranking ? '#'.number_format($player->billiards_ranking) : '—' }}</span></td>
                        <td data-label="Verification"><span class="badge {{ $player->verified_at ? 'badge-green' : '' }}">{{ $player->verified_at ? 'Verified' : 'Unverified' }}</span></td>
                        <td data-label="Access"><span class="badge {{ $player->admin_blocked ? 'badge-red' : 'badge-green' }}">{{ $player->admin_blocked ? 'Blocked' : 'Active' }}</span></td>
                        <td data-label="Actions">
                            <div class="admin-row-actions players-row-actions" role="group" aria-label="Actions for {{ $player->full_name ?: $player->user?->name }}">
                                @can('players.view')<x-admin.icon-action icon="eye" label="View {{ $player->full_name ?: $player->user?->name }}" :href="route('admin.players.show', ['player' => $player, 'return_to' => request()->fullUrl()])" />@endcan
                                @can('players.update')<x-admin.icon-action icon="edit" label="Edit {{ $player->full_name ?: $player->user?->name }}" :href="route('admin.players.edit', ['player' => $player, 'return_to' => route('admin.players.show', ['player' => $player, 'return_to' => request()->fullUrl()])])" />@endcan
                                @can('players.change_status')
                                @if($player->admin_blocked)
                                    <form class="inline-form" method="POST" action="{{ route('admin.players.unblock', $player) }}" data-confirm data-confirm-title="Restore player access?" data-confirm-text="{{ $player->full_name }} will be able to use Player operations again." data-confirm-button="Unblock">@csrf<x-admin.icon-action icon="unlock" label="Unblock {{ $player->full_name ?: $player->user?->name }}" variant="positive" type="submit" /></form>
                                @else
                                    <form class="inline-form" method="POST" action="{{ route('admin.players.block', $player) }}" data-confirm data-confirm-title="Block Player access?" data-confirm-text="This affects Player operations only. Their User account and Organizer access, if any, stay available." data-confirm-button="Block Player">@csrf<x-admin.icon-action icon="shield-off" label="Block {{ $player->full_name ?: $player->user?->name }}" variant="warning" type="submit" /></form>
                                @endif
                                @endcan
                                @can('players.delete')<form class="inline-form" method="POST" action="{{ route('admin.players.destroy', $player) }}" data-confirm data-confirm-title="Delete Player profile?" data-confirm-phrase="DELETE" data-confirm-button="Delete profile">@csrf @method('DELETE')<x-admin.icon-action icon="trash" label="Delete {{ $player->full_name ?: $player->user?->name }}" variant="danger" type="submit" /></form>@endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="players-empty-state"><span class="players-empty-mark"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg></span><strong>No players found</strong><span>Try a different name or email, or clear the current filters.</span></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <x-admin.pagination :paginator="$players" noun="players" />
    </section>
</div>
@endsection
