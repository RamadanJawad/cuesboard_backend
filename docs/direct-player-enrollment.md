# Organizer Direct Player Enrollment

Organizers can enroll existing Player Profiles when creating a Tournament or League and can add or remove participants while editing. These operations use the competition's existing `competition_registrations` records; there is no separate manual roster.

## Existing player search

Use the existing public `GET /api/players` endpoint. It accepts `search` (optional, maximum 120 characters) and performs a case-insensitive substring match on `players.full_name`. Pagination uses `page` (default 1) and `per_page` (default 12, maximum 50). Results preserve the existing `success` response envelope and `data` pagination object.

Each `data.data[]` player uses the Player Profile `id`, `full_name`, and `image` fields. Search excludes soft-deleted profiles, admin-blocked profiles, placeholder profiles, and profiles whose user account is not active or is a placeholder. This endpoint requires no authentication and does not expose email or linked user IDs.

```json
{
  "code": 200,
  "success": 1,
  "status": 1,
  "errors": null,
  "message": "Players retrieved successfully",
  "data": {
    "total": 1,
    "count": 1,
    "per_page": 12,
    "current_page": 1,
    "total_pages": 1,
    "last_page": 1,
    "data": [
      {
        "id": 12,
        "full_name": "Ahmed Hassan",
        "country": null,
        "city": "Cairo",
        "playing_status": "amateur",
        "bio": null,
        "social_links": {
          "website": null,
          "facebook": null,
          "instagram": null,
          "youtube": null
        },
        "image": null,
        "cover": null,
        "tournaments": 0,
        "leagues": 0,
        "wins": 0,
        "loses": 0,
        "international_rank": 0,
        "cue_rank": 0,
        "billiards_ranking": 0
      }
    ]
  }
}
```

The `id` above is a Player Profile ID. Do not send the linked user ID. For edit prepopulation, retrieve the current participants from `GET /api/competitions/{competition}/players`; the existing roster endpoint returns the same Player Profile IDs.

## Create with initial participants

Tournament and League creation reuse `POST /api/competitions`. Keep the existing required create fields. Add optional `player_ids`, an array of up to 500 distinct Player Profile IDs. Omission and `[]` both mean no initial direct enrollments.

The create request is multipart form data when sending the required cover image. Represent selected profiles as `player_ids[0]`, `player_ids[1]`, and so on. Example:

```text
type=tournament
status=draft
...existing required Tournament fields...
player_ids[0]=12
player_ids[1]=25
```

For a League, use the existing League fields (`type=league`, `season_name`, `match_days`, `match_frequency`, `break_weeks`, and other current required fields) with the same optional `player_ids` property.

Creation and initial enrollment execute in the existing competition transaction. An invalid/ineligible selected player, capacity failure, or database failure rolls back both the competition and its initial registrations. Successful create responses include `data.approved_players_count`, refreshed after registration persistence.

Successful response excerpt (the full `data` object contains the remaining existing competition detail fields):

```json
{
  "code": 201,
  "success": 1,
  "status": 1,
  "errors": null,
  "message": "Competition created successfully",
  "data": {
    "id": 101,
    "type": "tournament",
    "name": "Cairo Open",
    "max_players": 32,
    "approved_players_count": 2
  }
}
```

## Edit the roster

Tournament and League edits reuse `PATCH /api/competitions/{competition}`. Send explicit deltas:

```json
{
  "name": "Updated competition name",
  "player_ids_to_add": [48, 59],
  "player_ids_to_remove": [25]
}
```

Both arrays are optional, each supports up to 500 distinct Player Profile IDs, and additions and removals can be sent together. Empty arrays make no roster changes. Omitted roster fields leave the roster unchanged. Other supported competition settings can be sent in the same request. The backend computes the final approved roster size after removals and additions before applying changes.

The settings and roster update are one transaction. The operation rejects the whole request if any participant is invalid, already actively registered, not an approved current participant for removal, the resulting roster exceeds `max_players` or the linked subscription's player limit, or the competition roster is finalized. Unchanged registrations are not recreated. Removals transition the existing registration to `rejected`, preserving its registration and payment history.

