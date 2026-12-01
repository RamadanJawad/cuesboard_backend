# Challenges V1 backend

Challenges are standalone player-versus-player matches. They are stored separately from `competitions`, `matches`, and competition `match_details`, so they do not progress brackets, affect league standings or official player history, or consume Organizer competition quota.

## Product and authorization rules

- An active authenticated user with an existing, unblocked Player Profile creates a Challenge. Player 1 is derived from that profile. The request cannot provide `creator_user_id`, `player_1_id`, or status.
- Player 2 must be a different, non-deleted Player Profile whose account is active and which is not blocked.
- Creation immediately persists `challenge_statuses = in_progress`. There is no invitation or acceptance state. The Challenge `started_at` records activation; a unit's `started_at` records play start.
- Public list, detail, score, and unit-history reads require no token. Authenticated participants can also read `/api/me/challenges`.
- Every scoring, cancellation, and deletion mutation checks `creator_user_id` against the authenticated User through `ChallengePolicy`. Player 2 and other users cannot manage the score or delete a Challenge. Admin or Organizer roles do not bypass creator ownership. A response's `can_manage` is informational and does not replace authorization.
- Only `in_progress` Challenges accept ordinary mutations. Completion and cancellation preserve the scoring history. Completed Challenges cannot be reopened or cancelled through V1 routes.
- The creator may delete Challenges in `in_progress`, `completed`, or `cancelled` state. Deletion soft-deletes only the Challenge root and leaves its status and scoring history unchanged; the status enum remains exactly `in_progress`, `completed`, `cancelled`.

## Persistence

Migration `2026_11_15_000002_create_challenges_tables` creates four Challenge-only tables:

| Table | Purpose |
| --- | --- |
| `challenges` | Immutable creator and participants, canonical discipline name, win configuration, ENUM status, score snapshots, revision, winner, lifecycle timestamps, and nullable `deleted_at` soft-delete timestamp. |
| `challenges_matches` | Individual racks/frames/games. `number_of_units_player_1/2` are cumulative unit wins through that row; `player_1_points/2` are points in that unit. A unique `(challenge_id, unit_number)` constraint prevents duplicate unit numbers. |
| `challenge_shots` | Shot history with the same `balls_potted`, `points_awarded`, foul, ball-type, visit, and idempotency semantics as `match_shots`. |
| `challenge_scoring_submissions` | Actor-scoped UUID idempotency, payload hash, expected revision, and correction/action audit data. |

`challenges.challenge_statuses` is a single enum column with exactly `in_progress`, `completed`, and `cancelled`; there is no status table or status-history table. The win-condition shape is validated in requests/services and with a MySQL check constraint: best-of has one positive odd `best_of` and null `race_to`, or race-to has one positive `race_to` and null `best_of`. Optional `scoring_options` are persisted for One Pocket and Bank Pool to retain the existing manual target and Bank Pool rack-variant behavior.

The app locks the Challenge root before loading or changing units, uses a transaction with retry attempts, and checks active units under that lock. The database also enforces unit-number and shot-number/idempotency uniqueness. SQLite feature tests verify behavior and constraints visible to SQLite; they do not establish production row-lock concurrency. Deployments should use the configured production database's transaction and row-lock support.

## Supported discipline catalog

Names and IDs come from `config/disciplines.php`; the API accepts the exact canonical `name` string. Challenge V1 permits rack-based Pool and frame-based Snooker profiles with the existing `race_to_or_best_of` target model.

| ID | Canonical name | Challenge unit/profile |
| ---: | --- | --- |
| 1 | 8-Ball (Eight Ball) | Pool rack |
| 2 | 9-Ball | Pool rack |
| 3 | 10-Ball | Pool rack |
| 4 | Blackball | Pool rack |
| 5 | Snooker | Snooker frame |
| 6 | 7-Ball | Pool rack; manual-officiated profile |
| 8 | One Pocket | Pool rack; manual unit points, default target 8 |
| 9 | Bank Pool | Pool rack; manual unit points, default target 5 |
| 10 | Chinese 8-Ball (Heyball) | Pool rack |
| 11 | 6-Red Snooker | Snooker frame |
| 12 | 10-Red Snooker | Snooker frame |

