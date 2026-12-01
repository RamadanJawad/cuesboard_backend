# Multi-method registration payments

This contract applies to both tournament and league competitions. All existing response envelopes remain `{ "code", "success", "status", "errors", "message", "data" }`.

Validation failures use the existing 422 envelope, for example:

```json
{
  "code": 422,
  "success": 0,
  "status": 0,
  "errors": [{ "field": "payment_method", "msg": "The selected payment method is not enabled for this competition." }],
  "message": "The selected payment method is not enabled for this competition.",
  "data": null
}
```

## Payment method identifiers

The only supported top-level values are:

```text
online_payment_link
cash
bank_transfer
```

Paid competitions created through the API must enable at least one method. Free competitions may omit the field. Duplicate and unsupported values return validation errors. An existing paid competition whose database value is `NULL` is treated as legacy and supports `online_payment_link`.

## Competition create and update

Add `accepted_payment_methods` to the existing `POST /api/competitions` or `PATCH /api/competitions/{competition}` request. It is an array of identifiers.

```json
{
  "entry_fee": "25.00",
  "currency": "GBP",
  "accepted_payment_methods": ["online_payment_link", "cash", "bank_transfer"]
}
```

Public and organizer competition details expose the effective configuration:

```json
{
  "accepted_payment_methods": ["online_payment_link", "cash", "bank_transfer"]
}
```

Legacy paid competitions with no saved configuration expose `["online_payment_link"]`; legacy free competitions expose `[]`. Public competition responses never contain organizer payment instructions.

## Player registration

`POST /api/competitions/{competition}/registrations` accepts:

```json
{
  "notes": "Optional notes",
  "payment_method": "bank_transfer"
}
```

For newly configured paid competitions, `payment_method` is required and must be enabled. Free registrations do not use it. For a legacy paid competition with no saved methods, an omitted method continues through the original online-link workflow; the registration stores a null method so historical behavior remains identifiable.

The successful registration detail includes `payment_method`, `payment_instructions`, `payment_instructions_sent_at`, `payment_rejection_reason`, `cash_received_at`, `payment_proof`, proof attempts, method-change history, status history, and `available_actions`. Instructions are visible only to the registration player and owning organizer.

Example after bank instructions are issued:

```json
{
  "status": "payment_link_sent",
  "payment_method": "bank_transfer",
  "payment_instructions": {
    "bank_name": "Example Bank",
    "account_holder": "CueArena Club",
    "account_number": "123456789",
    "additional_instructions": "Use your registration number as reference."
  },
  "payment_instructions_sent_at": "2026-11-13T18:00:00Z",
  "payment_proof": null,
  "available_actions": {
    "change_payment_method": true,
    "upload_payment_proof": true,
    "approve": false,
    "reject": false,
    "reject_payment_proof": false,
    "issue_payment_instructions": false,
    "confirm_cash_received": false
  }
}
```

The legacy `payment_link`, `payment_link_prepared_at`, and `payment_link_sent_at` fields remain. `payment_link_sent_at` continues to mean email delivery time for the existing mail workflow.

The action map contains `issue_payment_instructions`, `change_payment_method`, `upload_payment_proof`, `approve`, `reject`, `reject_payment_proof`, and `confirm_cash_received`. Actions are false for callers who do not own the registration or competition. Actions also reflect the current state, cash receipt, proof status, competition capacity, and finalized League roster where those checks apply; the server revalidates every action.

## Organizer payment instructions

All instruction endpoints require an authenticated, active user who owns the competition.

### Online payment link

The existing endpoint remains supported:

```http
PUT /api/organizer/registrations/{registration}/payment-link
```

```json
{ "payment_link": "https://payments.example.com/pay/abc123" }
```

HTTPS is required. This endpoint preserves the existing notification and queued email behavior. Explicitly selected online-link registrations also receive the generic payment-instructions notification.

The new method-aware endpoint also accepts online links:

```http
PUT /api/organizer/registrations/{registration}/payment-instructions
```

### Bank transfer

Send any useful subset of the following fields, with at least `account_number` or `iban`:

```json
{
  "bank_name": "Example Bank",
  "account_holder": "CueArena Club",
  "account_number": "123456789",
  "iban": "GB00EXAMPLE00000000000000",
  "swift_code": "EXAMPGB2",
  "additional_instructions": "Use your registration number as reference."
}
```

### Cash

Physical cash or wallet transfer remains the single top-level `cash` method:

```json
{
  "cash_type": "physical_cash",
  "cash_instructions": "Pay the organizer at the venue before the first match."
}
```

`cash_type` is `physical_cash` or `wallet_transfer`; `cash_instructions` is required. Proof is optional for wallet transfers and not accepted for physical cash. Cash is not approved until the organizer explicitly confirms receipt.

