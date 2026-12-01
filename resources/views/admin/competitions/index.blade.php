@extends('admin.layout')
@section('title', 'Competitions')
@section('content')
<div class="competitions-directory">
    <div class="page-heading competitions-heading">
        <div><div class="eyebrow">Platform management</div><h1>Competitions</h1><p>Tournaments and leagues across CueBoard. Open a competition to review it, or manage its Organizer workspace.</p></div>
        <div class="competitions-total"><span class="competitions-total-icon">@include('admin.overview._icon', ['name' => 'trophy'])</span><span><strong>{{ number_format($competitions->total()) }}</strong><small>competitions</small></span></div>
    </div>

    <section class="competitions-directory-panel" aria-label="Competition directory">
        <div class="competitions-directory-intro"><div><h2>Competition directory</h2><p>Browse platform tournaments and leagues with their Organizer and publication status.</p></div><span class="competitions-result-count">{{ number_format($competitions->total()) }} records</span></div>
        <form class="competitions-filter-toolbar" method="GET">
            <label class="competitions-search"><span>@include('admin.overview._icon', ['name' => 'search'])</span><input type="search" name="q" value="{{ request('q') }}" placeholder="Search competition name" aria-label="Search competitions"></label>
            <select class="select" name="type" aria-label="Filter by type"><option value="">All types</option><option value="tournament" @selected(request('type')==='tournament')>Tournaments</option><option value="league" @selected(request('type')==='league')>Leagues</option></select>
            <select class="select" name="status" aria-label="Filter by status"><option value="">All statuses</option><option value="draft" @selected(request('status')==='draft')>Draft</option><option value="published" @selected(request('status')==='published')>Published</option></select>
            <button class="btn btn-primary" type="submit">@include('admin.overview._icon', ['name' => 'search']) Filter</button>
            @if(request()->hasAny(['q','type','status']))<a class="btn competitions-clear-filter" href="{{ route('admin.competitions.index') }}">Clear</a>@endif
        </form>

        <div class="competitions-table-wrap"><table class="competitions-table">
            <thead><tr><th>Competition</th><th>Organizer</th><th>Type</th><th>Status</th><th>Created</th><th class="competitions-actions-heading">Actions</th></tr></thead>
            <tbody>
            @forelse($competitions as $competition)
                <tr>
                    <td data-label="Competition"><div class="competition-row-identity">
                        <a class="competition-row-cover" href="{{ route('admin.competitions.show',['competition'=>$competition,'return_to'=>request()->fullUrl()]) }}" aria-label="View {{ $competition->name }}">
                            @if($competition->cover)<img src="{{ $competition->cover }}" alt="" loading="lazy">@else<span class="competition-cover-fallback">@include('admin.overview._icon', ['name' => 'trophy'])</span>@endif
                        </a>
                        <span class="competition-row-copy"><a href="{{ route('admin.competitions.show',['competition'=>$competition,'return_to'=>request()->fullUrl()]) }}">{{ $competition->name ?: 'Untitled competition' }}</a><small>{{ $competition->discipline ?? 'Discipline not set' }}</small></span>
                    </div></td>
                    <td data-label="Organizer">@can('organizers.view')<a class="competition-organizer-identity" href="{{ $competition->organizer ? route('admin.organizers.show',['organizer'=>$competition->organizer,'return_to'=>request()->fullUrl()]) : '#' }}" @if(!$competition->organizer) aria-disabled="true" @endif>
                        <span class="competition-organizer-logo">@if($competition->organizer?->logo)<img src="{{ $competition->organizer->logo }}" alt="" loading="lazy">@else<span>{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($competition->organizer?->name ?: 'O',0,1)) }}</span>@endif</span>
                        <span class="competition-organizer-copy"><strong>{{ $competition->organizer?->name ?? 'Organizer unavailable' }}</strong><small>{{ $competition->organizer ? 'Organizer profile' : 'No linked Organizer' }}</small></span>
                    </a>@else<span class="competition-organizer-identity" aria-disabled="true"><span class="competition-organizer-copy"><strong>{{ $competition->organizer?->name ?? 'Organizer unavailable' }}</strong></span></span>@endcan</td>
                    <td data-label="Type"><span class="competition-type"><span class="competition-type-mark">@include('admin.overview._icon', ['name' => $competition->type === 'league' ? 'users' : 'trophy'])</span>{{ ucfirst($competition->type) }}</span></td>
                    <td data-label="Status"><span class="badge {{ $competition->status === 'published' ? 'badge-green' : 'badge-muted' }}"><span class="competition-status-dot"></span>{{ ucfirst($competition->status) }}</span></td>
                    <td data-label="Created"><span class="competition-created-date">{{ $competition->created_at?->format('M j, Y') ?? '—' }}</span></td>
                    <td class="competitions-actions-cell" data-label="Actions"><div class="admin-row-actions competition-row-actions" role="group" aria-label="Actions for {{ $competition->name }}">
                        @can('competitions.view')<a class="admin-row-action" href="{{ route('admin.competitions.show',['competition'=>$competition,'return_to'=>request()->fullUrl()]) }}" aria-label="View {{ $competition->name }}" title="View competition">@include('admin.overview._icon', ['name' => 'eye'])<span class="sr-only">View</span></a>@endcan
                        @if($competition->organizer)@can('organizers.impersonate')<form class="inline-form" method="POST" action="{{ route('admin.organizers.impersonate',$competition->organizer) }}">@csrf<button class="btn btn-primary competition-manage-button" type="submit" aria-label="Manage {{ $competition->name }} as Organizer" @disabled($competition->organizer->admin_blocked || $competition->organizer->user?->status !== 'ACTIVE')>@include('admin.overview._icon', ['name' => 'log-in'])<span>Manage</span></button></form>@endcan @endif
                        @can('competitions.delete')
                        <form class="inline-form" method="POST" action="{{ route('admin.competitions.destroy',$competition) }}" data-confirm data-confirm-title="Delete {{ $competition->name }}?" data-confirm-text="Deletion is refused when registrations or matches exist. Attached competition documents will also be removed." data-confirm-phrase="DELETE" data-confirm-button="Delete competition">@csrf @method('DELETE')<input type="hidden" name="return_to" value="{{ request()->fullUrl() }}"><button class="admin-row-action is-danger" type="submit" aria-label="Delete {{ $competition->name }}" title="Delete competition">@include('admin.overview._icon', ['name' => 'trash'])<span class="sr-only">Delete</span></button></form>
                        @endcan
                    </div></td>
                </tr>
            @empty
                <tr><td colspan="6"><div class="competitions-empty"><span class="competitions-empty-mark">@include('admin.overview._icon', ['name' => 'trophy'])</span><strong>No competitions found</strong><span>Try changing the search or filters.</span></div></td></tr>
            @endforelse
            </tbody>
        </table></div>
        <x-admin.pagination :paginator="$competitions" noun="competitions" />
    </section>
</div>
@endsection
