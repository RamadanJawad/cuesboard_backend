# League fixture generation and scheduling

## Roster finalization and generation

Creating a League only creates the competition record. It leaves `process_status` at `waiting_registration`, `is_match_generated` false, and creates no matches. Registration and approval remain open until the existing Organizer League **Generate fixtures** action finalizes the roster and starts the League.

The authenticated endpoint remains `POST /api/organizer/matches/generate`. The backend locks the competition row inside a transaction, then reads approved registrations with active, non-deleted, non-blocked Player profiles in stable approval order. It requires at least two eligible Players. Registration, approval, invitation changes, and fixture generation lock the same competition row, so a roster update cannot race past finalization. The match rows and League state commit together. A scheduling or persistence error rolls the entire operation back. On success, `is_match_generated` becomes true and the schema-supported `process_status` becomes `in_progress`; this is the League start state. Registration and approval are then closed, and retries cannot insert another set. The database also enforces a unique `(competition_id, match_number)` key.

The `competitions.rounds` field is retained as configured. The current League form derives it from `max_players` as a fixture-round count for the capacity, not as a number of round-robin cycles. At generation, fixture rounds are derived from the actual roster: even rosters use `players - 1`; odd rosters use `players` with one rest player per round. A single complete cycle therefore creates 45 matches across 9 rounds for 10 Players, 28 across 7 for 8, and 21 across 7 for 7. `max_players` and `rounds` are not rewritten. The current schema has no separate structured cycles/legs field, and the existing League generator creates one pairing per opponent pair; repeated cycles are not represented by the current API contract.

Quick Create must explicitly request unscheduled fixtures after the organizer finalizes the roster:

```json
{
  "competition_id": 123,
  "schedule_matches": false
}
```

`schedule_matches` is optional and League-only. It must be a boolean. Omitted or `true` retains the existing Normal League behavior and automatically schedules fixtures from the configured daily schedule. The backend does not infer Quick Create from omitted fields and does not add a `creation_mode` field to `POST /api/competitions`.

The endpoint generates all approved-player pairings using the deterministic round-robin rotation. Odd rosters have a rest player each round; no synthetic BYE match is stored. Fixtures start in `ready` status with zero scores and no winner.

The `201` response keeps the existing envelope and keys: `data.competition_id`, `data.schedule`, and `data.matches`. `data.schedule.participant_count` and `data.schedule.organizational_rounds` report the actual finalized roster and generated fixture-round counts. In unscheduled mode, it also includes `generation_mode`, `timezone`, `estimated_match_duration_minutes` (`null`), `total_match_count`, `scheduled_match_count` (`0`), `unscheduled_match_count`, `unscheduled_bye_count` (`0`), `available_slot_count` (`0`), and `timestamps_are_planned` (`false`). Match records preserve their existing resource keys; `status` is `ready`, and `scheduled_at`, `started_at`, `finished_at`, `venue_id`, and `table_number` are `null`.

The existing organizer detail endpoint `GET /api/organizer/competitions/{competition}` now also exposes `data.registration_open`, `data.eligible_approved_players_count`, `data.is_match_generated`, `data.has_started`, `data.can_generate_fixtures`, `data.expected_fixture_round_count`, `data.expected_fixture_match_count`, `data.generated_round_count`, and `data.generated_match_count`. Expected counts are populated only while fixtures can be generated; generated counts are populated after generation. The existing `data.process_status` and `data.registration_status_counts` remain. `registration_open` reflects the published, visible registration window and lifecycle state; invite-only Leagues remain open to invited Players. `can_generate_fixtures` requires a waiting round-robin League with at least two eligible approved Players and no generated matches. Public player detail retains the existing per-viewer `data.viewer_registration_eligibility` result.

Generation validation errors use the existing `422` response envelope and `errors` entries with `field` and `msg`. The common `competition_id` messages are “At least two approved Players are required to generate League fixtures.”, “Matches have already been generated for this competition.”, and “Matches can only be generated while the competition is waiting for registration.” An organizer who does not own the League receives `404` from the owner-scoped lookup.

## Match list and individual scheduling

Unscheduled fixtures are included in the Organizer Matches list and can be selected with `GET /api/organizer/matches?schedule_state=unscheduled`. The existing list fields make the state explicit: `status: "ready"` and `scheduled_at: null`. Pagination and other filters are unchanged.

The existing per-match endpoint is `PUT /api/organizer/matches/{match}/schedule`:

```json
{
  "venue_id": 42,
  "table_number": 2,
  "scheduled_at": "2026-11-02 13:00:00",
  "duration_minutes": 60
}
```

The existing keys `venue_id`, `table_number`, and `scheduled_at` remain required. `duration_minutes` is optional, integer `1..720`: omit it when the Competition has a valid `estimated_match_value` and `estimated_match_type`; supply it for Quick Create competitions that have no duration estimate so the backend can persist the planned end and validate table overlaps. When a Competition estimate is configured, a supplied per-match duration must match it. The Competition timezone is required to interpret local date/time input. If both `first_match_time` and `checkout_time` are configured, the match must fit inside that daily window; both may be left empty for per-match scheduling without a shared daily window. An active venue assigned to the Competition and a table within that venue's capacity are still required.

Scheduling or rescheduling only updates venue, table, and planned schedule timestamps. It keeps competition, participants, round, scores, and result fields intact. Existing organizer ownership checks and overlapping table conflict validation remain in force.

## Frontend integration

The frontend should keep the selected Quick Create flow in local navigation/state and send `schedule_matches: false` when the organizer invokes the existing fixture-generation action. Keep the current request for Normal League creation. Do not infer the mode from missing dates or times. For confirmation UI, use `eligible_approved_players_count`, `can_generate_fixtures`, `expected_fixture_round_count`, and `expected_fixture_match_count`; after generation use `generated_round_count` and `generated_match_count`. Use `process_status` (`waiting_registration`, `in_progress`, `completed`) and `is_match_generated` to display lifecycle state. Do not use configured `rounds` as the generated round count.

The Matches screen can label a fixture unscheduled when `scheduled_at` is `null`; it already has a supported `schedule_state=unscheduled` filter. When the competition has no estimated duration, the schedule dialog must collect a per-match duration and send `duration_minutes`. When no Competition timezone is configured, prompt the organizer to set one in the Competition/profile before scheduling. No database migration is required: match scheduling columns are already nullable, and the unique per-competition match-number constraint already exists.
