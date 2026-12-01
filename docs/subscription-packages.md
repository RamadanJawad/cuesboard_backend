# Subscription packages and public organizer catalog

## Current architecture

The `subscription_packages` table is the admin-managed package catalog. Package requests and administrator assignments create organizer-owned subscriptions with price and entitlement snapshots. Competition creation enforces its existing assigned limits. The public catalog remains read-only. See [Package assignment and entitlements](package-assignment.md) for the authenticated workflow, compatibility policy, and API contract. No checkout or payment verification is involved.

## Package fields

The original package fields remain unchanged:

- id
- group_key
- name
- description
- price (DECIMAL(12,2), USD)
- duration_unit (days, months, or years)
- duration_value
- is_trial
- is_active
- sort_order
- created_at, updated_at

The additive migration 2026_11_14_000001_add_limits_to_subscription_packages_table adds exactly two columns:

| Column | Database type | Meaning |
|---|---|---|
| number_of_competitions | Nullable unsigned integer | Maximum total tournaments and leagues in the package allowance. It is one shared count, not separate allowances by competition type. |
| max_players_per_competition | Nullable unsigned integer | Maximum configured player capacity for each individual tournament or league. It is not a shared player pool across competitions. |

The additive migration `2026_11_23_000002_add_allow_multiple_scoreboard_devices_to_subscription_tables` adds `allow_multiple_scoreboard_devices` to both `subscription_packages` and `subscriptions` as a non-null boolean with a default of `false`. It is a package entitlement, not a device count: `false` means multiple scoreboard devices are not allowed and `true` means they are allowed. The existing Admin package form uses the label **Allow Multiple Scoreboard Devices** / **ربط أكثر من جهاز**. Existing package and subscription records receive the default value without being otherwise rewritten.

The additive migration `2026_11_30_000002_add_set_score_after_match_completed_to_subscription_tables` adds nullable boolean `is_set_score_after_match_completed` to both tables, defaulting to `NULL`. Its database values are `0` (disabled), `1` (enabled), or `null` (unset or legacy); model casts serialize it as JSON `false`, `true`, or `null`. The Admin package form uses a checkbox: checked submits `1` and unchecked submits `0`. The database default remains `NULL` when a write omits the field and on legacy rows until they are edited.

The additive migration `2026_11_30_000003_add_allow_use_customize_bracket_seed_to_subscription_tables` adds nullable boolean `allow_use_customize_bracket_seed` to both tables, defaulting to `NULL`. Its database values are `0` (disabled), `1` (enabled), or `null` (unset or legacy); model casts serialize it as JSON `false`, `true`, or `null`. The Admin package form uses a checkbox: checked submits `1` and unchecked submits `0`. The database default remains `NULL` when a write omits the field and on legacy rows until they are edited.

New package submissions require both limits as positive integers from 1 through 4,294,967,295. The database columns are nullable so existing package rows remain NULL rather than receiving invented or restrictive limits. An admin can edit a legacy package while leaving either unconfigured limit blank; once configured, a limit must remain a positive integer when the package is edited.

These package values do not change or replace competitions.max_players. That existing column remains the capacity configured for a particular competition.

## Public visibility and descriptions

is_active is the public catalog visibility switch: active packages appear in the public listing, and inactive packages do not. No additional visibility column was added. Deactivation keeps the package row and any subscription references intact.

The existing description is returned as public package copy. The admin form now labels it “Public description” and tells admins that active package descriptions are visible to visitors. The repository contains no seeded commercial package rows, so it does not provide stored descriptions to review. Before enabling the endpoint against an environment with existing package data, review active descriptions and remove or rewrite any internal notes.

Configured group labels are sourced from config/subscription_packages.php. Prices are returned in USD, consistent with the existing package documentation and admin UI; currency is not a database column.

## Public API

### GET /api/organizer-packages

This route is public and does not require a Sanctum token. It returns active packages ordered by group_key, sort_order, then id. It is read-only.

Optional query parameter:

| Parameter | Allowed values | Behavior |
|---|---|---|
| group | A configured key: individual, club_venue, national_regional, international | Restricts the list to that package group. Invalid values return the framework's JSON validation error response with HTTP 422. |

