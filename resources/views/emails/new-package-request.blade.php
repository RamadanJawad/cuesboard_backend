@extends('emails.layout')
@section('title', 'Cuesboard | New package request')
@section('content')
<p style="margin:0 0 12px;color:#6f1730;font-size:11px;font-weight:700;letter-spacing:2px;">PACKAGE REQUEST</p>
<h1 style="margin:0 0 18px;color:#241f21;font-size:28px;line-height:1.25;letter-spacing:-0.4px;">A new package request has arrived.</h1>
<p style="margin:0 0 16px;"><strong>Request:</strong> #{{ $record->id }}<br>
<strong>User:</strong> <bdi dir="auto">{{ $record->user?->name ?? 'Unavailable' }}</bdi><br>
<strong>Email:</strong> <bdi dir="ltr">{{ $record->user?->email ?? 'Unavailable' }}</bdi><br>
<strong>Requested package:</strong> <bdi dir="auto">{{ $snapshot['name'] ?? $record->requestedPackage?->name ?? 'Unavailable' }}</bdi><br>
<strong>Requested at:</strong> {{ $record->created_at?->copy()->utc()->toDateTimeString() }} (UTC)</p>
@if($snapshot)
<p style="margin:0 0 24px;"><strong>Package details at request time:</strong><br>
Price: <bdi dir="auto">{{ $snapshot['price'] ?? '—' }}</bdi><br>
Duration: <bdi dir="auto">{{ $snapshot['duration_value'] ?? '—' }} {{ $snapshot['duration_unit'] ?? '' }}</bdi><br>
Competitions: <bdi dir="auto">{{ $snapshot['number_of_competitions'] ?? '—' }}</bdi><br>
Players per competition: <bdi dir="auto">{{ $snapshot['max_players_per_competition'] ?? '—' }}</bdi><br>
Allow Multiple Scoreboard Devices: {{ array_key_exists('allow_multiple_scoreboard_devices', $snapshot) ? ($snapshot['allow_multiple_scoreboard_devices'] ? 'Allowed' : 'Not allowed') : 'Not recorded' }}<br>
Set Score After Match Completed: {{ !array_key_exists('is_set_score_after_match_completed', $snapshot) ? 'Not recorded' : ($snapshot['is_set_score_after_match_completed'] === null ? 'Not set' : ($snapshot['is_set_score_after_match_completed'] ? 'Yes' : 'No')) }}<br>
Custom Bracket Seeding: {{ !array_key_exists('allow_use_customize_bracket_seed', $snapshot) ? 'Not recorded' : ($snapshot['allow_use_customize_bracket_seed'] === null ? 'Not set' : ($snapshot['allow_use_customize_bracket_seed'] ? 'Yes' : 'No')) }}</p>
@endif
@include('emails.partials.button', ['url' => $requestUrl, 'label' => 'Review request'])
@endsection