ID 7 Straight Pool is excluded because its profile is point-based and does not use normal rack/frame progression. ID 13 Shoot-Out Snooker is excluded because the current backend does not enforce its match and shot clocks. Neither row is removed from the global catalog. One Pocket and Bank Pool retain their existing manual point target validation. Generic shot logging remains unavailable for those two profiles, as it is in Match scoring. Profile metadata does not mean every discipline rule or legal-shot sequence is enforced.

## Shared scoring and win conditions

`WinConditionService::calculateFor()` holds the context-free target calculation shared by Competition Match and Challenge orchestration. `calculate(Competition)` still resolves the same Competition profile and scoring options and delegates to that helper. `DisciplineScoringRules` shares Pool/Snooker shot calculations, manual unit-winner checks, and entered Snooker frame-winner checks. `BreakSequenceRules` shares legacy break-format normalization and next-breaker selection. These helpers contain no Competition or Challenge persistence/authorization. Challenge orchestration owns its own authorization, persistence, completion, events, and notifications; it never calls `CompetitionMatchWinnerService`.

For a positive odd `best_of`, the winner target is `intdiv(best_of, 2) + 1` and maximum units equal `best_of`. For `race_to`, the winner target is the supplied unit count and maximum units are `2 * race_to - 1`. The Challenge score snapshot is the count of valid completed racks/frames won, not shot balls or points. A winning unit updates the unit result, cumulative counters, Challenge snapshot, score revision, winner, status, and `completed_at` in one transaction.

The first unit requires the creator to submit `breaker_player_id`. Later breakers are server-derived: `alternate_break` alternates from the prior breaker; `winner_break` uses the prior unit winner. The legacy input alias `alterante_break` is accepted and stored as `alternate_break`. A unit cannot start while another unit is active.

Snooker shots use the existing generic value map (red 1, yellow 2, green 3, brown 4, blue 5, pink 6, black 7). A foul requires caller-supplied penalty `foul_points` from 4 to 7, credited to the opponent. Pool shot logging records numbered balls potted but does not infer Pool unit points. Manual frame/unit scores cannot be mixed with existing shot history where reconstruction would be ambiguous. Undo removes the latest shot; Snooker frame points and visit numbering are rebuilt from remaining shot rows.

One Pocket and Bank Pool completion requires a non-tied manual point score, the selected winner to lead, and that winner to meet the profile's unit target. For 6-Red and 10-Red frames, if points are entered, both totals must be present, non-tied, and agree with the selected winner. Ordinary Snooker keeps the existing manual frame-point-or-winner behavior.

Score adjustments accept one `{player_id, action}` item per request. `plus` completes the active unit for that participant (and can open the next unit when prior history exists). `minus` removes the participant's latest credited win; it reopens that row if no later unit exists or marks it voided while keeping the row and its shots if later play exists. Scores and cumulative counters are recalculated from valid, non-voided history. Completed Challenge results cannot be corrected through this route.

## HTTP API

All responses use the repository envelope: `code`, `success`, `status`, `errors`, `message`, and `data`.