The update response uses the same competition detail resource and its `data.approved_players_count` reflects the saved roster.

## Registration and payment semantics

Direct enrollment creates a `competition_registrations` row with `status=approved`, `registration_source=organizer_direct`, `approved_at`, and organizer review/audit fields. A corresponding `registration_status_history` row records the Organizer as `changed_by`. The normal player-driven registration continues to use the database default `registration_source=player` and its existing payment and approval flow.

For a paid competition, direct enrollment stores the competition's fee and currency snapshot and sets `payment_waived_at` and `payment_waived_by`. `payment_method` stays null. No Join Request, payment proof, payment method history, cash receipt, or payment link is created. Registration resources expose `registration_source`, `payment_waived`, and `payment_waived_at`; the API does not display a fabricated online payment method for a waived registration.

An Organizer registration detail includes fields like:

```json
{
  "status": "approved",
  "registration_source": "organizer_direct",
  "entry_fee_amount": "25.00",
  "currency": "GBP",
  "payment_waived": true,
  "payment_waived_at": "2026-11-26T10:00:00.000000Z",
  "payment_waived_by": 7,
  "payment_method": null
}
```

Approved registrations are the canonical participant source for counts, participant lists, player participation, fixture/bracket generation, and competition checks. Directly enrolled players are therefore eligible immediately, subject to competition roster lifecycle constraints.

## Removal and lifecycle limits

Additions/removals are allowed only while `process_status=waiting_registration`, before `is_match_generated` is set, and before any competition matches exist. This applies to both Tournament brackets and League fixtures. Organizer changes are rejected with HTTP 409 after that point.

Unpaid registrations and paid registrations explicitly marked as waived can be removed while the roster is open. A paid registration without the explicit waiver is rejected with HTTP 409 because CueArena does not have a configured refund workflow for this removal operation. User accounts, Player Profiles, payment proofs, and payment history are never deleted by roster removal.

## Participant retrieval

Use the existing `GET /api/competitions/{competition}/players?per_page=20&page=1` endpoint for both Tournaments and Leagues. It returns only approved registrations, paginated with a maximum `per_page` of 50. A player result contains `id` (Player Profile ID), `name`, `image`, `city`, `country`, `international_rank`, `cue_rank`, `billiards_ranking`, and `is_placeholder`. Removed registrations have status `rejected` and are excluded. Public access follows competition visibility; the owning Organizer can read the roster for their draft/private competition.

The roster pagination fields follow the existing pagination resource: `total`, `count`, `per_page`, `current_page`, `total_pages`, `last_page`, and `data`. Each `data[]` result uses `id` for the Player Profile ID and `name` for the display name.

## Errors

Validation errors use HTTP 422 with the standard CueArena error envelope; `errors` is an array of `{ "field": "...", "msg": "..." }`. Duplicate values, invalid profile IDs, and inactive/blocked profiles are validation errors. Competition/subscription capacity, existing active registration, finalized roster, and unsupported paid removal use HTTP 409 with `errors: null` and the conflict message. Unauthorized/non-owning Organizer requests return HTTP 403 and do not change participants.

## Placeholder players by name

Create accepts optional `player_names` (maximum 100 names); edit accepts optional `player_names_to_add` (maximum 100). Send names in the same request as existing Player Profile ID arrays to combine manual and registered players. Multipart create uses `player_names[0]`, `player_names[1]`, and so on. Edit uses a JSON string array:

```json
{
  "player_names_to_add": ["  أحمد   حسن  ", "Guest Player"]
}
```

Names are trimmed and consecutive whitespace is collapsed to one space. Unicode and Arabic are supported. Blank names, control characters, invalid Unicode, and names over 255 characters are rejected. Identical names are permitted and create separate player profiles.

### Create examples

Both competition types use `POST /api/competitions` with the existing create fields. Keep the request as multipart form data (the browser supplies the multipart boundary), and send one UUID `Idempotency-Key` whenever any `player_names[n]` field is present.

Tournament field excerpt:

```text
type=tournament
status=draft
format=single_elimination
player_ids[0]=48
player_names[0]=أحمد حسن
player_names[1]=Guest Player
```