The success response uses CueArena's standard envelope:

    {
      "code": 200,
      "success": 1,
      "status": 1,
      "errors": null,
      "message": "Organizer packages retrieved successfully",
      "data": [
        {
          "id": 1,
          "group_key": "club_venue",
          "group_label": "For Clubs and Venues",
          "name": "Starter",
          "description": "Customer-facing package description",
          "price": "19.99",
          "currency": "USD",
          "duration_unit": "months",
          "duration_value": 1,
          "is_trial": false,
          "number_of_competitions": 3,
          "max_players_per_competition": 16,
          "allow_multiple_scoreboard_devices": true,
          "is_set_score_after_match_completed": true,
          "allow_use_customize_bracket_seed": true,
          "sort_order": 1
        }
      ]
    }

The values above are illustrative. The endpoint serializes persisted active package rows. `allow_multiple_scoreboard_devices` is a JSON boolean; `is_set_score_after_match_completed` and `allow_use_customize_bracket_seed` are `true`, `false`, or `null`. Legacy rows return null for either competition limit until an admin configures it; the device flag defaults to false and both nullable entitlements default to null. The response deliberately contains no subscription owner data, subscription records, admin audits, or payment information.

## Limit semantics and future enforcement

This phase stores and exposes the two limits only. It does not restrict competition creation or editing, so organizers without subscriptions and legacy organizers retain current behavior.

If enforcement is added later:

1. Resolve an organizer's owning User through organizers.user_id.
2. Define one central effective-subscription resolver. A safe starting rule is to recognize rows with status active or trialing, started_at <= now, and expires_at > now. The current schema allows multiple matching rows, so ambiguous matches need an explicit resolution policy; do not arbitrarily select one. Organizers with no subscription must remain unaffected until a migration or product policy resolves their legacy access.
3. For competition-count usage, use the organizer's competitions relation. The competition schema distinguishes publication (status: draft or published) from lifecycle (process_status: waiting_registration, match_generated, in_progress, completed, cancelled). A future shared allowance should count both tournament and league records that are not genuinely completed or cancelled; drafts should count too, so an organizer cannot bypass the allowance by saving drafts. Do not count arbitrary status strings.
4. Enforce the count transactionally in CompetitionService::create, which already locks the organizer and creates competitions in a transaction. Decide how delete and lifecycle transitions release capacity before enabling the rule.
5. Enforce the per-competition cap on max_players at create/update integration points: request validation in CompetitionRequest and the corresponding CompetitionService operations. The limit applies to one competition's configured capacity, not registrations across competitions.
6. Decide how edits to a package affect existing active subscriptions before treating these fields as live entitlements. Subscriptions snapshot package price, but not package limits or package versions.

No changes to competition creation, updates, lifecycle status, or organizer access are part of this phase.

The scoreboard-device flag is also exposed in package responses, but simultaneous-device enforcement is not implemented. Shared match scoring currently issues a single match-scoped bearer capability and does not track individual active device sessions. Future enforcement needs a compatible authenticated connection/session mechanism and must use the effective Organizer Subscription snapshot, not the current package row. Public spectator viewing remains unaffected. The new default false value does not change the current scoreboard behavior for legacy subscriptions; a future enforcement change must define legacy handling before restrictions are applied.

`is_set_score_after_match_completed` is enforced when an Organizer updates the result of an already-completed match through `PATCH /api/organizer/matches/{match}/score`. The effective Organizer Subscription snapshot must be `true`; `false`, `null`, or no effective subscription is denied. This does not allow reversing the recorded winner or replacing unit-level score history. It does not gate ongoing scoring or public spectator viewing.

`allow_use_customize_bracket_seed` is returned in package and subscription responses for frontend feature gating. It does not restrict `POST /api/organizer/matches/generate`; that endpoint continues to use its existing authentication, Organizer ownership, and payload validation rules.

## Compatibility and data integrity

The competition-limit columns remain nullable; the multiple-device flag is non-null with a false default; the completed-score and custom bracket seeding flags are nullable with null defaults. All changes are additive. Existing subscription foreign keys, rows, status values, timestamps, and stored price snapshots remain unchanged. The restrictive foreign keys from subscriptions to users and packages remain in place; deleting a referenced package is still prevented. No subscription data is otherwise rewritten by the migrations.

The admin package service includes both new fields and the two limits in its before/after audit snapshots. Existing subscription package relationships remain as before.