| Method and route | Access | Purpose |
| --- | --- | --- |
| `GET /api/challenges` | Public | Paginated list; optional `status`, canonical `discipline`, `player_id`, `per_page` (1–100), and `page`. In-progress items sort first. |
| `GET /api/challenges/{challenge}` | Public | Full authoritative detail and scoring state. |
| `GET /api/challenges/{challenge}/score` | Public | Aggregate score, revision, status, winner, and current unit. |
| `GET /api/challenges/{challenge}/units` | Public | Chronological units with shot history, including active and voided rows. |
| `GET /api/me/challenges` | Active Sanctum | Challenges created by or involving the user's Player Profile. |
| `POST /api/challenges` | Active Sanctum | Create immediately in progress. |
| `GET /api/challenges/{challenge}/scoring` | Creator Sanctum | Scoring workspace state. |
| `POST /api/challenges/{challenge}/units` | Creator Sanctum | Start the first unit or server-sequenced next unit. |
| `PATCH /api/challenges/{challenge}/units/{unit}/score` | Creator Sanctum | Set frame/manual-unit points. |
| `POST /api/challenges/{challenge}/units/{unit}/shots` | Creator Sanctum | Record a shot or foul. |
| `POST /api/challenges/{challenge}/units/{unit}/shots/undo` | Creator Sanctum | Undo the latest shot. |
| `POST /api/challenges/{challenge}/units/{unit}/complete` | Creator Sanctum | Complete a unit and possibly the Challenge. |
| `POST /api/challenges/{challenge}/score-adjustments` | Creator Sanctum | Apply one plus/minus correction. |
| `POST /api/challenges/{challenge}/cancel` | Creator Sanctum | Cancel an unfinished Challenge. |
| `DELETE /api/challenges/{challenge}` | Active creator Sanctum | Soft-delete a Challenge in any lifecycle status. Returns HTTP 200 with the standard response envelope and `data: null`; a repeat request or any later ordinary access returns 404. |

Delete requires an authenticated active account and the existing `manage` policy, which compares the Challenge's `creator_user_id` to the authenticated User. Participants, unrelated users, Admins, and Organizers without creator ownership receive 403; guests receive 401. The request accepts no ownership fields. The Challenge root row is locked inside a transaction before its `deleted_at` timestamp is set. Its status is not changed, and units, shots, correction history, scoring submissions/idempotency records, and scoring access records remain stored. Laravel SoftDeletes scopes hide deleted Challenges from public listings, My Challenges, model-bound detail/score/unit/scoring routes, and normal Challenge relationships/counts. Scoring operations take the same Challenge root lock and recheck that the row is not deleted inside their transaction, so an operation that wins the lock completes before deletion and later operations return 404.

Cancel and Delete are separate operations. `POST /api/challenges/{challenge}/cancel` remains creator-only and only applies to an in-progress Challenge; it changes the enum status to `cancelled` and leaves the Challenge visible in public history. `DELETE` is allowed for in-progress, completed, and cancelled Challenges; it sets `deleted_at`, hides the Challenge from ordinary APIs, and preserves its status and history. No `deleted` enum value or V1 restore endpoint is introduced.

Create request:

```json
{
  "player_2_id": 12,
  "discipline": "9-Ball",
  "win_condition_type": "best_of",
  "best_of": 5,
  "break_format": "alternate_break",
  "idempotency_key": "c43e07d5-a0b3-467f-8c9d-d4386d35af3f"
}
```

`scoring_options` is optional and only accepts `unit_target` for One Pocket and `unit_target`/`rack_variant` for Bank Pool; the full rack variant defaults to an 8-point target. The create response's `data` contains `challenge`, scoring profile/target, current unit/history, allowed actions, and `idempotent_replay`. Mutation requests carry `expected_score_revision` and `idempotency_key`; create needs the key but no expected revision. For example, the first unit request is:

```json
{
  "breaker_player_id": 11,
  "expected_score_revision": 0,
  "idempotency_key": "08c95ff5-f76f-48c7-b598-93d919d02a85"
}
```

For every accepted material mutation, the root `score_revision` increments once. A stale expected revision returns HTTP 409. A retry with the same authenticated actor, UUID, operation, and exact normalized payload returns current authoritative state with `idempotent_replay: true` and does not repeat the write. Reusing that UUID with a different operation, Challenge, or payload returns 409. Use a fresh UUID for a changed request. Ordinary validation errors return 422, missing authentication returns 401, and a non-creator mutation returns 403.

