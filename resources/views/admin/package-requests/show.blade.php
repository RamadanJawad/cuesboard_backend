@extends('admin.layout')
@section('title', 'Package Request')
@section('content')
@php($requestedPackageName = $record->package_snapshot['name'] ?? $record->requestedPackage?->name ?? '—')
<div class="package-request-detail">
    <header class="request-detail-heading">
        <div class="request-detail-title">
            <div class="request-detail-eyebrow">Package requests</div>
            <div class="request-detail-title-row">
                <h1>Request <span>#{{ $record->id }}</span></h1>
                <span class="request-status-badge is-{{ $record->status }}"><span aria-hidden="true">@include('admin.overview._icon', ['name' => $record->status === 'approved' ? 'check' : ($record->status === 'rejected' ? 'close' : 'clock')])</span>{{ ucfirst($record->status) }}</span>
            </div>
            <p class="request-detail-meta"><span aria-hidden="true">@include('admin.overview._icon', ['name' => 'calendar'])</span>Requested {{ $record->created_at?->format('M j, Y · H:i') ?? '—' }}<span class="request-meta-divider" aria-hidden="true"></span><span class="request-read-state {{ $record->read_at ? 'is-read' : 'is-unread' }}">{{ $record->read_at ? 'Read' : 'Unread' }}</span></p>
        </div>
        <a class="request-back-link" href="{{ route('admin.package-requests.index') }}"><span aria-hidden="true">@include('admin.overview._icon', ['name' => 'arrow'])</span>Back to requests</a>
    </header>

    <div class="request-detail-grid">
        <div class="request-detail-primary">
            <section class="request-detail-card" aria-labelledby="request-information-title">
                <div class="request-card-heading">
                    <span class="request-card-icon" aria-hidden="true">@include('admin.overview._icon', ['name' => 'users'])</span>
                    <div>
                        <h2 id="request-information-title">Request details</h2>
                        <p>Account and package information captured for this request.</p>
                    </div>
                </div>

                <div class="request-person-card">
                    <span class="request-person-avatar" aria-hidden="true">@include('admin.overview._icon', ['name' => 'player'])</span>
                    <div class="request-person-copy">
                        <span>Requested by</span>
                        <strong>{{ $record->user?->name ?? 'Unavailable' }}</strong>
                        <small>{{ $record->user?->email ?? '—' }}</small>
                    </div>
                    <span class="request-person-id">Request #{{ $record->id }}</span>
                </div>

                <div class="request-detail-section">
                    <h3>Package at request time</h3>
                    @if($record->package_snapshot)
                        <div class="request-snapshot-grid">
                            <div class="request-snapshot-item"><span class="request-snapshot-icon" aria-hidden="true">@include('admin.overview._icon', ['name' => 'card'])</span><div><span>Package</span><strong>{{ $requestedPackageName }}</strong></div></div>
                            <div class="request-snapshot-item"><span class="request-snapshot-icon" aria-hidden="true">@include('admin.overview._icon', ['name' => 'badge'])</span><div><span>Price</span><strong>{{ isset($record->package_snapshot['price']) ? '$'.number_format((float) $record->package_snapshot['price'], 2) : '—' }}</strong></div></div>
                            <div class="request-snapshot-item"><span class="request-snapshot-icon" aria-hidden="true">@include('admin.overview._icon', ['name' => 'clock'])</span><div><span>Duration</span><strong>@if(isset($record->package_snapshot['duration_value'], $record->package_snapshot['duration_unit'])){{ $record->package_snapshot['duration_value'] }} {{ (int) $record->package_snapshot['duration_value'] === 1 ? \Illuminate\Support\Str::singular($record->package_snapshot['duration_unit']) : \Illuminate\Support\Str::plural($record->package_snapshot['duration_unit']) }}@else—@endif</strong></div></div>
                            <div class="request-snapshot-item"><span class="request-snapshot-icon" aria-hidden="true">@include('admin.overview._icon', ['name' => 'trophy'])</span><div><span>Competitions</span><strong>{{ $record->package_snapshot['number_of_competitions'] ?? '—' }}</strong></div></div>
                            <div class="request-snapshot-item"><span class="request-snapshot-icon" aria-hidden="true">@include('admin.overview._icon', ['name' => 'player'])</span><div><span>Players per competition</span><strong>{{ $record->package_snapshot['max_players_per_competition'] ?? '—' }}</strong></div></div>
                            <div class="request-snapshot-item"><span class="request-snapshot-icon" aria-hidden="true">@include('admin.overview._icon', ['name' => 'badge'])</span><div><span>Allow Multiple Scoreboard Devices</span><strong>{{ array_key_exists('allow_multiple_scoreboard_devices', $record->package_snapshot) ? ($record->package_snapshot['allow_multiple_scoreboard_devices'] ? 'Allowed' : 'Not allowed') : 'Not recorded' }}</strong></div></div>
                            <div class="request-snapshot-item"><span class="request-snapshot-icon" aria-hidden="true">@include('admin.overview._icon', ['name' => 'badge'])</span><div><span>Set Score After Match Completed</span><strong>{{ !array_key_exists('is_set_score_after_match_completed', $record->package_snapshot) ? 'Not recorded' : ($record->package_snapshot['is_set_score_after_match_completed'] === null ? 'Not set' : ($record->package_snapshot['is_set_score_after_match_completed'] ? 'Yes' : 'No')) }}</strong></div></div>
                            <div class="request-snapshot-item"><span class="request-snapshot-icon" aria-hidden="true">@include('admin.overview._icon', ['name' => 'trophy'])</span><div><span>Custom Bracket Seeding</span><strong>{{ !array_key_exists('allow_use_customize_bracket_seed', $record->package_snapshot) ? 'Not recorded' : ($record->package_snapshot['allow_use_customize_bracket_seed'] === null ? 'Not set' : ($record->package_snapshot['allow_use_customize_bracket_seed'] ? 'Yes' : 'No')) }}</strong></div></div>
                        </div>
                    @else
                        <div class="request-snapshot-unavailable"><span aria-hidden="true">@include('admin.overview._icon', ['name' => 'document'])</span>Request-time package details were not recorded for this request.</div>
                    @endif
                </div>

                <div class="request-detail-section request-record-section">
                    <h3>Review record</h3>
                    <dl class="request-record-grid">
                        <div><dt>Assigned package</dt><dd>{{ $record->subscription?->package?->name ?? '—' }}</dd></div>
                        <div><dt>Reviewed</dt><dd>{{ $record->reviewed_at?->format('M j, Y · H:i') ?? 'Not reviewed' }}</dd></div>
                        <div><dt>Reviewer</dt><dd>{{ $record->reviewer?->name ?? '—' }}</dd></div>
                        <div><dt>Current subscription</dt><dd>{{ $existingSubscription ? (($existingSubscription->package?->name ?? 'Package').' · '.$existingSubscription->status) : 'None' }}</dd></div>
                        <div class="request-record-organizer"><dt>Organizer</dt><dd>{{ $record->user?->organizer ? ($record->user->organizer->name ?: 'Incomplete profile').' (#'.$record->user->organizer->id.')' : 'None' }}</dd></div>
                        @if($record->rejection_reason)<div class="request-record-rejection"><dt>Rejection reason</dt><dd>{{ $record->rejection_reason }}</dd></div>@endif
                    </dl>
                </div>

                @can('package_requests.update')
                    <form class="request-read-form" method="POST" action="{{ route('admin.package-requests.read', $record) }}">@csrf @method('PATCH')<input type="hidden" name="read" value="{{ $record->read_at ? 0 : 1 }}"><button class="request-secondary-button" type="submit"><span aria-hidden="true">@include('admin.overview._icon', ['name' => $record->read_at ? 'eye-off' : 'check'])</span>Mark {{ $record->read_at ? 'unread' : 'read' }}</button></form>
                @endcan
            </section>
        </div>

        <aside class="request-review-column" aria-label="Request review">
            @if($record->status === 'pending' && auth()->user()->can('package_requests.update'))
                @can('subscriptions.assign')
                    <section class="request-workflow-card request-approve-card" aria-labelledby="approve-request-title">
                        <div class="request-card-heading">
                            <span class="request-card-icon is-gold" aria-hidden="true">@include('admin.overview._icon', ['name' => 'check'])</span>
                            <div><h2 id="approve-request-title">Approve &amp; assign</h2><p>Choose an active package for this organizer.</p></div>
                        </div>
                        <form class="request-workflow-form" method="POST" action="{{ route('admin.package-requests.approve', $record) }}">@csrf
                            <label for="subscription_package_id">Package to assign</label>
                            <select class="request-workflow-select" id="subscription_package_id" name="subscription_package_id" required><option value="">Select package</option>@foreach($packages as $package)<option value="{{ $package->id }}" @selected((string) old('subscription_package_id', $record->requested_package_id) === (string) $package->id)>{{ $package->name }}</option>@endforeach</select>
                            @if($existingSubscription)
                                <label class="request-replace-option"><input type="checkbox" name="replace_existing" value="1" @checked(old('replace_existing'))><span>Replace the current effective subscription</span></label>
                            @endif
                            <button class="request-primary-button" type="submit"><span aria-hidden="true">@include('admin.overview._icon', ['name' => 'check'])</span>Approve &amp; assign</button>
                        </form>
                    </section>
                @endcan

                <section class="request-workflow-card request-reject-card" aria-labelledby="reject-request-title">
                    <div class="request-card-heading">
                        <span class="request-card-icon is-red" aria-hidden="true">@include('admin.overview._icon', ['name' => 'close'])</span>
                        <div><h2 id="reject-request-title">Reject request</h2><p>Add a reason for the decision.</p></div>
                    </div>
                    <form class="request-workflow-form" method="POST" action="{{ route('admin.package-requests.reject', $record) }}">@csrf
                        <label for="reason">Rejection reason</label>
                        <textarea class="request-reason-field" id="reason" name="reason" required maxlength="2000">{{ old('reason') }}</textarea>
                        <button class="request-danger-button" type="submit"><span aria-hidden="true">@include('admin.overview._icon', ['name' => 'close'])</span>Reject request</button>
                    </form>
                </section>
            @else
                <section class="request-workflow-card request-review-state-card">
                    <div class="request-review-state-icon is-{{ $record->status }}" aria-hidden="true">@include('admin.overview._icon', ['name' => $record->status === 'approved' ? 'check' : ($record->status === 'rejected' ? 'close' : 'clock')])</div>
                    <span class="request-detail-eyebrow">Review status</span>
                    <h2>{{ $record->status === 'pending' ? 'Awaiting review' : 'Request '.strtolower($record->status) }}</h2>
                    <p>{{ $record->status === 'pending' ? 'This request is waiting for an administrator with review access.' : ($record->reviewed_at ? 'Reviewed '.$record->reviewed_at->format('M j, Y · H:i').($record->reviewer ? ' by '.$record->reviewer->name : '') : 'Review details are not available.') }}</p>
                </section>
            @endif
        </aside>
    </div>
</div>
@endsection