## Change payment method

Before payment is accepted, the player can use:

```http
PATCH /api/registrations/{registration}/payment-method
```

```json
{ "payment_method": "cash" }
```

Only an enabled method is accepted. A registration cannot change methods while a proof is under review, after approval, or after cash receipt confirmation. Changing from instructions-ready returns the registration to `pending`, clears obsolete instructions and the current payment link, and records the method change in `payment_method_history`. Previous proof files remain available as history.

## Payment proof and downloads

Upload remains:

```http
POST /api/registrations/{registration}/payment-proof
Content-Type: multipart/form-data
```

The form field is `payment_proof`. JPEG, PNG, and WebP images up to 10 MB are stored on the private `registration-private` disk. Upload moves the registration to `payment_under_review`; it never approves payment or registration.

The existing `GET /api/registrations/{registration}/payment-proof` downloads the latest proof. A history item uses the authenticated attempt route `GET /api/registrations/{registration}/payment-proof-attempts/{attempt}`. Both routes authorize the player or owning organizer and stream private files with no-store headers.

Each proof row now has `attempt_number`, `rejected_at`, and `rejection_reason`. Rejected files are retained. A new attempt is allowed after rejection on the same registration; duplicate uploads while the current proof is pending review are rejected.

## Payment review, cash confirmation, and final approval

Reject a proof with the existing endpoint:

```http
POST /api/organizer/registrations/{registration}/reject-payment
```

```json
{ "reason": "The transfer reference is unreadable." }
```

For registrations with a selected method, proof rejection returns the registration to `payment_link_sent` (instructions-ready), stores the reason on the rejected attempt and `payment_rejection_reason`, preserves the file, and allows a retry. Historical registrations with a null method keep the old terminal `payment_rejected` behavior.

For cash, the organizer records actual receipt with:

```http
POST /api/organizer/registrations/{registration}/cash-receipt
```

Then the organizer uses the existing final approval endpoint:

```http
POST /api/organizer/registrations/{registration}/approve
```

Online link and bank transfer require a current non-rejected proof in `payment_under_review`. Cash requires `cash_received_at`, and may be in `payment_link_sent` or `payment_under_review` if optional wallet evidence was uploaded. Free pending registrations preserve their existing approval behavior. `approved` remains one final decision that means both payment acceptance and registration approval.

## Status transitions

```text
New paid registration: pending
Organizer issues instructions: pending -> payment_link_sent
Player submits proof: payment_link_sent -> payment_under_review
New-method proof rejected: payment_under_review -> payment_link_sent
Legacy proof rejected: payment_under_review -> payment_rejected (terminal legacy behavior)
Proof accepted by organizer: payment_under_review -> approved
Cash receipt confirmed: status unchanged; receipt actor/time are recorded
Cash approved: payment_link_sent or payment_under_review -> approved
Organizer rejects registration: pending or payment_link_sent -> rejected
Player changes method after instructions: payment_link_sent -> pending
```

The existing generated `active_slot` index and status constraints are unchanged. `payment_link_sent` remains an active status, so retry does not release the player/competition uniqueness slot. Registration rejection remains separate from proof rejection. League finalization checks and capacity checks continue to apply at approval.

## Database additions

- `competitions.accepted_payment_methods` (`JSON`, nullable; `NULL` preserves legacy configuration).
- `competition_registrations.payment_method` (`VARCHAR(32)`, nullable), `payment_instructions` (`JSON`, nullable), `payment_instructions_sent_at`, `payment_instructions_sent_by`, `payment_rejection_reason`, `cash_received_at`, and `cash_received_by`.
- `registration_payment_proofs.attempt_number`, `rejected_at`, and `rejection_reason`. The single-proof unique index is removed; the newest proof is exposed as the current proof.
- `registration_payment_method_history` stores old/new methods, actor, and timestamp.

The existing `payment_link` columns remain the canonical online link fields. No gateway, webhook, refund, or automated payment verification was added.

## Notifications

The existing registration, payment-link, proof-submitted, proof-rejected, approved, and rejected notifications remain. New events are `competition.payment_instructions.ready`, `competition.payment_method.changed`, `competition.payment_proof.resubmitted`, and `competition.cash.received`. Notifications do not contain bank details or payment links.

## Validation and authorization

Invalid methods, missing required paid-comp methods, duplicate method identifiers, malformed instructions, or non-HTTPS links return the existing 422 validation envelope. Unsupported state changes return 409. Registration details and proof downloads remain private to the player and competition owner. Organizer instruction, proof review, cash receipt, rejection, and approval operations are scoped to the competition owner.
