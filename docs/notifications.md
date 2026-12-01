# Database notifications

CueArena notifications use Laravel's existing `notifications` table and database queue. Notification records are created by `PersistDatabaseNotificationJob`; business services only schedule jobs after their database transaction commits.

## Stored payload

The database notification `type` and `data.event` contain the stable event code. `data` stores both translations as rendered text. `action_type` and `action_id` are optional root-level fields.

```json
{
  "event": "competition.league.started",
  "en": {
    "title": "League Started",
    "body": "Cairo League has officially started. Fixtures are now available."
  },
  "ar": {
    "title": "بدأ الدوري",
    "body": "بدأ دوري القاهرة رسميًا، وأصبحت المباريات متاحة الآن."
  },
  "action_type": "competition",
  "action_id": 123
}
```

No image, URL, payment, push, email, or SMS fields are stored. Changing the request language changes only the API presentation; the stored row is unchanged.

## Authenticated API

All routes use Sanctum authentication and the existing `active.account` middleware. The response envelope is the application's standard `code`, `success`, `status`, `errors`, `message`, and `data` object.

| Method | Endpoint | Behavior |
|---|---|---|
| `GET` | `/api/me/notifications` | Newest first, paginated; defaults to 15 per page and caps `per_page` at 50. Supports `unread=true`. |
| `GET` | `/api/me/notifications/unread-count` | Returns the current recipient's unread count. |
| `PATCH` | `/api/me/notifications/{uuid}/read` | Marks one of the current user's notifications as read; safe to repeat. Other users' UUIDs return 404. |
| `PATCH` | `/api/me/notifications/read-all` | Marks only the current user's unread notifications as read; returns the number updated. |

Send `Accept-Language: ar`, `ar-EG`, `en`, or `en-US`. Regional variants are normalized to `ar` or `en`. Missing and unsupported languages default to English. Each list item includes `id`, `type`, localized `title` and `body`, `action_type`, `action_id`, `read_at`, and `created_at`; the API does not return both translations.

Example item in the response's `data.data` array:

```json
{
  "id": "b9ad3c2f-45fa-5c86-9cd1-283a0b883cca",
  "type": "competition.league.started",
  "title": "بدأ الدوري",
  "body": "بدأ دوري القاهرة رسميًا، وأصبحت المباريات متاحة الآن.",
  "action_type": "competition",
  "action_id": 123,
  "read_at": null,
  "created_at": "2026-11-01T12:00:00+00:00"
}
```

The page object contains `total`, `count`, `per_page`, `current_page`, `total_pages`, `last_page`, and `data`. Unread count is returned as `data.count`; mark-all returns `data.updated`.

## Implemented events

