# Organizer package requests and subscriptions

## Workflow and permissions

An authenticated active account can submit `POST /api/package-requests` with `{ "requested_package_id": 4 }` for an active catalog package. The response is 201. One pending request per user is allowed; another returns 422. `GET /api/me/package-requests` returns only the caller's requests. The administrator lists requests with `GET /api/admin/package-requests` (optional `status=pending|approved` and `read=0|1`); `subscriptions.view` permission is required. `PATCH /api/admin/package-requests/{id}/read` accepts `{ "read": true }` or `false`; read state is independent of approval.

An administrator or management user with `subscriptions.assign` grants any package with configured positive limits (including an inactive catalog package) using:

```http
POST /api/admin/package-requests/12/approve
Content-Type: application/json

{ "subscription_package_id": 7, "replace_existing": false }
```

The selected package can differ from `requested_package_id`. A successful 200 response is:

```json
{
  "code": 200, "status": 1, "errors": null, "message": "Package request approved",
  "data": {
    "id": 12, "user_id": 10, "requested_package_id": 4, "assigned_package_id": 7,
    "organizer_id": 15, "status": "approved", "read_at": null,
    "subscription": {
      "id": 25, "user_id": 10, "organizer_id": 15, "subscription_package_id": 7,
      "status": "active", "package_price": "100.00", "started_at": "2026-11-14T10:00:00.000000Z",
      "expires_at": "2026-12-14T10:00:00.000000Z", "number_of_competitions": 10,
      "number_of_used_competitions": 0, "remaining_competitions": 10, "max_players_per_competition": 64,
      "allow_multiple_scoreboard_devices": true, "is_set_score_after_match_completed": true,
      "allow_use_customize_bracket_seed": true
    },
    "created_at": "2026-11-14T09:00:00.000000Z", "reviewed_at": "2026-11-14T10:00:00.000000Z"
  }
}
```

Direct assignment uses `POST /api/admin/users/{user}/assign-package` with the same body and returns 201 with the subscription object as `data`; it creates no request. `GET /api/me/subscriptions` returns the caller's subscription history and the same fields. `allow_multiple_scoreboard_devices` is a boolean (default `false`); admins configure it in the existing package form as **Allow Multiple Scoreboard Devices** / **ربط أكثر من جهاز**. `is_set_score_after_match_completed` and `allow_use_customize_bracket_seed` are nullable booleans: database/admin input `0` disables the entitlement, `1` enables it, and `null` means unset or legacy. Their JSON resource values are `false`, `true`, or `null`. Admins configure each with a checkbox in the same form: checked submits `1`, unchecked submits `0`; null remains the database default for inserts that omit the field and for unchanged legacy data. Both appear in the package list and public package response. In both assignment flows, the shared service copies the selected package values into the new subscription. When an approval assigns a package other than the one requested, the assigned package is the source. Assigned values appear in subscription responses and Organizer subscription history. Existing subscriptions retain their snapshots when the package catalog changes. On `PATCH /api/organizer/matches/{match}/score`, changing a result for an already-completed match requires an effective Organizer Subscription whose stored `is_set_score_after_match_completed` value is `true`; `false`, `null`, or no effective subscription is denied. This checks the subscription snapshot, not the current package. Matches with unit history remain subject to the existing unit-scoring rules, and the completed match winner cannot be reversed. In-progress score updates do not use this entitlement. `allow_use_customize_bracket_seed` is returned in package and subscription responses for frontend feature gating only; it does not change access to `POST /api/organizer/matches/generate`. In both assignment flows a request with no `replace_existing` or `false` fails with 422 if an active or trialing subscription has not expired, including a future-starting one. `true` explicitly cancels those conflicting records and creates a new subscription within the same transaction; the audit records replaced IDs. A reviewed request cannot be approved twice. Assignments require an active ordinary user account. Invalid packages, duplicate approval, or conflicts return 422; missing authentication returns 401, insufficient permission 403, and unknown resource IDs 404. Standard validation errors appear in the existing `errors` array. No payment fields or confirmation are required. A database notification is queued after commit; delivery depends on the existing queue worker.