League field excerpt (the existing League fields such as `season_name`, `match_days[n]`, `match_frequency`, `break_weeks`, `rounds`, and `points_system.*` are still required):

```text
type=league
status=draft
player_ids[0]=48
player_names[0]=أحمد حسن
player_names[1]=Guest Player
```

The `player_ids[n]` values are existing Player Profile IDs. The `player_names[n]` values are names to provision on final submission. Do not send the linked User ID, and do not call any endpoint while a name is being typed.

### Edit examples

Tournament and League use the same `PATCH /api/competitions/{competition}` JSON contract. To add new names, send `player_names_to_add`; to remove existing approved participants, send their Player Profile IDs in `player_ids_to_remove`. These fields can be combined in one atomic request:

```json
{
  "player_names_to_add": ["أحمد حسن", "Guest Player"],
  "player_ids_to_remove": [25]
}
```

The same body works for a Tournament or League while its roster is open. To remove a participant without adding anyone, send:

```json
{
  "player_ids_to_remove": [25]
}
```

Use a new UUID `Idempotency-Key` for each intentional edit that adds names. A removal-only edit does not require that header.

For every name, the backend creates an active placeholder User and Player profile with `is_placeholder=true`, an internal email under `placeholder.cuearena.invalid`, no password or sign-in token, and the Organizer's country when available. The synthetic namespace is reserved from registration, account email changes, and Organizer-created account provisioning. Placeholder profiles are excluded from global Player search/details, Home Player statistics and popular Players, Admin user/player lists and counts, invitation targets, Challenge creation/selection, and Article redirect-player selection. They remain visible in competition rosters, matches, fixtures, standings, and scoring.

Names are converted to the same official approved `competition_registrations` used by selected profile IDs. The source is `organizer_direct`; the standard status history and participation counters are updated. Paid entry uses the existing explicit waiver fields, with no simulated payment. Placeholder accounts receive no notification. Removing one follows the existing roster removal transition to `rejected`; the User and Player rows are retained.

## Retry safety

When `player_names` is non-empty on Create or `player_names_to_add` is non-empty on Edit, send `Idempotency-Key` (1–128 visible characters). Create keeps its existing optional key behavior for requests without names. Edit only records a key when supplied. The backend hashes the normalized full validated payload (including names and other competition fields/files), so a retry with the same key and payload does not create another competition or another placeholder. Reusing that key with a changed payload returns HTTP 409. Create keys are scoped to the Organizer; Edit keys are scoped to the Organizer and Competition. Use a new key for a new intentional operation.

Create and Edit success responses include the resulting approved `participants` list. Each entry contains `player_id` (Player Profile ID), `registration_id`, `name`, `image`, `is_placeholder`, `status`, `registration_source`, and `approved_at`. Public `GET /api/competitions/{competition}` keeps its existing detail shape.

Mutation response excerpt:

```json
{
  "code": 201,
  "success": 1,
  "status": 1,
  "errors": null,
  "message": "Competition created successfully",
  "data": {
    "id": 101,
    "approved_players_count": 1,
    "participants": [
      {
        "player_id": 42,
        "registration_id": 88,
        "name": "أحمد حسن",
        "image": null,
        "is_placeholder": true,
        "status": "approved",
        "registration_source": "organizer_direct",
        "approved_at": "2026-11-28T10:00:00.000000Z"
      }
    ]
  }
}
```

Create returns HTTP 201; Edit returns HTTP 200 with the same `data` resource. Validation failures return HTTP 422 with `errors` entries shaped as `{ "field": "player_names.0", "msg": "..." }`. A capacity or roster lifecycle conflict returns HTTP 409 with `errors: null` and the conflict in `message`.

## Postman

The existing Organizer APIs folder contains the existing create Tournament, create League, and update competition requests. It documents `player_names[n]`, `player_names_to_add`, and the `Idempotency-Key` header. Use the `competitionIdempotencyKey` collection variable, set a fresh UUID for each new operation, and keep it unchanged for retries. The existing Public APIs folder documents `is_placeholder` on the approved participant list. No duplicate listing or roster endpoint was added.
