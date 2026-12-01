# Game discipline API and scoring profiles

## Catalog

`GET /api/disciplines` is the canonical catalog. IDs 1–5 and their names are unchanged. New stable IDs are 6–13:

| ID | Name | Category | Slug | Scoring profile |
| ---: | --- | --- | --- | --- |
| 6 | 7-Ball | Pool | `7-ball` | rack based, race-to/best-of racks |
| 7 | Straight Pool (14.1 Continuous) | Pool | `straight-pool-14-1` | point target (`race_to` means points), one match unit |
| 8 | One Pocket | Pool | `one-pocket` | rack based, manually entered unit points; default unit target 8 |
| 9 | Bank Pool | Pool | `bank-pool` | rack based, manually entered unit points; default short 9-ball rack and target 5 |
| 10 | Chinese 8-Ball (Heyball) | Pool | `chinese-8-ball-heyball` | rack based, race-to/best-of racks |
| 11 | 6-Red Snooker | Snooker | `6-red-snooker` | frame based; profile records 6 reds |
| 12 | 10-Red Snooker | Snooker | `10-red-snooker` | frame based; profile records 10 reds |
| 13 | Shoot-Out Snooker | Snooker | `shoot-out-snooker` | timed-frame profile; 10 minute match, 15/10 second shot-clock metadata, blue-ball tie-break reason |

Each catalog row adds `scoring_profile` without changing existing response fields. Competition list/detail and match scoring responses return the same profile. The profile describes score representation and currently supported result entry; it is not a claim that all legal-shot rules are enforced.

## Ruleset decisions and limits

7-Ball has no single WPA rules entry and has variants. The selected profile is explicitly named **CueStandings 7-Ball Manual Result v1**. It means match officials apply the organizer's published competition rules and enter a rack winner; this API profile does not specify or enforce ball placement, pocket restrictions, break legality, or fouls. The competition rules text remains the event's authority. This avoids presenting one variant as universal.

Heyball catalog metadata identifies **WPA Rules of Heyball effective 2025-08-16**. Shoot-Out metadata identifies World Snooker Shoot Out and its event timing/tie-break values. The current backend does not run a live match clock, shot-clock countdown, extension, timeout foul, or blue-ball shot sequence. Shoot-Out results are manually entered frame points; a tied score can be completed only with `win_reason: "blue_ball_shootout"`. That value records an official's adjudication, it does not simulate the tie-break.

One Pocket and Bank Pool use manual unit-point entry and validate the selected rack winner against the entered points and configured target. Their pocket assignments, owed-ball/spotting state, called bank/cushion paths, and foul penalties are not tracked; generic shot logging is rejected for these disciplines. Straight Pool uses a non-negative manual point total and validates the target and winner; shot-by-shot 14-ball re-racking, called-ball validation, and negative foul deductions are not implemented, so generic shot logging is rejected. Red counts are exposed as profile metadata, but Snooker shot logging does not yet enforce discipline-specific red counts or a complete sequence of legal shots. Pool rack disciplines retain the existing generic rack/shot model.

Competition `scoring_options` is optional and nullable for backwards compatibility. One Pocket accepts `{"unit_target": 8}` (default 8). Bank Pool accepts `{"rack_variant":"short_9_ball","unit_target":5}` or `{"rack_variant":"full_15_ball","unit_target":8}`; choosing `full_15_ball` without a target selects 8. Targets can be overridden from 1–1000. Other disciplines reject these options. The options persist per Competition and are returned by competition and match-scoring resources.

## Match APIs

Existing routes remain in use:

- Organizer score state: `GET /api/organizer/matches/{match}/scoring`
- Start match: `POST /api/organizer/matches/{match}/start`
- Start next rack/frame: `POST /api/organizer/matches/{match}/units`
- Enter manual unit points: `PATCH /api/organizer/matches/{match}/units/{unit}/score`
- Complete a unit/result: `POST /api/organizer/matches/{match}/units/{unit}/complete`
- Record/undo a generic shot: `POST /api/organizer/matches/{match}/units/{unit}/shots` and `/shots/undo`
- Submit score adjustments: `POST /api/organizer/matches/{match}/score-draft`

The scoring response exposes `scoring_mode`, `scoring_profile`, `winning_target`, `maximum_units`, and the existing unit history. Straight Pool uses `race_to` as the point target; it is rejected unless `win_condition_type` is `race_to`. Its only unit is completed at or above that target and the chosen winner must lead the recorded points. One Pocket and Bank Pool require unit points and the configured unit target before rack completion. The selected winner must lead the unit score. Shoot-Out's tied frame requires the `blue_ball_shootout` reason. Public live/result resources add discipline profile and scoring options. The Reverb event remains unchanged and publishes the authoritative score revision and match score; clients resolve score units/profile from the competition or scoring-state resource already loaded for the match.