## Identity and completion

Assignment creates an Organizer if needed, or restores the user's soft-deleted row without clearing administrative blocks or modifying profile fields. The `user_id` uniqueness constraint prevents duplicates; player profiles and account type remain unchanged. A new identity has `is_organizer=true`, `organizer_profile_complete=false`, and nullable missing profile fields. `GET /api/profile` exposes these flags and the organizer object; `GET /api/organizer-profile` returns the organizer ID and flags. `PUT /api/organizer-profile` still requires country, name, email, phone, image logo, and establishment year before completion; already stored values satisfy their respective requirements. Supply missing fields as multipart form data, including a logo file. The profile endpoint remains accessible before completion, but organizer workspace operations require the missing profile details to be completed. Blocked organizers remain blocked.

## Limits, usage, and compatibility

New subscriptions snapshot package price, competition allowance, maximum players, `allow_multiple_scoreboard_devices`, and nullable `is_set_score_after_match_completed` and `allow_use_customize_bracket_seed` at assignment, with competition usage zero. Editing the catalog later does not change snapshots. Trial packages start as `trialing`, others as `active`; start is assignment time, expiry is computed from the package duration. Effective subscriptions have status `active` or `trialing`, start at or before now (or NULL), and expiry after now (or NULL). Multiple effective managed subscriptions are an error that requires admin replacement. Once an account has a managed subscription, an effective managed subscription is required for new competitions; expiration does not grant an unrestricted fallback.

Both tournaments and leagues consume one shared allowance only when creation succeeds. A transaction locks the organizer and effective subscription, checks quota, creates the competition and its related data, and increments usage before commit. Failures roll back. Updates consume no slots; delete/cancel do not refund. `competitions.subscription_id` preserves the funding subscription after replacement, and capacity updates check that original snapshot. Remaining allowance is `max(0, number_of_competitions - number_of_used_competitions)` and is NULL if either value is unknown. Capacity must be present and no higher than the subscription maximum. `GET /api/organizer/competitions/{id}` includes `subscription_id` for the owner.

For safely retried creates, send a stable, unique `Idempotency-Key` header (1–128 characters) on `POST /api/competitions`. The same key for that organizer returns the original competition, even after subscription replacement, without consuming a second slot. Use a new key for a distinct submission; the server does not compare payloads for the same key. A key for a subsequently deleted competition remains reserved and returns 422. Requests without a key are treated as separate submissions.

Migration links old subscriptions to an existing organizer when one matches. It leaves historical limits and usage NULL because the original terms and allocation are unknown; historical competitions remain unattributed. For accounts without managed subscription history, no subscription or a legacy effective subscription with unknown limits retains pre-existing competition access. Multiple overlapping legacy subscriptions with unknown limits also retain access without attribution. This compatibility policy does not interpret NULL as zero or unlimited and does not reconstruct old usage. New assignment requires fully configured package limits. Resolving legacy history or changing that policy requires a separate data migration.

The additive scoreboard entitlement migration gives existing package and subscription rows `false` by default. It does not change current scoreboard access: `MatchScoringAccessService` issues one reusable bearer capability per match, and shared-score requests validate that token without tracking active device sessions or distinguishing devices. Reverb score updates use the public `competition.{id}.scores` channel for public live competitions; that spectator channel is not the enforcement point. No simultaneous-device restriction is implemented. Future enforcement belongs at a separately authenticated scoreboard-device session/connection gate, before a device is allowed to manage scoring. That gate must resolve the active Organizer Subscription and read its snapshot, never the current package catalog. Challenge scoring has a separate player-owned capability and is outside this Organizer package permission. Public live-score viewing remains separate and is not restricted by this entitlement. Because legacy subscription rows receive `false`, a future enforcement change must define explicit legacy handling before applying restrictions.
