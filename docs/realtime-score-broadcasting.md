# Live Match Score Broadcasting

CueArena broadcasts only persisted aggregate scores for live Matches. REST remains the source of truth for match state, bracket progression, player assignment, and all other competition data.

## Contract

- Public channel: `competition.{competitionId}.scores`
- Echo event name: `.match.score.updated` (Laravel event alias: `match.score.updated`)
- Event: `App\\Events\\MatchScoreUpdated`
- Payload:

```json
{
  "event_version": 1,
  "competition_id": 12,
  "match_id": 29,
  "score_revision": 4,
  "score": {
    "player_1": 3,
    "player_2": 1
  },
  "updated_at": "2026-10-20T12:34:56.000000Z"
}
```

Scores and IDs are read from the persisted Match when the queued broadcast is handled. `score_revision` is a stored monotonic version incremented by unit completion and score-draft changes; it is not the sum of the two scores. The client should ignore an event whose revision is less than or equal to the latest revision it has applied. `updated_at` is the persisted Match timestamp in ISO 8601 UTC form.

## When it broadcasts

The event is dispatched after a successful unit completion when the scoring transaction began with a live (`in_progress`) Match, the Competition was public, and the completed unit changed the aggregate score. It is also dispatched after a non-replayed Organizer score-draft adjustment while the Match is live and the Competition was public. Unit starts, manual frame-point edits, shots, and shot undo do not change the Match aggregate score and do not emit this Match event. The Match may remain `in_progress` or become `completed` as a direct result of a completed unit. The final score update is sent once using the persisted score. The event carries the captured “was live at scoring start” eligibility so an already-completed Match cannot be broadcast as a new score update. Failed scoring transactions and invalid requests emit no event. Existing winner assignment and bracket advancement remain in the scoring service and are not broadcast.

The event is queued. If enqueueing fails after the score transaction commits, the committed REST operation still succeeds and the exception is reported to the application log. Reverb delivery is asynchronous and does not change the database result.

The channel is public, so the scoring transaction captures that the Match was `in_progress` and its Competition was `published` and `public`; `broadcastWhen()` checks those captured conditions again alongside current Match status (`in_progress` or `completed`) and current Competition visibility. A Competition that was private/draft during scoring or becomes private/draft before delivery is excluded. Ready or otherwise ineligible Match scores are not exposed. No score is fabricated for winner-only results.

## Initial state and reconnects

Load authoritative state from the existing REST APIs before subscribing and refetch it after reconnecting:

- Live Match view: `GET /api/live-matches/{match}`
- Public Match details: `GET /api/matches/{match}/details`
- Public Tournament live-match previews: `GET /api/live-tournaments/{competition}/matches`
- Public League match list: `GET /api/competitions/{competition}/matches`
- Organizer bracket: `GET /api/organizer/competitions/{competition}/matches`

The public endpoints enforce their existing Competition visibility rules. Socket events patch only the score for their `match_id`; they do not refresh or replace bracket structure, statuses, participants, or other fields.

## Laravel Echo example

```js
const channel = `competition.${competitionId}.scores`;

echo.channel(channel).listen('.match.score.updated', (event) => {
    if (Number(event.match_id) !== Number(matchId)) return;
    if (event.score_revision <= latestScoreRevision) return;

    latestScoreRevision = event.score_revision;
    patchDisplayedMatchScore(event.match_id, event.score);
});
```

For a list, bracket, or homepage, apply the same revision check to the matching visible `match_id`. Unsubscribe when the view no longer needs that Competition channel. On a Reverb reconnect, refetch the relevant REST state before applying subsequent events.

## Local Docker development

The repository's `.env.example` provides the Reverb variables. Generate a unique secret for `REVERB_APP_SECRET` and keep it private (for example, `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'`). The frontend-facing `VITE_REVERB_HOST` is `localhost`, while the backend uses the Docker service hostname `reverb`.

Start the WebSocket server and database queue worker:

```sh
docker compose up -d reverb queue-worker
docker compose logs -f reverb queue-worker
```

Reverb listens on local port `8080`. The worker consumes the existing database queue. No database schema change is required; the project already has the Laravel jobs tables.

## End-to-end verification

An isolated WebSocket smoke test was run with a temporary SQLite database and disposable test fixtures. An authenticated Organizer completed the final unit of a live Match; one queued `MatchScoreUpdated` job was processed, and the subscribed Reverb client received:

```json
{
  "event": "match.score.updated",
  "channel": "competition.1.scores",
  "payload": {
    "event_version": 1,
    "competition_id": 1,
    "match_id": 1,
    "score_revision": 1,
    "score": { "player_1": 1, "player_2": 0 },
    "updated_at": "<persisted test timestamp>"
  }
}
```

The IDs and scores above are temporary test fixture values, not development records.

## Production configuration and proxy

Configure `BROADCAST_CONNECTION=reverb`, the Reverb app ID/key/secret, and backend connection host/port/scheme in the application environment. Keep the secret server-side. Configure the frontend's public `VITE_REVERB_HOST`, port, scheme, and app key for the public WebSocket origin. `REVERB_ALLOWED_ORIGINS` accepts hostnames (without scheme or port); restrict it to the actual frontend hosts. Use TLS at the public edge and run a managed queue worker alongside the app.

Example Nginx WebSocket location behind TLS:

```nginx
location /app/ {
    proxy_pass http://reverb:8080;
    proxy_http_version 1.1;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "Upgrade";
    proxy_set_header Host $host;
    proxy_read_timeout 60s;
}
```

Point the frontend's secure WebSocket connection to this TLS-terminated host. Keep the Reverb listener private behind the proxy where possible. Use the existing application logging and failed-job monitoring to diagnose enqueue and delivery failures; retry failed queued broadcasts with the standard queue retry workflow.

## Scope

This channel carries only score snapshots for an individual Match. It is not an action channel: clients cannot write scores through Reverb. Match starts, unit starts, manual points, shots and shot undo, bracket advancement, registration changes, standings, and competition lifecycle continue to be read from the existing REST APIs. Challenges use a separate `challenge.{challengeId}.scores` channel and `.challenge.score.updated` event documented in `docs/challenges-v1.md`; this Match contract is unchanged.
