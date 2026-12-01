@extends('admin.layout')
@section('title', $competition->name)
@section('content')
<div class="competition-detail-page">
    <div class="page-heading">
        <div><div class="eyebrow">Competitions / Details</div><h1>{{ $competition->name }}</h1><p>{{ ucfirst($competition->type) }} · {{ ucfirst($competition->status) }}</p></div>
    </div>

    @if($competition->cover)
        <section class="competition-detail-cover" aria-label="Competition cover">
            <img src="{{ $competition->cover }}" alt="Cover image for {{ $competition->name }}">
            <div class="competition-detail-cover-shade"></div>
            <div class="competition-detail-cover-copy"><span class="badge">{{ ucfirst($competition->type) }}</span><h2>{{ $competition->name }}</h2><p>{{ collect([$competition->discipline, $competition->city])->filter()->join(' · ') }}@if($competition->country)<span class="competition-cover-country"><x-admin.country-label :country="$competition->country" class="is-on-image"/></span>@endif</p></div>
        </section>
    @endif

    <div class="detail-layout">
        <section class="panel">
            <div class="panel-header"><h2><span class="detail-heading-icon">@include('admin.overview._icon', ['name' => 'trophy'])</span>Competition information</h2></div>
            <div class="panel-body">
                <dl class="kv-list">
                    @foreach(['Organizer'=>$competition->organizer?->name,'Country'=>$competition->country?->name,'City'=>$competition->city,'Discipline'=>$competition->discipline,'Format'=>$competition->format,'Process status'=>$competition->process_status,'Start date'=>$competition->start_date?->format('M j, Y'),'End date'=>$competition->end_date?->format('M j, Y'),'Registration deadline'=>$competition->registration_deadline?->format('M j, Y'),'Primary venue'=>$competition->primaryVenue?->name,'Registrations'=>$competition->registrations_count,'Matches'=>$competition->matches_count,'Is featured'=>$competition->is_featured?'Yes':'No'] as $label=>$value)
                        <div><dt>{{ $label }}</dt><dd>@if($label === 'Country' && $competition->country)<x-admin.country-label :country="$competition->country"/>@else{{ $value ?: '—' }}@endif</dd></div>
                    @endforeach
                </dl>
                @if($competition->description)<p class="competition-description">{{ $competition->description }}</p>@endif
            </div>
        </section>
        <aside class="panel competition-management-panel">
            <div class="panel-header"><h2><span class="detail-heading-icon">@include('admin.overview._icon', ['name' => 'log-in'])</span>Manage as Organizer</h2></div>
            <div class="panel-body">
                <p class="detail-intro">Competition editing remains in the Organizer Dashboard. Start a secure, short-lived handoff to manage it as its owner.</p>
                @if($competition->organizer)
                @can('organizers.impersonate')<form method="POST" action="{{ route('admin.organizers.impersonate', $competition->organizer) }}" class="detail-action-form">@csrf<button class="btn btn-primary" type="submit" @disabled($competition->organizer->admin_blocked || $competition->organizer->user?->status !== 'ACTIVE')>Manage as Organizer</button></form>@endcan
                @else
                    <p class="badge badge-red">No available Organizer account</p>
                @endif
                @can('competitions.delete')<form method="POST" action="{{ route('admin.competitions.destroy', $competition) }}" data-confirm data-confirm-title="Delete {{ $competition->name }}?" data-confirm-text="Deletion is refused when match or registration history exists." data-confirm-phrase="DELETE" data-confirm-button="Delete Competition">
                    @csrf @method('DELETE')<input type="hidden" name="return_to" value="{{ \App\Support\AdminNavigation::backUrl(request()) }}"><button class="btn btn-danger" type="submit">@include('admin.overview._icon', ['name' => 'trash']) Delete Competition</button>
                </form>@endcan
            </div>
        </aside>
    </div>
</div>
@endsection