The `can_manage` response flag is computed for the viewer. Public reads and reconnect recovery do not depend on socket state: use `GET /api/challenges/{challenge}` or `/score` to get the latest committed revision.

## Reverb

Challenge events are separate from `MatchScoreUpdated`:

- Public channel: `challenge.{challenge_id}.scores`
- Broadcast alias: `challenge.score.updated` (Echo listener: `.challenge.score.updated`)
- Payload: `event_version`, `challenge_id`, `score_revision`, `player_1_score`, `player_2_score`, `challenge_statuses`, `winner_id`, `current_unit_id`, and `updated_at`.
- Soft deletion broadcasts `challenge.deleted` on the same public `challenge.{challenge_id}.scores` channel after the database commit. Its minimal payload is `{"event_version":1,"challenge_id":25,"deleted":true}`. It does not carry score correction or status-change semantics. Delivery errors are reported and do not undo the committed deletion; clients can also detect deletion through the authoritative REST 404.

The event is dispatched after a committed create or mutation. It covers unit start, point edit, shot/undo, completion, correction, and cancellation. Dispatch/queue exceptions are reported and do not roll back committed Challenge state. The channel contains no user email, token, or private account fields. On socket reconnect, refetch Challenge REST state and then apply only events with a newer revision.

Local Reverb uses the existing Reverb infrastructure. Configure `BROADCAST_CONNECTION=reverb`, Reverb app credentials and host/port/scheme, a public frontend Reverb key/host, and a running queue worker. The project defaults broadcast delivery to the `null` connection unless deployment configuration overrides it. Keep the Reverb secret server-side and restrict allowed origins in production. See [realtime-score-broadcasting.md](realtime-score-broadcasting.md) for the existing Match contract and infrastructure details.

Creation sends Player 2 a lightweight informational database notification where the existing notification queue is configured. This is not an invitation and has no accept/decline actions. Completion notification enqueueing follows the existing after-commit notification service and is not required for scoring success.

## Match compatibility

No Match route, Match event name/channel/payload, or Competition Match persistence table was repurposed. Match orchestration now calls the narrow shared scoring helpers for win conditions, discipline shot/result rules, and break sequencing; Competition's profile and scoring options continue to be resolved by the existing `calculate(Competition)` method. The Match `score_revision` and `match.score.updated` behavior are unchanged. `docs/realtime-score-broadcasting.md` was corrected to describe the existing Match revision and dispatch paths accurately.

## Verification and operational rollout

- Dedicated Challenge suite: `php artisan test tests/Feature/Challenges/ChallengeWorkflowTest.php` — 26 tests and 297 assertions passed, including creator-only deletion, all three allowed statuses, hidden reads, preserved history, and the deletion event contract.
- Match regression suites: `DisciplineScoringWorkflowTest` and `DisciplineCatalogProfileTest` — 35 tests and 389 assertions passed.
- Focused Tournament/League quick-create regression run: 31 of 32 tests passed. `QuickCreateLeagueDefaultsTest::test_quick_league_matches_can_be_scheduled_individually_with_duration_and_conflicts_checked` failed because its scheduled fixture date is before the current date/time. The Match regression suites above passed.
- The Challenge suite covers immediate/idempotent creation, public reads, eligibility and exclusions, Pool/Snooker shots/points, foul attribution, undo, score revisions, stale writes, both break formats, correction and recalculation, completion, cancellation, creator-only deletion in every lifecycle state, soft-delete visibility and history preservation, deletion event contract, and isolation from competition/player statistics.
- Production database row-lock behavior must be verified against the deployment database; in-memory SQLite does not establish cross-process concurrency behavior.

Deploy the additive migration with:

```sh
php artisan migrate --force
```

Then configure Reverb and the queue worker before enabling client subscriptions. Existing Match records are not migrated or rewritten. The Postman v2.1 export is updated at `postman/CueArena.postman_collection.json` with the 15-request Challenges folder (the original 14 requests are retained) and sample envelopes.
