# Tournament and League create omission defaults

Tournament and League creation use `POST /api/competitions` with `type=tournament` or `type=league`. There is no separate Quick Create endpoint or request mode. These omission defaults apply to every create caller that leaves the same fields out, including Normal Create clients.

Defaults apply only to keys that are absent. Explicit values, including explicit `null` for nullable fields, are preserved. Supplied invalid values continue to fail request validation.

| Omitted field | Create behavior |
|---|---|
| `visibility` | `public` |
| `registration_type` | `open` |
| `approval_required` | `true` (the existing nullable boolean column) |
| `timezone` | The associated organizer user's configured `timezone`; creation fails with a validation error if it is missing or invalid |
| `registration_start_date` | The creation timestamp converted to the organizer's local date |
| `registration_deadline` | One calendar month after the effective registration start date, with end-of-month clamping (for example, January 31 to February 28) |
| Start/end dates and daily schedule fields | `null`; no dates or times are generated |
| Estimated match duration, contact, dress, refund, stream, and player requirement fields | `null` |
| `tags` and `documents` | Empty relationships |

The competition's `created_at` timestamp and default registration start date use the same server-generated instant. When `registration_start_date` is supplied and the deadline is omitted, the deadline is calculated from that supplied date. If the effective registration start date is explicitly `null`, an omitted deadline remains `null`.

League creation still requires its essential season and competition fields, including rounds, points system, season name, match days, match frequency, and break weeks. Its format remains `round_robin`. Neither type receives generated start/end dates or schedule times. Match generation requires valid scheduling inputs; a competition without them returns a validation error before matches are inserted. Public upcoming filters exclude competitions without a start date. League standings, registration, approval, and fixture generation continue through their existing services.