Shared quick-score links are intentionally rejected for point-target, timed-frame, and point-scored unit profiles because their plus/minus contract cannot represent those results. They remain supported for compatible rack/frame winner-only results.

### Rack finish classifications

The additive `2026_11_03_000001_add_finish_type_to_match_details` migration adds nullable `VARCHAR(32)` `match_details.finish_type` with no backfill. Normal completions remain `null`; the only accepted values are `break_and_run` and `runout`. These are optional fields on the existing unit-completion request, alongside the existing required `winner_id` and optional `win_reason`. A Break & Run requires `winner_id` to equal the unit's recorded `breaker_player_id`; no statistic is inferred from those IDs. Both values are restricted to a `Pool` competition whose configured scoring profile is rack based and has `unit_type: rack`: catalog IDs 1–4, 6, and 8–10. This includes One Pocket and Bank Pool, whose manual point/target validation remains in force. Straight Pool and all Snooker disciplines are excluded.

The match scoring resource exposes `finish_type` on `current_unit` and completed `history` items; a completion response also includes it on `completed_unit`. Public match details expose it in `unit_history`; public and live game-log unit details include it as well. Normal units serialize the field as `null`. The shared plus/minus API rejects `finish_type`; use the unit-completion endpoint to record a classification. A minus correction reopens the latest rack and clears its classification.

The current shot log does not prove a continuous, uninterrupted legal visit or validate every discipline's rules. The stored value is therefore an authorized Organizer/scorer declaration. It does not award a point or rack, affect winner selection, or change progression. No player-statistics API currently exposes comparable rack-finish counts; future counts can be derived from completed match details, winner ID, and `finish_type`.

### Immediate score adjustments

The Organizer `score-draft` and shared `shared-scoring/score` requests accept `expected_score_revision`, `idempotency_key`, and an `adjustments` array of `{player_id, action}` where `action` is `plus` or `minus`. A single adjustment is supported per request and can represent each click. The match lock serializes updates; the server checks the score revision and returns HTTP 409 for stale state. A retry with the same idempotency scope/key and same adjustment returns the current authoritative score without applying it twice. Refresh the scoring state after a 409, then submit the still-pending click against the new revision. The response includes `match_id`, `status`, `score`, `score_revision`, `winner_id`, `idempotent_replay`, and progression fields. The existing public `MatchScoreUpdated` event remains match-level and carries `event_version`, competition/match IDs, score revision, aggregate score, and update time.

Match `score_revision` is a stored monotonic version, not the sum of the scores. It advances when a unit completion or score-draft adjustment is committed. The Match socket event is emitted for score-changing completion of an eligible live/public Match and for accepted non-replayed score-draft adjustments; unit starts, manual point edits, shots, and shot undo do not change the aggregate Match score and do not emit this event. See `realtime-score-broadcasting.md` for the unchanged Match event contract and detailed dispatch conditions.

All completed match winners continue through the existing shared winner/progression service, league standings, public result readers and `MatchScoreUpdated` broadcast event. The existing latest-unit correction path remains available only while the match is still in progress. There is no match-level reopen endpoint; a completed match cannot be reopened through the current API.

## Frontend integration handoff

The frontend repository remains unchanged. Update its discipline selector to consume `GET /api/disciplines` as-is and use each row's canonical `id`, `name`, `slug`, `game_type`, `ruleset`, and `scoring_profile`. Preserve legacy IDs/names and stop maintaining a separate hard-coded discipline list. For competition create/edit, submit the exact catalog `name` and `game_type`; 7-Ball, Heyball, and Shoot-Out require the matching `ruleset` returned by the catalog. Point-target competitions must submit `win_condition_type: "race_to"` with a point total in `race_to`.

On match scoring, branch on `scoring_profile.mode` and `result_entry`, not just `game_type`: rack winner, frame points, point-target match score, manual unit points, or timed frame. Display Shoot-Out timing metadata as informational and provide an official-entered tie-break outcome; do not imply that server timers run. Disable shared quick scoring for the profiles the API rejects. Continue to consume current match results and Reverb events; the winner and progression contracts are unchanged.

## Persistence and backwards compatibility

The additive `2026_10_30_000001_add_scoring_options_to_competitions` migration adds a nullable JSON configuration; existing rows stay null and use profile defaults. The additive finish-type migration does not update old rows, so every existing match detail remains unclassified (`finish_type: null`). Existing records continue to resolve their profile from the unchanged discipline name. No old discipline ID, name, score, or match detail was changed.
