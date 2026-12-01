Cuesboard | A new package request has arrived.

Request: #{{ $record->id }}
User: {{ $record->user?->name ?? 'Unavailable' }}
Email: {{ $record->user?->email ?? 'Unavailable' }}
Requested package: {{ $snapshot['name'] ?? $record->requestedPackage?->name ?? 'Unavailable' }}
Requested at: {{ $record->created_at?->copy()->utc()->toDateTimeString() }} (UTC)
@if($snapshot)

Package details at request time:
Price: {{ $snapshot['price'] ?? '—' }}
Duration: {{ $snapshot['duration_value'] ?? '—' }} {{ $snapshot['duration_unit'] ?? '' }}
Competitions: {{ $snapshot['number_of_competitions'] ?? '—' }}
Players per competition: {{ $snapshot['max_players_per_competition'] ?? '—' }}
Allow Multiple Scoreboard Devices: {{ array_key_exists('allow_multiple_scoreboard_devices', $snapshot) ? ($snapshot['allow_multiple_scoreboard_devices'] ? 'Allowed' : 'Not allowed') : 'Not recorded' }}
Set Score After Match Completed: {{ !array_key_exists('is_set_score_after_match_completed', $snapshot) ? 'Not recorded' : ($snapshot['is_set_score_after_match_completed'] === null ? 'Not set' : ($snapshot['is_set_score_after_match_completed'] ? 'Yes' : 'No')) }}
Custom Bracket Seeding: {{ !array_key_exists('allow_use_customize_bracket_seed', $snapshot) ? 'Not recorded' : ($snapshot['allow_use_customize_bracket_seed'] === null ? 'Not set' : ($snapshot['allow_use_customize_bracket_seed'] ? 'Yes' : 'No')) }}
@endif

Review request: {{ $requestUrl }}

Cuesboard — The home of cue sports.
https://cuesboard.com