| Event | Trigger | Recipient | Action |
|---|---|---|---|
| `competition.join_request.received` | A pending registration is committed | Active Competition Organizer | `registration` / registration ID |
| `competition.registration.approved` | Registration moves to approved | Registered Player | `registration` / registration ID |
| `competition.registration.rejected` | Pending registration is rejected | Registered Player | `registration` / registration ID |
| `competition.registration.removed` | Previously approved registration is removed | Affected Player | `registration` / registration ID |
| `competition.payment_link.ready` | Registration moves to `payment_link_sent` | Registered Player | `registration` / registration ID |
| `competition.payment_proof.submitted` | Proof moves registration to review | Active Competition Organizer | `registration` / registration ID |
| `competition.payment_proof.rejected` | Payment proof is rejected | Registered Player | `registration` / registration ID |
| `competition.invitation.received` | Invitation is created | Invited Player | `invitation` / invitation ID |
| `competition.invitation.accepted` | Invited Player submits a registration | Active Competition Organizer | `registration` / registration ID |
| `competition.invitation.revoked` | Unused invitation is deleted | Invited Player | `competition` / Competition ID |
| `competition.league.started` | League fixtures commit and lifecycle enters `in_progress` | Active approved finalized roster | `competition` / Competition ID |
| `competition.league.completed` | All expected League results are finalized | Active approved League participants | `competition` / Competition ID |
| `tournament.fixtures.published` | Tournament bracket generation commits | Active approved bracket participants | `competition` / Competition ID |
| `competition.tournament.completed` | Existing bracket completion transition commits | Active approved Tournament participants | `competition` / Competition ID |
| `match.scheduled` | An unscheduled match receives its first schedule | Active assigned Players | `match` / match ID |
| `match.rescheduled` | A scheduled match's time, venue, or table changes | Active assigned Players | `match` / match ID |
| `match.started` | Match status actually enters `in_progress` | Active assigned Players, excluding the actor | `match` / match ID |
| `match.completed` | Winner/result is finalized | Active assigned Players, excluding the actor | `match` / match ID |
| `match.opponent.confirmed` | Bracket progression fills the second participant slot | Active Players in the destination match | `match` / destination match ID |
| `competition.player.advanced` | Tournament progression assigns the winner onward | Advancing Player | `competition` / Competition ID |
| `competition.player.eliminated` | No valid Tournament continuation remains | Eliminated Player | `competition` / Competition ID |
| `admin.content.article.submitted` | Article submission or qualifying published edit enters review | Active users authorized for `content.articles.moderate` | `article` / article ID |
| `organizer.article.approved` | Admin approves an article | Active article Organizer | `article` / article ID |
| `organizer.article.rejected` | Admin rejects an article | Active article Organizer | `article` / article ID |
| `player.verified` | Player profile is verified | Active Player | `player` / Player ID |
| `player.verification_removed` | Verification is removed | Active Player | `player` / Player ID |
| `player.access.changed` | Player profile access is blocked or restored | Affected Player | `player` / Player ID |
| `organizer.access.changed` | Organizer workspace access is blocked or restored | Affected Organizer | `organizer` / Organizer ID |
| `account.access.changed` | Eligible user account is blocked or restored | Affected User | `account` / User ID |

Actor self-notifications are filtered when the acting user is known. Participant-wide completion and start events are limited to active, approved participants. League Started uses the actual finalized roster, not `max_players`.

## Reliability and worker operations

- Each recipient gets one queued persistence job. Recipient lists are split into chunks of 100, and the job processes recipients in chunks of 100.
- `DatabaseEventNotification` uses only Laravel's `database` channel and does not implement `ShouldQueue`; only `PersistDatabaseNotificationJob` is queued.
- A deterministic UUID v5 is derived from the event, transition key, and recipient ID. A duplicate insert is treated as success only if the stored event payload matches. This makes worker retries and duplicate job deliveries idempotent without changing the existing table.
- Jobs use the `database` connection and have five attempts with backoff of 10, 30, 60, and 180 seconds. Terminal failures are logged and recorded by Laravel's configured `failed_jobs` database driver.
- Queue enqueue errors after commit are logged and do not change the already committed business response. Job persistence errors are retried by the worker and then appear in `failed_jobs`.
- The checked-in production Compose configuration already starts `php artisan queue:work database --sleep=3 --tries=3 --timeout=90 --memory=256 --max-time=3600`. Jobs use the database connection's configured default queue, so this worker processes them. Keep the `jobs` and `failed_jobs` migrations applied and the worker connected to the same production database. No deployment configuration was changed or deployed.
- The authenticated notifications API inherits `active.account`. A blocked user may therefore be unable to read an `account.access.changed` notification until access is restored; authentication was not weakened to work around this.

## Deferred

- `competition.tournament.started` remains deferred. The current application has no canonical parent-level transition: match scoring can start a match, while winner recording can bypass that endpoint. Fixture publication is not treated as Tournament start.
- `competition.invitation.declined` remains deferred because there is no decline endpoint or invitation status transition.
- Registration opening/deadline reminders, registration withdrawal, competition/match cancellation, scheduled reminders, score correction, dispute, result verification, capacity alerts, and billing/admin approval requests remain deferred because the required trigger, audience, or policy is not implemented.

## Frontend integration handoff

Use the API endpoints above with the existing Sanctum token. Send the UI language in `Accept-Language`; render `type` as the stable event code and map `action_type`/`action_id` to client routes. Suggested targets are: `registration` for registration details or Organizer requests; `invitation` for Player invitations; `competition` for standings or bracket; `match` for match details/results; `article` for editor/moderation; and `player` for the Player profile. `organizer` and `account` actions describe access state; a blocked account may not be able to fetch notifications. Refresh unread count after notification read actions and when entering the authenticated shell. No Firebase, browser permission, service worker, image, email, or SMS support is part of this contract.
