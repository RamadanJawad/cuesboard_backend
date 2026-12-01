<?php

namespace App\Services\Competition;

use App\Models\Competition\Competition;
use App\Models\Competition\CompetitionDocument;
use App\Models\Competition\Tag;
use App\Models\Organizer\Organizer;
use App\Models\Registration\CompetitionRegistration;
use App\Models\User;
use App\Models\Subscription;
use App\Models\Venue\Venue;
use App\Services\Registration\CompetitionRegistrationService;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class CompetitionService
{
    public function __construct(private readonly CompetitionRegistrationService $registrationService)
    {
    }

    public function homeFeaturedTournaments(int $limit = 5)
    {
        return $this->homeTournamentQuery()
            ->where('is_featured', true)
            ->orderByRaw('start_date IS NULL')
            ->orderBy('start_date')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    public function homeUpcomingTournaments(int $limit = 4)
    {
        return $this->homeTournamentQuery()
            ->whereIn('process_status', ['waiting_registration', 'match_generated'])
            ->whereNotNull('start_date')
            ->whereDate('start_date', '>=', now()->toDateString())
            ->orderBy('start_date')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    private function homeTournamentQuery()
    {
        return Competition::query()
            ->select([
                'id', 'organizer_id', 'type', 'name', 'cover', 'country_id', 'city',
                'status', 'visibility', 'process_status', 'is_featured', 'is_match_generated',
                'game_type', 'discipline', 'ruleset', 'scoring_options', 'format', 'win_condition_type', 'race_to', 'best_of',
                'start_date', 'end_date', 'registration_start_date', 'registration_deadline',
                'timezone', 'registration_type', 'max_players', 'entry_fee', 'currency', 'accepted_payment_methods',
            ])
            ->with([
                'organizer:id,name,logo',
                'country:id,name,iso2',
            ])
            ->withCount([
                'registrations as approved_players_count' => fn (Builder $registrations) => $registrations->where('status', 'approved'),
            ])
            ->where('type', 'tournament')
            ->where('status', 'published')
            ->where('visibility', 'public');
    }

    /** @param array<string, mixed> $filters */
    public function listForPlayers(array $filters)
    {
        $query = Competition::query()
            ->select([
                'id', 'organizer_id', 'type', 'name', 'description', 'cover', 'country_id', 'city',
                'process_status',
                'status', 'is_featured', 'game_type', 'discipline', 'format', 'win_condition_type', 'race_to', 'best_of', 'rounds', 'max_players',
                'entry_fee', 'prize_pool', 'currency', 'scoring_options', 'start_date', 'end_date',
                'registration_deadline', 'accepted_payment_methods', 'created_at',
            ])
            ->with([
                'organizer:id,name,logo',
                'country:id,name,iso2,flag_emoji',
                'tags:id,name,slug',
            ])
            ->where('status', 'published')
            ->where('visibility', 'public');

        foreach (['type', 'country_id', 'game_type', 'discipline'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        $today = now()->toDateString();
        if (($filters['timeframe'] ?? null) === 'upcoming') {
            $query->whereNotNull('start_date')->where('start_date', '>=', $today);
        } elseif (($filters['timeframe'] ?? null) === 'past') {
            $query->whereNotNull('start_date')->where('start_date', '<', $today);
        }

        $query->orderByDesc('is_featured');
        if (($filters['sort'] ?? 'created_at') === 'prize_pool') {
            $query->orderByDesc('prize_pool');
        }
        $query->orderByDesc('created_at')->orderByDesc('id');

        return $query->paginate((int)($filters['per_page'] ?? 12));
    }

    /** @param array{type: string, per_page?: int, page?: int} $filters */
    public function listForOrganizer(User $user, array $filters)
    {
        $organizer = $user->organizer;

        return Competition::query()
            ->select([
                'id', 'organizer_id', 'type', 'name', 'cover', 'status', 'visibility',
                'is_featured', 'season_name', 'country_id', 'city', 'game_type', 'discipline', 'format',
                'win_condition_type', 'race_to', 'best_of', 'scoring_options',
                'start_date', 'end_date', 'max_players', 'entry_fee', 'prize_pool',
                'currency', 'accepted_payment_methods', 'created_at', 'updated_at',
            ])
            ->with([
                'country:id,name',
                'tags:id,name,slug',
            ])
            ->where('organizer_id', $organizer->getKey())
            ->where('type', $filters['type'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int)($filters['per_page'] ?? 12));
    }

    public function create(User $user, array $data): Competition
    {
        $newCover = null;
        $newFiles = [];

        try {
            return DB::transaction(function () use ($user, $data, &$newCover, &$newFiles): Competition {
                $organizer      = $this->lockOrganizer($user);
                $idempotencyKey = $data['_idempotency_key'] ?? null;
                $payloadHash = $data['_idempotency_payload_hash'] ?? null;
                unset($data['_idempotency_key'], $data['_idempotency_payload_hash']);
                if ($idempotencyKey !== null) {
                    $submission = DB::table('competition_submission_keys')->where('organizer_id', $organizer->id)->where('key', $idempotencyKey)->first();
                    if ($submission) {
                        if (!is_string($payloadHash) || !is_string($submission->payload_hash)
                            || !hash_equals($submission->payload_hash, $payloadHash)) {
                            throw new ConflictHttpException('This Idempotency-Key was already used with a different request payload.');
                        }
                        $existing = $organizer->competitions()->find($submission->competition_id);
                        if (!$existing) throw ValidationException::withMessages(['Idempotency-Key' => 'This submission was already used for a deleted competition.']);
                        return $this->loadMutationDetails($existing);
                    }
                }
                $subscription = $this->effectiveSubscription($organizer);
                if ($subscription && $subscription->number_of_competitions !== null && $subscription->number_of_used_competitions !== null
                    && $subscription->number_of_used_competitions >= $subscription->number_of_competitions) {
                    throw ValidationException::withMessages(['subscription' => 'The subscription competition allowance is exhausted.']);
                }
                $this->assertSubscriptionCapacity($subscription, $data['max_players'] ?? null);
                $data['subscription_id'] = $subscription?->id;
                $data['idempotency_key'] = $idempotencyKey;
                $createdAt      = null;
                if (in_array(($data['type'] ?? null), ['tournament', 'league'], true)) {
                    $createdAt = CarbonImmutable::now('UTC');
                    $organizerTimezone = $organizer->user()->value('timezone');
                    $data = $this->applyCreateDefaults($data, $organizerTimezone, $createdAt);
                }
                $playerIds = $data['player_ids'] ?? [];
                $playerNames = $data['player_names'] ?? [];
                $tagNames       = $data['tags'] ?? null;
                $venueIds       = $data['venues'] ?? null;
                $documents      = $data['documents'] ?? [];
                $primaryVenueId = $data['primary_venue_id'] ?? null;
                unset($data['tags'], $data['venues'], $data['documents'], $data['primary_venue_id'], $data['player_ids'], $data['player_names']);

                $this->assertAuthorizedVenues($organizer, $venueIds ?? [], $primaryVenueId);
                $this->storeCover($data, $newCover);
                $data['organizer_id'] = $organizer->getKey();
                if ($data['status'] === 'published') {
                    $data['published_at'] = now();
                }
                if ($data['type'] === 'league') {
                    $data['format'] = 'round_robin';
                }
                $data['primary_venue_id'] = $primaryVenueId;

                if ($createdAt !== null) {
                    $competition = Competition::query()->make($data);
                    $competition->setCreatedAt($createdAt);
                    $competition->setUpdatedAt($createdAt);
                    $competition->save();
                } else {
                    $competition = Competition::query()->create($data);
                }
                if ($venueIds !== null) {
                    $competition->venues()->sync($venueIds);
                }
                if ($tagNames !== null) {
                    $competition->tags()->sync($this->resolveTags($tagNames));
                }
                foreach ($documents as $document) {
                    $this->persistDocument($competition, $document, $newFiles);
                }

                $this->assertEffectiveConfiguration($competition);
                $this->assertEffectiveDates($competition);
                $this->registrationService->updateOrganizerRoster($user, $competition, $playerIds, [], 'player_ids', $playerNames);
                if ($idempotencyKey !== null) {
                    DB::table('competition_submission_keys')->insert([
                        'organizer_id' => $organizer->id,
                        'key' => $idempotencyKey,
                        'competition_id' => $competition->id,
                        'payload_hash' => $payloadHash,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                if ($subscription && $subscription->number_of_used_competitions !== null) {
                    $subscription->increment('number_of_used_competitions');
                }

                return $this->loadMutationDetails($competition->refresh());
            }, 1);
        } catch (Throwable $exception) {
            $this->deleteFiles(array_merge([$newCover], $newFiles));
            throw $exception;
        }
    }

    public function update(User $user, Competition $competition, array $data): Competition
    {
        if ($user->type === 'admin') {
            if (array_keys($data) !== ['is_featured']) {
                throw new AuthorizationException('Admins may only change the featured flag through this endpoint.');
            }

            $competition->is_featured = $data['is_featured'];
            $competition->save();

            return $this->loadMutationDetails($competition->refresh());
        }

        Gate::forUser($user)->authorize('update', $competition);
        $newCover = null;
        $oldCover = null;

        try {
            $updated = DB::transaction(function () use (
                $user,
                $competition,
                $data,
                &$newCover,
                &$oldCover,
            ): Competition {
                $organizer = $this->lockOrganizer($user);
                $locked    = $organizer->competitions()->whereKey($competition->getKey())->lockForUpdate()->firstOrFail();
                Gate::forUser($user)->authorize('update', $locked);

                $idempotencyKey = $data['_idempotency_key'] ?? null;
                $payloadHash = $data['_idempotency_payload_hash'] ?? null;
                unset($data['_idempotency_key'], $data['_idempotency_payload_hash']);
                if ($idempotencyKey !== null) {
                    $submission = DB::table('competition_roster_submission_keys')
                        ->where('organizer_id', $organizer->id)
                        ->where('competition_id', $locked->id)
                        ->where('key', $idempotencyKey)
                        ->first();
                    if ($submission) {
                        if (!is_string($payloadHash) || !hash_equals($submission->payload_hash, $payloadHash)) {
                            throw new ConflictHttpException('This Idempotency-Key was already used with a different request payload.');
                        }
                        return $this->loadMutationDetails($locked);
                    }
                }

                if ($locked->type === 'league'
                    && array_key_exists('format', $data)
                    && $data['format'] !== 'round_robin') {
                    throw ValidationException::withMessages([
                        'format' => 'League format must be round_robin.',
                    ]);
                }

                $playerIdsToAdd = $data['player_ids_to_add'] ?? [];
                $playerIdsToRemove = $data['player_ids_to_remove'] ?? [];
                $playerNamesToAdd = $data['player_names_to_add'] ?? [];

                if (array_key_exists('status', $data)) {
                    $data['published_at'] = $data['status'] === 'published'
                        ? ($locked->published_at ?? now())
                        : null;
                } elseif ($locked->status === 'published' && $locked->published_at === null) {
                    $data['published_at'] = now();
                }

                $tagNames        = $data['tags'] ?? null;
                $syncTags        = array_key_exists('tags', $data);
                $venueIds        = $data['venues'] ?? null;
                $syncVenues      = array_key_exists('venues', $data);
                $primaryProvided = array_key_exists('primary_venue_id', $data);
                $primaryVenueId  = $primaryProvided ? $data['primary_venue_id'] : $locked->primary_venue_id;
                unset($data['tags'], $data['venues'], $data['primary_venue_id'], $data['player_ids_to_add'], $data['player_ids_to_remove'], $data['player_names_to_add']);

                if ($syncVenues) {
                    $this->assertAuthorizedVenues($organizer, $venueIds ?? [], $primaryVenueId);
                    if (!$primaryProvided && $primaryVenueId !== null
                        && !in_array((int)$primaryVenueId, array_map('intval', $venueIds ?? []), true)) {
                        throw ValidationException::withMessages([
                            'primary_venue_id' => 'Send primary_venue_id as null when detaching the current primary venue.',
                        ]);
                    }
                } elseif ($primaryProvided) {
                    $attachedIds = $locked->venues()->pluck('venues.id')->map(fn($id) => (int)$id)->all();
                    if ($primaryVenueId !== null && !in_array((int)$primaryVenueId, $attachedIds, true)) {
                        throw ValidationException::withMessages([
                            'primary_venue_id' => 'The primary venue must be associated with this competition.',
                        ]);
                    }
                    $this->assertAuthorizedVenues($organizer, $primaryVenueId === null ? [] : [$primaryVenueId], $primaryVenueId);
                }

                if (($data['cover'] ?? null) instanceof UploadedFile) {
                    $oldCover = $locked->getRawOriginal('cover');
                    $this->storeCover($data, $newCover);
                } else {
                    unset($data['cover']);
                }

                if (array_key_exists('max_players', $data) && $locked->subscription_id) {
                    $this->assertSubscriptionCapacity(Subscription::query()->find($locked->subscription_id), $data['max_players']);
                }
                $locked->fill($data);
                $locked->primary_venue_id = $primaryVenueId;
                $locked->save();

                if ($syncVenues) {
                    $locked->venues()->sync($venueIds ?? []);
                }
                if ($syncTags) {
                    $locked->tags()->sync($this->resolveTags($tagNames ?? []));
                }

                $locked->refresh();
                $this->assertEffectiveConfiguration($locked);
                $this->assertEffectiveDates($locked);
                $this->registrationService->updateOrganizerRoster(
                    $user,
                    $locked,
                    $playerIdsToAdd,
                    $playerIdsToRemove,
                    'player_ids_to_add',
                    $playerNamesToAdd,
                );
                if ($locked->max_players !== null) {
                    $approvedCount = $locked->registrations()
                        ->where('status', 'approved')
                        ->count();
                    if ($approvedCount > (int) $locked->max_players) {
                        throw ValidationException::withMessages([
                            'max_players' => 'Competition capacity cannot be lower than the current approved participant count.',
                        ]);
                    }
                }

                if ($idempotencyKey !== null) {
                    DB::table('competition_roster_submission_keys')->insert([
                        'organizer_id' => $organizer->id,
                        'competition_id' => $locked->id,
                        'key' => $idempotencyKey,
                        'payload_hash' => $payloadHash,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                return $this->loadMutationDetails($locked);
            }, 1);
        } catch (Throwable $exception) {
            $this->deleteFiles([$newCover]);
            throw $exception;
        }

        if ($oldCover && $oldCover !== $newCover) {
            $this->deleteFiles([$oldCover]);
        }

        return $updated;
    }

    public function delete(User $user, Competition $competition): void
    {
        $storedPaths = [];

        DB::transaction(function () use ($user, $competition, &$storedPaths): void {
            $locked = Competition::query()->whereKey($competition->getKey())->lockForUpdate()->firstOrFail();
            Gate::forUser($user)->authorize('manage', $locked);

            $coverPath     = $locked->getRawOriginal('cover');
            $documentPaths = $locked->documents()->pluck('stored_path')->all();
            $storedPaths   = array_merge([$coverPath], $documentPaths);

            // Pivot and document rows are removed by their foreign-key cascade rules.
            $locked->delete();
        }, 3);

        $this->deleteFiles($storedPaths);
    }

    public function show(?User $user, Competition $competition): Competition
    {
        Gate::forUser($user)->authorize('view', $competition);

        $competition = $this->loadDetails($competition);
        $hasInvitation = $user !== null && $competition->invitations()
            ->where('user_id', $user->getKey())
            ->exists();
        $competition->setAttribute('viewer_has_invitation', $hasInvitation);

        if ($user !== null) {
            $competition->setAttribute(
                'viewer_registration_eligibility',
                $this->registrationService->registrationAvailability($user, $competition, $hasInvitation),
            );
        }

        return $competition;
    }

    public function showForOrganizer(User $user, Competition $competition): Competition
    {
        Gate::forUser($user)->authorize('manage', $competition);

        $competition = $this->loadDetails($competition)->loadCount([
            'registrations as pending_registrations_count'              => fn($query) => $query->where('status', 'pending'),
            'registrations as payment_link_sent_registrations_count'    => fn($query) => $query->where('status', 'payment_link_sent'),
            'registrations as payment_under_review_registrations_count' => fn($query) => $query->where('status', 'payment_under_review'),
            'registrations as approved_registrations_count'             => fn($query) => $query->where('status', 'approved'),
            'registrations as rejected_registrations_count'             => fn($query) => $query->where('status', 'rejected'),
            'registrations as payment_rejected_registrations_count'     => fn($query) => $query->where('status', 'payment_rejected'),
        ]);

        $eligibleApprovedPlayers = DB::table('competition_registrations as registrations')
            ->join('users', 'users.id', '=', 'registrations.user_id')
            ->join('players', 'players.user_id', '=', 'registrations.user_id')
            ->where('registrations.competition_id', $competition->getKey())
            ->where('registrations.status', 'approved')
            ->where('users.type', 'user')
            ->where('users.status', 'ACTIVE')
            ->whereNull('users.deleted_at')
            ->where('players.admin_blocked', false)
            ->whereNull('players.deleted_at')
            ->distinct()
            ->count('players.id');
        $generatedMatchCount = $competition->matches()->count();
        $generatedRoundCount = $generatedMatchCount === 0
            ? 0
            : $competition->matches()->distinct()->count('round_number');
        $hasStarted = (bool) $competition->is_match_generated
            || in_array($competition->process_status, ['in_progress', 'completed'], true);
        $canGenerateFixtures = $competition->type === 'league'
            && $competition->format === 'round_robin'
            && !$hasStarted
            && $competition->process_status === 'waiting_registration'
            && $generatedMatchCount === 0
            && $eligibleApprovedPlayers >= 2;

        $competition->setAttribute('eligible_approved_players_count', (int) $eligibleApprovedPlayers);
        $competition->setAttribute('generated_match_count', (int) $generatedMatchCount);
        $competition->setAttribute('generated_round_count', (int) $generatedRoundCount);
        $competition->setAttribute('has_started', $hasStarted);
        $competition->setAttribute('can_generate_fixtures', $canGenerateFixtures);
        $competition->setAttribute(
            'expected_fixture_round_count',
            $canGenerateFixtures
                ? ($eligibleApprovedPlayers % 2 === 0 ? $eligibleApprovedPlayers - 1 : $eligibleApprovedPlayers)
                : null,
        );
        $competition->setAttribute(
            'expected_fixture_match_count',
            $canGenerateFixtures ? intdiv($eligibleApprovedPlayers * ($eligibleApprovedPlayers - 1), 2) : null,
        );
        $competition->setAttribute('registration_open', $this->isRegistrationOpenForOrganizer($competition));

        return $competition;
    }

    private function isRegistrationOpenForOrganizer(Competition $competition): bool
    {
        if ($competition->status !== 'published'
            || !in_array($competition->visibility, ['public', 'unlisted'], true)
            || $competition->process_status !== 'waiting_registration'
            || $competition->is_match_generated
            || !in_array($competition->registration_type, ['open', 'invite_only'], true)) {
            return false;
        }

        $timezone = $this->isValidTimezone($competition->timezone)
            ? $competition->timezone
            : config('app.timezone');
        $today = CarbonImmutable::now($timezone)->toDateString();
        if (($competition->registration_start_date?->toDateString() ?? $competition->registration_start_date) > $today
            || ($competition->registration_deadline?->toDateString() ?? $competition->registration_deadline) < $today) {
            return false;
        }

        $isAutomaticFreeApproval = !$competition->approval_required
            && preg_match('/[1-9]/', (string) ($competition->entry_fee ?? '0.00')) !== 1;
        if ($isAutomaticFreeApproval && $competition->max_players !== null) {
            $approvedCount = (int) ($competition->approved_registrations_count ?? 0);
            if ($approvedCount >= (int) $competition->max_players) {
                return false;
            }
        }

        return true;
    }

    public function uploadDocument(User $user, Competition $competition, UploadedFile $file): CompetitionDocument
    {
        Gate::forUser($user)->authorize('manage', $competition);
        $newFiles = [];

        try {
            return DB::transaction(function () use ($competition, $file, &$newFiles): CompetitionDocument {
                return $this->persistDocument($competition, $file, $newFiles);
            }, 1);
        } catch (Throwable $exception) {
            $this->deleteFiles($newFiles);
            throw $exception;
        }
    }

    public function listDocuments(User $user, Competition $competition): Collection
    {
        Gate::forUser($user)->authorize('manage', $competition);

        return $competition->documents()->orderBy('id')->get();
    }

    public function deleteDocument(User $user, Competition $competition, int $documentId): void
    {
        Gate::forUser($user)->authorize('manage', $competition);
        $storedPath = null;
        DB::transaction(function () use ($competition, $documentId, &$storedPath): void {
            $document   = $competition->documents()->whereKey($documentId)->lockForUpdate()->firstOrFail();
            $storedPath = $document->stored_path;
            $document->delete();
        }, 3);
        $this->deleteFiles([$storedPath]);
    }

    private function loadDetails(Competition $competition): Competition
    {
        return $competition->loadCount([
            'registrations as approved_players_count' => fn (Builder $registrations) => $registrations
                ->where('status', CompetitionRegistration::STATUS_APPROVED),
        ])->load([
            'organizer:id,user_id,name,logo',
            'country:id,name,iso2,iso3,flag_emoji',
            'tags:id,name,slug',
            'venues'       => fn($query) => $query->select([
                'venues.id', 'venues.organizer_id', 'venues.country_id', 'venues.name', 'venues.city',
                'venues.address', 'venues.table_count', 'venues.contact_person', 'venues.contact_number',
                'venues.image', 'venues.notes', 'venues.latitude', 'venues.longitude',
                'venues.is_active', 'venues.is_default', 'venues.created_at', 'venues.updated_at',
            ])->with('country:id,name,iso2,iso3,flag_emoji'),
            'primaryVenue' => fn($query) => $query->select([
                'venues.id', 'venues.organizer_id', 'venues.country_id', 'venues.name', 'venues.city',
                'venues.address', 'venues.table_count', 'venues.contact_person', 'venues.contact_number',
                'venues.image', 'venues.notes', 'venues.latitude', 'venues.longitude',
                'venues.is_active', 'venues.is_default', 'venues.created_at', 'venues.updated_at',
            ])->with('country:id,name,iso2,iso3,flag_emoji'),
            'documents:id,competition_id,original_filename,stored_path,mime_type,file_size,created_at',
        ]);
    }

    private function loadMutationDetails(Competition $competition): Competition
    {
        $competition = $this->loadDetails($competition);
        $participants = $competition->registrations()
            ->where('status', CompetitionRegistration::STATUS_APPROVED)
            ->with(['user:id,name,is_placeholder', 'user.player:id,user_id,full_name,image,is_placeholder'])
            ->orderBy('id')
            ->get(['id', 'user_id', 'status', 'registration_source', 'approved_at'])
            ->map(function (CompetitionRegistration $registration): array {
                $user = $registration->user;
                $player = $user?->player;
                return [
                    'player_id' => $player?->id,
                    'registration_id' => $registration->id,
                    'name' => $player?->full_name ?: $user?->name,
                    'image' => $player?->image,
                    'is_placeholder' => (bool) ($user?->is_placeholder || $player?->is_placeholder),
                    'status' => $registration->status,
                    'registration_source' => $registration->registration_source,
                    'approved_at' => $registration->approved_at,
                ];
            })->values()->all();
        $competition->setAttribute('mutation_participants', $participants);
        return $competition;
    }

    private function effectiveSubscription(Organizer $organizer): ?Subscription
    {
        $subscriptions = Subscription::query()->where('user_id', $organizer->user_id)->effective()->lockForUpdate()->get();
        $hasManagedHistory = Subscription::query()->where('user_id', $organizer->user_id)->whereNotNull('number_of_competitions')->exists();
        if ($subscriptions->count() > 1 && !$hasManagedHistory && $subscriptions->every(fn ($item) => $item->number_of_competitions === null && $item->max_players_per_competition === null)) {
            return null; // Historical overlapping subscriptions have no attributable entitlement.
        }
        if ($subscriptions->count() > 1) {
            throw ValidationException::withMessages(['subscription' => 'Multiple effective subscriptions require administrator resolution.']);
        }
        $subscription = $subscriptions->first();
        if ($hasManagedHistory && (!$subscription || $subscription->number_of_competitions === null)) {
            throw ValidationException::withMessages(['subscription' => 'An effective subscription is required.']);
        }
        return $subscription;
    }

    private function assertSubscriptionCapacity(?Subscription $subscription, mixed $capacity): void
    {
        if ($subscription && $subscription->max_players_per_competition !== null
            && ($capacity === null || (int) $capacity > $subscription->max_players_per_competition)) {
            throw ValidationException::withMessages(['max_players' => 'Competition capacity must not exceed the assigned subscription limit.']);
        }
    }

    private function lockOrganizer(User $user): Organizer
    {
        $organizer = Organizer::query()->where('user_id', $user->getKey())->lockForUpdate()->first();
        if (!$user->is_organizer || !$organizer || (!$user->organizer_profile_complete && (!$organizer->country_id || !$organizer->name || !$organizer->email || !$organizer->phone || !$organizer->getRawOriginal('logo') || !$organizer->established_at))) {
            throw new AuthorizationException('An organizer profile is required to manage competitions.');
        }

        return $organizer;
    }

    /** @param array<int, int|string> $venueIds */
    private function assertAuthorizedVenues(Organizer $organizer, array $venueIds, int|string|null $primaryVenueId): void
    {
        $ids = array_values(array_unique(array_map('intval', $venueIds)));
        if ($primaryVenueId !== null && !in_array((int)$primaryVenueId, $ids, true)) {
            throw ValidationException::withMessages([
                'primary_venue_id' => 'The primary venue must be included in venues.',
            ]);
        }
        if ($ids === []) {
            return;
        }

        $ownedCount = $organizer->venues()->whereIn('id', $ids)->lockForUpdate()->count();
        if ($ownedCount !== count($ids)) {
            throw ValidationException::withMessages([
                'venues' => 'Every selected venue must belong to your organizer profile.',
            ]);
        }
    }

    /** @param array<int, string> $names
     * @return array<int, int>
     */
    private function resolveTags(array $names): array
    {
        $ids = [];
        foreach ($names as $name) {
            $normalizedName = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
            $slug           = Str::slug($normalizedName);
            if ($slug === '') {
                throw ValidationException::withMessages(['tags' => 'Each tag must include letters or numbers.']);
            }

            try {
                $tag = Tag::query()->firstOrCreate(['slug' => $slug], ['name' => $normalizedName]);
            } catch (QueryException $exception) {
                $tag = Tag::query()->where('slug', $slug)->first();
                if (!$tag) {
                    throw $exception;
                }
            }
            $ids[] = $tag->getKey();
        }

        return array_values(array_unique($ids));
    }

    private function assertEffectiveConfiguration(Competition $competition): void
    {
        if ($competition->type === 'league' && $competition->format !== 'round_robin') {
            $competition->format = 'round_robin';
            $competition->save();
        }

        $rulesets = [
            'Pool'    => ['World Pool Rules', 'International Rules', 'Custom Rules', 'CueStandings 7-Ball Manual Result v1', 'WPA Rules of Heyball effective 2025-08-16'],
            'Snooker' => ['World Snooker Rules', 'Custom Rules', 'World Snooker Shoot Out Rules'],
        ];
        if ($competition->game_type && $competition->discipline
            && !collect(config('disciplines'))->contains(fn(array $option) => $option['name'] === $competition->discipline && $option['game_type'] === $competition->game_type
            )) {
            throw ValidationException::withMessages(['discipline' => 'The discipline must belong to the selected game type.']);
        }
        $discipline = collect(config('disciplines'))->firstWhere('name', $competition->discipline);
        $requiredRuleset = $discipline['ruleset'] ?? null;
        if ($requiredRuleset !== null && $competition->ruleset !== $requiredRuleset) {
            throw ValidationException::withMessages(['ruleset' => 'This discipline requires the published ruleset: '.$requiredRuleset.'.']);
        }
        if (($discipline['scoring_profile']['mode'] ?? null) === 'point_based'
            && ($competition->win_condition_type !== 'race_to' || (int) $competition->race_to < 1)) {
            throw ValidationException::withMessages(['win_condition_type' => 'This point-based discipline requires a positive race_to points target.']);
        }
        if ($competition->game_type && $competition->ruleset
            && !in_array($competition->ruleset, $rulesets[$competition->game_type] ?? [], true)) {
            throw ValidationException::withMessages(['ruleset' => 'The ruleset must belong to the selected game type.']);
        }
    }

    private function assertEffectiveDates(Competition $competition): void
    {
        $dateRules = [
            ['start_date', 'end_date'],
            ['registration_start_date', 'registration_deadline'],
            ['registration_deadline', 'start_date'],
        ];
        foreach ($dateRules as [$earlier, $later]) {
            if ($competition->{$earlier} && $competition->{$later}
                && $competition->{$earlier} > $competition->{$later}) {
                throw ValidationException::withMessages([
                    $later => "The {$later} must be on or after {$earlier}.",
                ]);
            }
        }
    }

    /**
     * Apply the product-approved omission defaults to tournament and league creates.
     * Explicit nulls remain null; only absent keys receive defaults.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function applyCreateDefaults(
        array $data,
        mixed $organizerTimezone,
        CarbonImmutable $createdAt,
    ): array {
        $profileTimezone = $this->isValidTimezone($organizerTimezone)
            ? $organizerTimezone
            : null;

        if (!array_key_exists('timezone', $data)) {
            if ($profileTimezone === null) {
                throw ValidationException::withMessages([
                    'timezone' => 'A valid timezone must be configured on the organizer profile before creating a competition without a timezone.',
                ]);
            }
            $data['timezone'] = $profileTimezone;
        }

        if (!array_key_exists('registration_start_date', $data)) {
            if ($profileTimezone === null) {
                throw ValidationException::withMessages([
                    'timezone' => 'A valid timezone must be configured on the organizer profile to determine the registration start date.',
                ]);
            }
            $data['registration_start_date'] = $createdAt
                ->setTimezone($profileTimezone)
                ->toDateString();
        }

        if (!array_key_exists('registration_deadline', $data)) {
            $registrationStart = $data['registration_start_date'];
            $data['registration_deadline'] = $registrationStart === null
                ? null
                : CarbonImmutable::parse((string) $registrationStart, 'UTC')
                    ->addMonthNoOverflow()
                    ->toDateString();
        }

        $defaults = [
            'visibility' => 'public',
            'registration_type' => 'open',
            'approval_required' => true,
            'start_date' => null,
            'end_date' => null,
            'check_in_time' => null,
            'first_match_time' => null,
            'last_match_time' => null,
            'checkout_time' => null,
            'estimated_match_value' => null,
            'estimated_match_type' => null,
            'support_contact' => null,
            'contact_email' => null,
            'whatsapp' => null,
            'dress_type' => null,
            'refund_policy' => null,
            'stream_url' => null,
            'player_requirements' => null,
        ];

        foreach ($defaults as $field => $value) {
            if (!array_key_exists($field, $data)) {
                $data[$field] = $value;
            }
        }

        return $data;
    }

    private function isValidTimezone(mixed $timezone): bool
    {
        return is_string($timezone)
            && in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true);
    }

    /** @param array<string, mixed> $data */
    private function storeCover(array &$data, ?string &$newCover): void
    {
        if (($data['cover'] ?? null) instanceof UploadedFile) {
            $newCover = $data['cover']->store('competitions/covers', 'uploads');
            if (!$newCover) {
                throw new RuntimeException('Unable to store the competition cover.');
            }
            $data['cover'] = $newCover;
        } else {
            unset($data['cover']);
        }
    }

    /** @param array<int, string> $newFiles */
    private function persistDocument(
        Competition  $competition,
        UploadedFile $file,
        array        &$newFiles,
    ): CompetitionDocument {
        $storedPath = $file->store('competitions/documents', 'uploads');
        if (!$storedPath) {
            throw new RuntimeException('Unable to store the competition document.');
        }
        $newFiles[] = $storedPath;

        return $competition->documents()->create([
            'original_filename' => basename($file->getClientOriginalName()),
            'stored_path'       => $storedPath,
            'mime_type'         => 'application/pdf',
            'file_size'         => $file->getSize(),
        ]);
    }

    /** @param array<int, string|null> $paths */
    private function deleteFiles(array $paths): void
    {
        $paths = array_values(array_filter($paths));
        if ($paths !== []) {
            Storage::disk('uploads')->delete($paths);
        }
    }
}
