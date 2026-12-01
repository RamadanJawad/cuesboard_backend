<?php

namespace App\Services\Registration;

use App\Jobs\SendRegistrationPaymentLinkJob;
use App\Models\Competition\Competition;
use App\Models\Competition\CompetitionInvitation;
use App\Models\Organizer\Organizer;
use App\Models\Player\Player;
use App\Models\Registration\CompetitionRegistration;
use App\Models\Registration\RegistrationPaymentProof;
use App\Models\Registration\RegistrationStatusHistory;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Competition\LeagueCompetitionReadService;
use App\Services\Competition\PlaceholderPlayerProvisioningService;
use App\Services\Notifications\DatabaseNotificationService;
use App\Support\CompetitionPlayerName;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

class CompetitionRegistrationService
{
    public function __construct(
        private readonly LeagueCompetitionReadService $leagueReadService,
        private readonly DatabaseNotificationService $notifications,
        private readonly PlaceholderPlayerProvisioningService $placeholderPlayers,
    ) {}

    private const DETAIL_RELATIONS = [
        'competition:id,type,name,cover,start_date,end_date,registration_deadline,max_players,is_match_generated,process_status',
        'user:id,name,is_placeholder',
        'user.player:id,user_id,full_name,image,is_placeholder',
        'paymentProof',
        'paymentProofAttempts',
        'paymentMethodHistory.actor:id,name',
        'statusHistory.actor:id,name',
    ];

    private const TRANSITIONS = [
        'pending' => ['payment_link_sent', 'approved', 'rejected'],
        'payment_link_sent' => ['pending', 'payment_under_review', 'approved', 'rejected'],
        'payment_under_review' => ['approved', 'payment_rejected', 'payment_link_sent'],
        'approved' => ['rejected'],
    ];

    /** @param array{status?: string, per_page?: int, page?: int} $filters */
    public function listForPlayer(User $user, array $filters): LengthAwarePaginator
    {
        $query = CompetitionRegistration::query()
            ->select([
                'id', 'competition_id', 'user_id', 'status', 'created_at', 'approved_at',
                'entry_fee_amount', 'currency', 'registration_source', 'payment_method',
                'payment_waived_at', 'payment_waived_by', 'payment_rejection_reason',
                'payment_instructions_sent_at', 'payment_link_prepared_at', 'payment_link_sent_at',
            ])
            ->with([
                'competition:id,type,name,cover,start_date,end_date',
            ])
            ->withExists('paymentProof')
            ->where('user_id', $user->getKey());

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->orderByDesc('created_at')->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 12));
    }

    /** @param array{filter?: string, per_page?: int, page?: int} $filters */
    public function listApprovedCompetitionsForPlayer(User $user, array $filters): LengthAwarePaginator
    {
        $today = Carbon::now(config('app.timezone'))->toDateString();
        $query = CompetitionRegistration::query()
            ->select([
                'competition_registrations.id',
                'competition_registrations.competition_id',
                'competition_registrations.user_id',
                'competition_registrations.approved_at',
            ])
            ->join('competitions', 'competitions.id', '=', 'competition_registrations.competition_id')
            ->where('competition_registrations.user_id', $user->getKey())
            ->where('competition_registrations.status', CompetitionRegistration::STATUS_APPROVED)
            ->with(['competition:id,type,name,cover,city,start_date,end_date,game_type,discipline,format,entry_fee,prize_pool,currency,status,process_status']);

        match ($filters['filter'] ?? null) {
            'upcoming' => $query->where('competitions.start_date', '>', $today),
            'live' => $query
                ->whereNotNull('competitions.start_date')
                ->whereNotNull('competitions.end_date')
                ->where('competitions.start_date', '<=', $today)
                ->where('competitions.end_date', '>=', $today),
            'completed' => $query->where('competitions.end_date', '<', $today),
            default => null,
        };

        $paginator = $query->orderByDesc('competition_registrations.created_at')
            ->orderByDesc('competition_registrations.id')
            ->paginate((int) ($filters['per_page'] ?? 12));

        $playerId = (int) $user->player()->value('id');
        foreach ($paginator->getCollection() as $registration) {
            $competition = $registration->competition;
            if (!$competition) {
                continue;
            }

            $result = null;
            if ($competition->process_status === 'completed') {
                $result = [
                'place' => null,
                'outcome' => null,
                'place_status' => 'not_available',
                ];
            }

            if ($competition->process_status === 'completed') {
                $result['outcome'] = 'completed';
                if ($competition->type === 'league' && $competition->format === 'round_robin') {
                    $row = $this->leagueReadService->standingForPlayer($competition, $user->player);
                    if ($row) {
                        $result['place'] = (int) $row['position'];
                        $result['outcome'] = $result['place'] === 1 ? 'winner' : 'ranked';
                        $result['place_status'] = 'final';
                    }
                } elseif ($competition->type === 'tournament' && $competition->format === 'single_elimination') {
                    $final = $competition->matches()
                        ->where('round_type', 'final')
                        ->where('status', 'completed')
                        ->whereNotNull('winner_id')
                        ->first(['winner_id', 'loser_id']);
                    if ($final && (int) $final->winner_id === $playerId) {
                        $result = ['place' => 1, 'outcome' => 'winner', 'place_status' => 'final'];
                    } elseif ($final && (int) $final->loser_id === $playerId) {
                        $result = ['place' => 2, 'outcome' => 'finalist', 'place_status' => 'final'];
                    }
                }
            }

            $competition->setAttribute('player_result', $result);
        }

        return $paginator;
    }

    /** @param array{status?: string, search?: string, sort?: string, per_page?: int, page?: int} $filters */
    public function listForOrganizer(User $user, int $competitionId, array $filters): LengthAwarePaginator
    {
        return $this->organizerRegistrationsQuery($user, $filters, $competitionId)
            ->paginate((int) ($filters['per_page'] ?? 12));
    }

    /** @param array{status?: string, type?: string, competition_id?: int, search?: string, sort?: string, per_page?: int, page?: int, return_all?: bool|string|int} $filters */
    public function listAllForOrganizer(User $user, array $filters): LengthAwarePaginator|Collection
    {
        $query = $this->organizerRegistrationsQuery($user, $filters);

        if (filter_var($filters['return_all'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return $query->get();
        }

        return $query->paginate((int) ($filters['per_page'] ?? 12));
    }

    public function joinCompetition(
        User $actor,
        int $competitionId,
        ?string $notes = null,
        ?string $paymentMethod = null,
    ): CompetitionRegistration
    {
        try {
            return DB::transaction(function () use ($actor, $competitionId, $notes, $paymentMethod): CompetitionRegistration {
                $user = User::query()->whereKey($actor->getKey())->lockForUpdate()->firstOrFail();
                if ($user->type !== 'user' || $user->status !== 'ACTIVE'
                    || !Player::query()->where('user_id', $user->getKey())->exists()) {
                    throw new AuthorizationException('An active Player profile is required to register.');
                }

                $competition = Competition::query()->whereKey($competitionId)->lockForUpdate()->firstOrFail();
                $this->assertCompetitionCanBeJoined($competition, $user);

                $duplicate = CompetitionRegistration::query()
                    ->where('competition_id', $competition->getKey())
                    ->where('user_id', $user->getKey())
                    ->whereIn('status', CompetitionRegistration::ACTIVE_STATUSES)
                    ->exists();
                if ($duplicate) {
                    throw new ConflictHttpException('You already have an active registration for this competition.');
                }

                $feeAmount = (string) ($competition->entry_fee ?? '0.00');
                if (str_starts_with($feeAmount, '-')) {
                    throw new ConflictHttpException('This competition has an invalid entry fee.');
                }
                $isPaid = $this->hasPositiveAmount($feeAmount);
                $currency = $isPaid ? $competition->currency : null;
                if ($isPaid && !$currency) {
                    throw new ConflictHttpException('This competition is missing its payment currency.');
                }

                if ($isPaid && $paymentMethod === null && $competition->accepted_payment_methods !== null) {
                    throw ValidationException::withMessages(['payment_method' => 'Choose an enabled payment method.']);
                }
                if ($isPaid && $paymentMethod !== null && !in_array($paymentMethod, $competition->enabledPaymentMethods(), true)) {
                    throw ValidationException::withMessages(['payment_method' => 'The selected payment method is not enabled for this competition.']);
                }
                if (!$isPaid && $paymentMethod !== null) {
                    throw ValidationException::withMessages(['payment_method' => 'Free registrations do not require a payment method.']);
                }

                $isAutomaticFreeApproval = !$isPaid && !$competition->approval_required;
                if ($isAutomaticFreeApproval) {
                    $this->assertCapacityAvailable($competition);
                }

                $initialStatus = $isAutomaticFreeApproval
                    ? CompetitionRegistration::STATUS_APPROVED
                    : CompetitionRegistration::STATUS_PENDING;

                $this->assertTransition(null, $initialStatus);
                $registration = CompetitionRegistration::query()->create([
                    'competition_id' => $competition->getKey(),
                    'user_id' => $user->getKey(),
                    'notes' => $notes === null || trim($notes) === '' ? null : trim($notes),
                    'status' => $initialStatus,
                    'registration_source' => CompetitionRegistration::SOURCE_PLAYER,
                    'payment_method' => $isPaid ? $paymentMethod : null,
                    'entry_fee_amount' => $feeAmount,
                    'currency' => $currency,
                    'approved_at' => $isAutomaticFreeApproval ? now() : null,
                ]);

                $this->recordTransition(
                    $registration,
                    null,
                    $initialStatus,
                    $isAutomaticFreeApproval ? null : $user->getKey(),
                );

                $invitation = CompetitionInvitation::query()
                    ->where('competition_id', $competition->getKey())
                    ->where('user_id', $user->getKey())
                    ->lockForUpdate()
                    ->first();

                if ($invitation) {
                    $playerName = $user->player?->full_name ?: $user->name;
                    $acceptedBodyEn = $initialStatus === CompetitionRegistration::STATUS_APPROVED
                        ? sprintf('%s accepted your invitation to %s and is now registered.', $playerName, $competition->name)
                        : sprintf('%s accepted your invitation to %s and submitted a registration awaiting your approval.', $playerName, $competition->name);
                    $acceptedBodyAr = $initialStatus === CompetitionRegistration::STATUS_APPROVED
                        ? sprintf('قبل %s دعوتك إلى %s وأصبح مسجّلًا.', $playerName, $competition->name)
                        : sprintf('قبل %s دعوتك إلى %s وأرسل طلب تسجيل بانتظار موافقتك.', $playerName, $competition->name);
                    $organizerId = $this->activeOrganizerUserId($competition);
                    $this->notifications->dispatchSimple(
                        $organizerId === null ? [] : [$organizerId],
                        'competition.invitation.accepted',
                        'Invitation Accepted',
                        $acceptedBodyEn,
                        'تم قبول الدعوة',
                        $acceptedBodyAr,
                        'registration',
                        $registration->getKey(),
                        'registration:'.$registration->getKey().':invitation-accepted',
                        (int) $user->getKey(),
                    );
                } elseif ($initialStatus === CompetitionRegistration::STATUS_PENDING) {
                    $playerName = $user->player?->full_name ?: $user->name;
                    $organizerId = $this->activeOrganizerUserId($competition);
                    $this->notifications->dispatchSimple(
                        $organizerId === null ? [] : [$organizerId],
                        'competition.join_request.received',
                        'New Join Request',
                        sprintf('%s requested to join %s.', $playerName, $competition->name),
                        'طلب انضمام جديد',
                        sprintf('طلب %s الانضمام إلى %s.', $playerName, $competition->name),
                        'registration',
                        $registration->getKey(),
                        'registration:'.$registration->getKey().':join-request',
                        (int) $user->getKey(),
                    );
                }

                if ($isAutomaticFreeApproval) {
                    $this->incrementPlayerCompetitionCount($registration, $competition->type);
                }

                return $registration->load(self::DETAIL_RELATIONS);
            }, 3);
        } catch (QueryException $exception) {
            if ($this->isActiveRegistrationUniqueViolation($exception)) {
                throw new ConflictHttpException('You already have an active registration for this competition.', $exception);
            }

            throw $exception;
        }
    }

    /**
     * Apply Organizer-selected roster additions and removals to the official
     * registration records. Player IDs in the API are Player Profile IDs.
     *
     * @param array<int, int|string> $playerIdsToAdd
     * @param array<int, int|string> $playerIdsToRemove
     * @param array<int, string> $playerNamesToAdd
     */
    public function updateOrganizerRoster(
        User $actor,
        Competition $competition,
        array $playerIdsToAdd,
        array $playerIdsToRemove,
        string $addField = 'player_ids_to_add',
        array $playerNamesToAdd = [],
    ): void {
        if ($playerIdsToAdd === [] && $playerIdsToRemove === [] && $playerNamesToAdd === []) {
            return;
        }

        try {
            DB::transaction(function () use ($actor, $competition, $playerIdsToAdd, $playerIdsToRemove, $addField, $playerNamesToAdd): void {
                $organizer = $this->organizerFor($actor);
                $lockedCompetition = Competition::query()
                    ->whereKey($competition->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                if ((int) $lockedCompetition->organizer_id !== (int) $organizer->getKey()) {
                    throw (new ModelNotFoundException())->setModel(Competition::class, [$competition->getKey()]);
                }

                $this->assertRosterCanBeChanged($lockedCompetition);

                $addIds = array_map('intval', $playerIdsToAdd);
                $removeIds = array_map('intval', $playerIdsToRemove);
                if (count($addIds) !== count(array_unique($addIds))
                    || count($removeIds) !== count(array_unique($removeIds))) {
                    throw ValidationException::withMessages(['player_ids' => 'A Player Profile may only appear once in each roster change array.']);
                }
                if (array_intersect($addIds, $removeIds) !== []) {
                    throw ValidationException::withMessages([
                        'player_ids_to_add' => 'A Player Profile cannot be added and removed in the same request.',
                    ]);
                }

                if (count($playerNamesToAdd) > 100) {
                    throw ValidationException::withMessages([
                        'player_names' => 'A maximum of 100 new player names may be submitted at a time.',
                    ]);
                }
                $normalizedPlayerNames = [];
                foreach ($playerNamesToAdd as $index => $name) {
                    $normalizedName = CompetitionPlayerName::normalize($name);
                    if ($normalizedName === null || $normalizedName === '' || mb_strlen($normalizedName) > 255) {
                        throw ValidationException::withMessages([
                            'player_names.'.(string) $index => 'Each player name must contain 1 to 255 characters and no control characters.',
                        ]);
                    }
                    $normalizedPlayerNames[] = $normalizedName;
                }

                $playersToAdd = collect();
                if ($addIds !== []) {
                    $playersToAdd = Player::query()
                        ->whereIn('id', $addIds)
                        ->where('is_placeholder', false)
                        ->where('admin_blocked', false)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get(['id', 'user_id']);
                    $eligibleUsers = User::query()
                        ->whereIn('id', $playersToAdd->pluck('user_id'))
                        ->where('type', 'user')
                        ->where('status', 'ACTIVE')
                        ->where('is_placeholder', false)
                        ->whereNull('deleted_at')
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get(['id'])
                        ->keyBy('id');

                    if ($playersToAdd->count() !== count($addIds)
                        || $eligibleUsers->count() !== $playersToAdd->count()) {
                        throw ValidationException::withMessages([
                            $addField => 'Every selected Player Profile must belong to an active, eligible player account.',
                        ]);
                    }
                }

                $playersToRemove = collect();
                if ($removeIds !== []) {
                    $playersToRemove = Player::withTrashed()
                        ->whereIn('id', $removeIds)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get(['id', 'user_id']);
                    if ($playersToRemove->count() !== count($removeIds)) {
                        throw ValidationException::withMessages([
                            'player_ids_to_remove' => 'Every selected Player Profile must exist.',
                        ]);
                    }
                }

                $removeRegistrations = collect();
                if ($playersToRemove->isNotEmpty()) {
                    $removeRegistrations = CompetitionRegistration::query()
                        ->where('competition_id', $lockedCompetition->getKey())
                        ->whereIn('user_id', $playersToRemove->pluck('user_id'))
                        ->whereIn('status', CompetitionRegistration::ACTIVE_STATUSES)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get();

                    if ($removeRegistrations->count() !== $playersToRemove->count()
                        || $removeRegistrations->contains(fn (CompetitionRegistration $registration) =>
                            $registration->status !== CompetitionRegistration::STATUS_APPROVED)) {
                        throw new ConflictHttpException('Only currently approved participants can be removed from the roster.');
                    }

                    foreach ($removeRegistrations as $registration) {
                        $this->assertApprovedRegistrationCanBeRemoved($registration);
                    }
                }

                if ($playersToAdd->isNotEmpty()) {
                    $activeUserIds = CompetitionRegistration::query()
                        ->where('competition_id', $lockedCompetition->getKey())
                        ->whereIn('user_id', $playersToAdd->pluck('user_id'))
                        ->whereIn('status', CompetitionRegistration::ACTIVE_STATUSES)
                        ->pluck('user_id')
                        ->map(fn ($id) => (int) $id)
                        ->all();
                    if ($activeUserIds !== []) {
                        throw new ConflictHttpException('One or more selected players already have an active registration for this competition.');
                    }
                }

                $approvedCount = (int) CompetitionRegistration::query()
                    ->where('competition_id', $lockedCompetition->getKey())
                    ->where('status', CompetitionRegistration::STATUS_APPROVED)
                    ->count();
                $finalCount = $approvedCount - $removeRegistrations->count()
                    + $playersToAdd->count() + count($normalizedPlayerNames);
                if ($lockedCompetition->max_players !== null && $finalCount > (int) $lockedCompetition->max_players) {
                    throw new ConflictHttpException('The resulting roster exceeds this competition’s player capacity.');
                }
                if ($lockedCompetition->subscription_id !== null) {
                    $subscriptionCapacity = Subscription::query()
                        ->whereKey($lockedCompetition->subscription_id)
                        ->lockForUpdate()
                        ->value('max_players_per_competition');
                    if ($subscriptionCapacity !== null && $finalCount > (int) $subscriptionCapacity) {
                        throw new ConflictHttpException('The resulting roster exceeds the competition subscription’s player limit.');
                    }
                }

                foreach ($removeRegistrations as $registration) {
                    $this->rejectRegistration($actor, (int) $registration->getKey(), 'Removed from the roster by the Organizer.');
                }

                $placeholderProfiles = collect();
                foreach ($normalizedPlayerNames as $name) {
                    $placeholderProfiles->push(
                        $this->placeholderPlayers->create($name, $organizer)['player'],
                    );
                }

                $feeAmount = (string) ($lockedCompetition->entry_fee ?? '0.00');
                if (str_starts_with($feeAmount, '-')) {
                    throw new ConflictHttpException('This competition has an invalid entry fee.');
                }
                $isPaid = $this->hasPositiveAmount($feeAmount);
                if ($isPaid && !$lockedCompetition->currency) {
                    throw new ConflictHttpException('This competition is missing its payment currency.');
                }

                foreach ($playersToAdd->concat($placeholderProfiles) as $player) {
                    $this->assertTransition(null, CompetitionRegistration::STATUS_APPROVED);
                    $registration = CompetitionRegistration::query()->create([
                        'competition_id' => $lockedCompetition->getKey(),
                        'user_id' => $player->user_id,
                        'status' => CompetitionRegistration::STATUS_APPROVED,
                        'registration_source' => CompetitionRegistration::SOURCE_ORGANIZER_DIRECT,
                        'payment_method' => null,
                        'payment_waived_at' => $isPaid ? now() : null,
                        'payment_waived_by' => $isPaid ? $actor->getKey() : null,
                        'entry_fee_amount' => $feeAmount,
                        'currency' => $isPaid ? $lockedCompetition->currency : null,
                        'approved_at' => now(),
                        'reviewed_at' => now(),
                        'reviewed_by' => $actor->getKey(),
                    ]);
                    $history = $this->recordTransition(
                        $registration,
                        null,
                        CompetitionRegistration::STATUS_APPROVED,
                        (int) $actor->getKey(),
                        'Directly enrolled by the Organizer.',
                    );

                    $this->incrementPlayerCompetitionCount($registration, $lockedCompetition->type);
                    $this->notifications->dispatchSimple(
                        [(int) $player->user_id],
                        'competition.registration.organizer_enrolled',
                        'You are registered',
                        sprintf('The Organizer registered you for %s. No action is required.', $lockedCompetition->name),
                        'تم تسجيلك',
                        sprintf('قام المنظّم بتسجيلك في %s. لا يلزم اتخاذ أي إجراء.', $lockedCompetition->name),
                        'registration',
                        $registration->getKey(),
                        'registration-status:'.$history->getKey().':organizer-enrolled',
                        (int) $actor->getKey(),
                    );
                }
            }, 3);
        } catch (QueryException $exception) {
            if ($this->isActiveRegistrationUniqueViolation($exception)) {
                throw new ConflictHttpException('One or more selected players already have an active registration for this competition.', $exception);
            }
            throw $exception;
        }
    }

    public function getForPlayer(User $user, int $registrationId): CompetitionRegistration
    {
        return CompetitionRegistration::query()
            ->where('user_id', $user->getKey())
            ->with(self::DETAIL_RELATIONS)
            ->findOrFail($registrationId);
    }

    public function getForOrganizer(User $user, int $registrationId): CompetitionRegistration
    {
        $organizer = $this->organizerFor($user);

        return CompetitionRegistration::query()
            ->whereHas('competition', fn (Builder $query) => $query->where('organizer_id', $organizer->getKey()))
            ->with(self::DETAIL_RELATIONS)
            ->findOrFail($registrationId);
    }

    public function preparePaymentLink(User $actor, int $registrationId, string $paymentLink): CompetitionRegistration
    {
        return DB::transaction(function () use ($actor, $registrationId, $paymentLink): CompetitionRegistration {
            [$competition, $registration] = $this->lockOrganizerRegistration($actor, $registrationId);
            if ($registration->status !== CompetitionRegistration::STATUS_PENDING) {
                throw new ConflictHttpException('A payment link can only be prepared for a pending registration.');
            }
            if (!$this->hasPositiveAmount($registration->entry_fee_amount)) {
                throw new ConflictHttpException('A payment link is only available for paid competitions.');
            }
            if ($registration->payment_method !== null
                && $registration->payment_method !== Competition::PAYMENT_METHOD_ONLINE_LINK) {
                throw new ConflictHttpException('This registration selected a different payment method.');
            }
            if ($registration->payment_method !== null
                && !in_array($registration->payment_method, $competition->enabledPaymentMethods(), true)) {
                throw new ConflictHttpException('The selected payment method is no longer enabled.');
            }

            $registration->forceFill([
                'payment_link' => $paymentLink,
                'payment_link_prepared_at' => now(),
                'payment_link_sent_at' => null,
                'payment_link_sent_by' => null,
                'payment_instructions' => null,
                'payment_instructions_sent_at' => now(),
                'payment_instructions_sent_by' => $actor->getKey(),
                'payment_rejection_reason' => null,
            ])->save();

            $history = $this->transition(
                $registration,
                CompetitionRegistration::STATUS_PAYMENT_LINK_SENT,
                $actor->getKey(),
            );

            $this->notifications->dispatchSimple(
                [$registration->user_id],
                'competition.payment_link.ready',
                'Payment Link Ready',
                sprintf('A payment link is ready for your registration in %s.', $competition->name),
                'رابط الدفع جاهز',
                sprintf('أصبح رابط الدفع متاحًا لتسجيلك في %s.', $competition->name),
                'registration',
                $registration->getKey(),
                'registration-status:'.$history->getKey(),
                (int) $actor->getKey(),
            );

            if ($registration->payment_method !== null) {
                $this->notifyPaymentInstructions(
                    $registration, $competition, $actor, $history->getKey(), Competition::PAYMENT_METHOD_ONLINE_LINK,
                );
            }

            SendRegistrationPaymentLinkJob::dispatch($registration->id, $actor->getKey())->afterCommit();

            return $registration->fresh()->load(self::DETAIL_RELATIONS);
        }, 3);
    }

    /** Issue bank or cash instructions after organizer review. */
    public function preparePaymentInstructions(User $actor, int $registrationId, array $instructions): CompetitionRegistration
    {
        $method = CompetitionRegistration::query()->whereKey($registrationId)->value('payment_method');
        if ($method === Competition::PAYMENT_METHOD_ONLINE_LINK || $method === null) {
            return $this->preparePaymentLink($actor, $registrationId, (string) ($instructions['payment_link'] ?? ''));
        }

        return DB::transaction(function () use ($actor, $registrationId, $instructions, $method): CompetitionRegistration {
            [$competition, $registration] = $this->lockOrganizerRegistration($actor, $registrationId);
            if ($registration->status !== CompetitionRegistration::STATUS_PENDING
                || !$this->hasPositiveAmount($registration->entry_fee_amount)) {
                throw new ConflictHttpException('Payment instructions can only be issued for a pending paid registration.');
            }
            if ($registration->payment_method !== $method
                || !in_array($method, $competition->enabledPaymentMethods(), true)) {
                throw new ConflictHttpException('The selected payment method is no longer enabled.');
            }

            $values = array_filter($instructions, fn ($value) => $value !== null && $value !== '');
            if ($method === Competition::PAYMENT_METHOD_BANK_TRANSFER
                && empty($values['account_number']) && empty($values['iban'])) {
                throw ValidationException::withMessages(['account_number' => 'Provide an account number or IBAN.']);
            }

            $registration->forceFill([
                'payment_instructions' => $values,
                'payment_instructions_sent_at' => now(),
                'payment_instructions_sent_by' => $actor->getKey(),
                'payment_rejection_reason' => null,
            ])->save();

            $history = $this->transition($registration, CompetitionRegistration::STATUS_PAYMENT_LINK_SENT, $actor->getKey());
            $this->notifyPaymentInstructions($registration, $competition, $actor, $history->getKey(), $method);

            return $registration->fresh()->load(self::DETAIL_RELATIONS);
        }, 3);
    }

    public function changePaymentMethod(User $actor, int $registrationId, string $paymentMethod): CompetitionRegistration
    {
        return DB::transaction(function () use ($actor, $registrationId, $paymentMethod): CompetitionRegistration {
            $registration = CompetitionRegistration::query()
                ->where('user_id', $actor->getKey())
                ->whereKey($registrationId)
                ->lockForUpdate()
                ->firstOrFail();
            $competition = Competition::query()->whereKey($registration->competition_id)->lockForUpdate()->firstOrFail();

            if (!in_array($registration->status, [CompetitionRegistration::STATUS_PENDING, CompetitionRegistration::STATUS_PAYMENT_LINK_SENT], true)
                || $registration->approved_at !== null || $registration->cash_received_at !== null) {
                throw new ConflictHttpException('The payment method can no longer be changed.');
            }
            $latestProof = $registration->paymentProof()->first();
            if ($registration->status === CompetitionRegistration::STATUS_PAYMENT_UNDER_REVIEW
                || ($latestProof && $latestProof->rejected_at === null)) {
                throw new ConflictHttpException('Resolve the current payment proof before changing methods.');
            }
            if (!$this->hasPositiveAmount($registration->entry_fee_amount)) {
                throw new ConflictHttpException('Free registrations do not have a payment method.');
            }
            if (!in_array($paymentMethod, $competition->enabledPaymentMethods(), true)) {
                throw ValidationException::withMessages(['payment_method' => 'The selected payment method is not enabled for this competition.']);
            }
            if ($registration->payment_method === $paymentMethod) {
                return $registration->load(self::DETAIL_RELATIONS);
            }

            $fromMethod = $registration->payment_method ?? Competition::PAYMENT_METHOD_ONLINE_LINK;
            DB::table('registration_payment_method_history')->insert([
                'registration_id' => $registration->getKey(),
                'from_method' => $fromMethod,
                'to_method' => $paymentMethod,
                'changed_by' => $actor->getKey(),
                'created_at' => now(),
            ]);

            $registration->forceFill([
                'payment_method' => $paymentMethod,
                'payment_link' => null,
                'payment_link_prepared_at' => null,
                'payment_link_sent_at' => null,
                'payment_link_sent_by' => null,
                'payment_instructions' => null,
                'payment_instructions_sent_at' => null,
                'payment_instructions_sent_by' => null,
                'payment_rejection_reason' => null,
                'cash_received_at' => null,
                'cash_received_by' => null,
            ])->save();

            if ($registration->status === CompetitionRegistration::STATUS_PAYMENT_LINK_SENT) {
                $this->transition($registration, CompetitionRegistration::STATUS_PENDING, $actor->getKey(), 'Payment method changed; previous instructions invalidated.');
            }

            $organizerId = $this->activeOrganizerUserId($competition);
            $this->notifications->dispatchSimple(
                $organizerId === null ? [] : [$organizerId],
                'competition.payment_method.changed', 'Payment Method Changed',
                sprintf('A player changed the payment method for a registration in %s.', $competition->name),
                'تم تغيير طريقة الدفع', sprintf('غيّر أحد اللاعبين طريقة الدفع في %s.', $competition->name),
                'registration', $registration->getKey(), 'payment-method:'.$registration->getKey().':'.now()->timestamp,
                (int) $actor->getKey(),
            );

            return $registration->fresh()->load(self::DETAIL_RELATIONS);
        }, 3);
    }

    public function confirmCashReceipt(User $actor, int $registrationId): CompetitionRegistration
    {
        return DB::transaction(function () use ($actor, $registrationId): CompetitionRegistration {
            [$competition, $registration] = $this->lockOrganizerRegistration($actor, $registrationId);
            if ($registration->payment_method !== Competition::PAYMENT_METHOD_CASH
                || !in_array($registration->status, [CompetitionRegistration::STATUS_PAYMENT_LINK_SENT, CompetitionRegistration::STATUS_PAYMENT_UNDER_REVIEW], true)
                || $registration->payment_instructions_sent_at === null) {
                throw new ConflictHttpException('Cash receipt can only be confirmed after cash instructions are issued.');
            }
            if ($registration->cash_received_at !== null) {
                throw new ConflictHttpException('Cash receipt has already been confirmed.');
            }

            $registration->forceFill(['cash_received_at' => now(), 'cash_received_by' => $actor->getKey()])->save();
            $this->notifications->dispatchSimple(
                [$registration->user_id], 'competition.cash.received', 'Cash Payment Received',
                sprintf('The organizer confirmed receipt of your cash payment for %s.', $competition->name),
                'تم تأكيد استلام الدفع النقدي', sprintf('أكد المنظّم استلام دفعتك النقدية لـ %s.', $competition->name),
                'registration', $registration->getKey(), 'cash-received:'.$registration->getKey(), (int) $actor->getKey(),
            );

            return $registration->fresh()->load(self::DETAIL_RELATIONS);
        }, 3);
    }

    /** Internal delivery lookup for the queued mail job. */
    public function preparedPaymentLinkForDelivery(int $registrationId): ?CompetitionRegistration
    {
        return CompetitionRegistration::query()
            ->with(['competition:id,name', 'user:id,name,email', 'user.player:id,user_id,full_name'])
            ->whereKey($registrationId)
            ->where('status', CompetitionRegistration::STATUS_PAYMENT_LINK_SENT)
            ->whereNotNull('payment_link')
            ->whereNotNull('payment_link_prepared_at')
            ->first();
    }

    /** Call only after the configured mail transport successfully accepts the message. */
    public function markPaymentLinkEmailDelivered(
        int $registrationId,
        ?int $senderId = null,
        ?string $preparedLink = null,
    ): CompetitionRegistration {
        return DB::transaction(function () use ($registrationId, $senderId, $preparedLink): CompetitionRegistration {
            $registration = CompetitionRegistration::query()->whereKey($registrationId)->lockForUpdate()->firstOrFail();

            if ($registration->payment_link_sent_at !== null
                && $registration->status === CompetitionRegistration::STATUS_PAYMENT_LINK_SENT) {
                return $registration->load(self::DETAIL_RELATIONS);
            }
            if ($registration->status !== CompetitionRegistration::STATUS_PAYMENT_LINK_SENT
                || !$this->hasPositiveAmount($registration->entry_fee_amount)
                || !$registration->payment_link
                || ($preparedLink !== null && !hash_equals($registration->payment_link, $preparedLink))) {
                throw new ConflictHttpException('The prepared payment link is no longer current.');
            }

            $registration->forceFill([
                'payment_link_sent_at' => now(),
                'payment_link_sent_by' => $senderId,
            ])->save();

            return $registration->fresh()->load(self::DETAIL_RELATIONS);
        }, 3);
    }

    public function submitPaymentProof(User $actor, int $registrationId, UploadedFile $file): CompetitionRegistration
    {
        $storedPath = null;

        try {
            return DB::transaction(function () use ($actor, $registrationId, $file, &$storedPath): CompetitionRegistration {
                $registration = CompetitionRegistration::query()
                    ->where('user_id', $actor->getKey())
                    ->whereKey($registrationId)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($registration->status !== CompetitionRegistration::STATUS_PAYMENT_LINK_SENT) {
                    throw new ConflictHttpException('Payment proof can only be submitted after payment instructions are sent.');
                }
                if (!$this->hasPositiveAmount($registration->entry_fee_amount)) {
                    throw new ConflictHttpException('Free registrations do not accept payment proof.');
                }
                if ($registration->payment_method === Competition::PAYMENT_METHOD_CASH
                    && ($registration->payment_instructions['cash_type'] ?? null) !== 'wallet_transfer') {
                    throw new ConflictHttpException('Physical cash does not require a payment proof.');
                }
                $previousProof = $registration->paymentProof()->first();
                if ($previousProof && $previousProof->rejected_at === null) {
                    throw new ConflictHttpException('A payment proof has already been submitted for this registration.');
                }

                $storedPath = $file->store('registrations/'.$registration->getKey(), 'registration-private');
                if (!$storedPath) {
                    throw new RuntimeException('Unable to securely store the payment proof.');
                }

                $originalName = basename(str_replace('\\', '/', $file->getClientOriginalName()));
                $originalName = Str::limit(preg_replace('/[\x00-\x1F\x7F]/u', '', $originalName) ?: 'payment-proof', 255, '');
                $mimeType = $file->getMimeType() ?: 'application/octet-stream';

                RegistrationPaymentProof::query()->create([
                    'registration_id' => $registration->getKey(),
                    'file_path' => $storedPath,
                    'original_filename' => $originalName,
                    'mime_type' => $mimeType,
                    'file_size' => (int) $file->getSize(),
                    'submitted_at' => now(),
                    'attempt_number' => ($previousProof?->attempt_number ?? 0) + 1,
                ]);

                $history = $this->transition($registration, CompetitionRegistration::STATUS_PAYMENT_UNDER_REVIEW, $actor->getKey());
                $competition = $registration->competition()->with('organizer.user')->first();
                $organizerId = $competition ? $this->activeOrganizerUserId($competition) : null;
                $this->notifications->dispatchSimple(
                    $organizerId === null ? [] : [$organizerId],
                    $previousProof ? 'competition.payment_proof.resubmitted' : 'competition.payment_proof.submitted',
                    $previousProof ? 'Payment Proof Resubmitted' : 'Payment Proof Submitted',
                    $previousProof
                        ? sprintf('%s resubmitted payment proof for %s.', $registration->user?->player?->full_name ?: $registration->user?->name ?: 'A Player', $competition?->name ?: 'a competition')
                        : sprintf('%s submitted payment proof for %s.', $registration->user?->player?->full_name ?: $registration->user?->name ?: 'A Player', $competition?->name ?: 'a competition'),
                    'تم إرسال إثبات الدفع',
                    $previousProof
                        ? sprintf('أعاد %s إرسال إثبات الدفع لـ %s.', $registration->user?->player?->full_name ?: $registration->user?->name ?: 'أحد اللاعبين', $competition?->name ?: 'إحدى البطولات')
                        : sprintf('أرسل %s إثبات الدفع لـ %s.', $registration->user?->player?->full_name ?: $registration->user?->name ?: 'أحد اللاعبين', $competition?->name ?: 'إحدى البطولات'),
                    'registration',
                    $registration->getKey(),
                    'registration-status:'.$history->getKey(),
                    (int) $actor->getKey(),
                );

                return $registration->fresh()->load(self::DETAIL_RELATIONS);
            }, 1);
        } catch (Throwable $exception) {
            if ($storedPath !== null) {
                Storage::disk('registration-private')->delete($storedPath);
            }

            throw $exception;
        }
    }

    public function getPaymentProofForAuthorizedUser(User $user, int $registrationId): RegistrationPaymentProof
    {
        $registration = CompetitionRegistration::query()
            ->with(['competition:id,organizer_id'])
            ->whereKey($registrationId)
            ->firstOrFail();

        $ownsAsPlayer = (int) $registration->user_id === (int) $user->getKey();
        $organizer = $user->is_organizer ? Organizer::query()->where('user_id', $user->getKey())->first() : null;
        $ownsAsOrganizer = $organizer && (int) $registration->competition->organizer_id === (int) $organizer->getKey();
        if (!$ownsAsPlayer && !$ownsAsOrganizer) {
            throw (new ModelNotFoundException())->setModel(CompetitionRegistration::class, [$registrationId]);
        }

        return $registration->paymentProof()->firstOrFail();
    }

    public function getPaymentProofAttemptForAuthorizedUser(User $user, int $registrationId, int $attemptId): RegistrationPaymentProof
    {
        $registration = CompetitionRegistration::query()
            ->with(['competition:id,organizer_id'])
            ->whereKey($registrationId)
            ->firstOrFail();
        $ownsAsPlayer = (int) $registration->user_id === (int) $user->getKey();
        $organizer = $user->is_organizer ? Organizer::query()->where('user_id', $user->getKey())->first() : null;
        $ownsAsOrganizer = $organizer && (int) $registration->competition->organizer_id === (int) $organizer->getKey();
        if (!$ownsAsPlayer && !$ownsAsOrganizer) {
            throw (new ModelNotFoundException())->setModel(CompetitionRegistration::class, [$registrationId]);
        }

        return $registration->paymentProofAttempts()->whereKey($attemptId)->firstOrFail();
    }

    public function approveRegistration(User $actor, int $registrationId): CompetitionRegistration
    {
        return DB::transaction(function () use ($actor, $registrationId): CompetitionRegistration {
            [$competition, $registration] = $this->lockOrganizerRegistration($actor, $registrationId);
            $this->assertLeagueRosterIsOpen($competition);
            $isPaid = $this->hasPositiveAmount($registration->entry_fee_amount);
            $isCash = $registration->payment_method === Competition::PAYMENT_METHOD_CASH;
            $proof = $registration->paymentProof()->first();
            if ($isPaid && $isCash) {
                if (!in_array($registration->status, [CompetitionRegistration::STATUS_PAYMENT_LINK_SENT, CompetitionRegistration::STATUS_PAYMENT_UNDER_REVIEW], true)
                    || $registration->cash_received_at === null
                    || ($registration->status === CompetitionRegistration::STATUS_PAYMENT_UNDER_REVIEW && (!$proof || $proof->rejected_at !== null))) {
                    throw new ConflictHttpException('Cash receipt must be confirmed before approval.');
                }
            } elseif ($isPaid && $registration->status !== CompetitionRegistration::STATUS_PAYMENT_UNDER_REVIEW) {
                throw new ConflictHttpException('Paid registrations can only be approved after payment proof review.');
            }
            if (!$this->hasPositiveAmount($registration->entry_fee_amount)
                && $registration->status !== CompetitionRegistration::STATUS_PENDING) {
                throw new ConflictHttpException('Only a pending free registration can be approved.');
            }
            if ($isPaid && !$isCash && (!$proof || $proof->rejected_at !== null)) {
                throw new ConflictHttpException('A payment proof is required before approval.');
            }

            $this->assertCapacityAvailable($competition);
            $history = $this->transition($registration, CompetitionRegistration::STATUS_APPROVED, $actor->getKey(), null, [
                'approved_at' => now(),
                'reviewed_at' => now(),
                'reviewed_by' => $actor->getKey(),
                'rejection_reason' => null,
                'payment_rejection_reason' => null,
            ]);
            $competitionName = $competition->name;
            $this->notifications->dispatchSimple(
                [$registration->user_id],
                'competition.registration.approved',
                'Registration Approved',
                sprintf('Your registration for %s has been approved.', $competitionName),
                'تمت الموافقة على التسجيل',
                sprintf('تمت الموافقة على تسجيلك في %s.', $competitionName),
                'registration',
                $registration->getKey(),
                'registration-status:'.$history->getKey(),
                (int) $actor->getKey(),
            );
            $this->incrementPlayerCompetitionCount($registration, $competition->type);

            return $registration->fresh()->load(self::DETAIL_RELATIONS);
        }, 3);
    }

    public function rejectRegistration(User $actor, int $registrationId, ?string $reason): CompetitionRegistration
    {
        return DB::transaction(function () use ($actor, $registrationId, $reason): CompetitionRegistration {
            [$competition, $registration] = $this->lockOrganizerRegistration($actor, $registrationId);
            if ($this->isLeagueRosterFinalized($competition)
                && $registration->status === CompetitionRegistration::STATUS_APPROVED) {
                throw new ConflictHttpException('An approved League roster cannot be changed after fixtures have been generated.');
            }
            if (!in_array($registration->status, [
                CompetitionRegistration::STATUS_PENDING,
                CompetitionRegistration::STATUS_PAYMENT_LINK_SENT,
                CompetitionRegistration::STATUS_APPROVED,
            ], true)) {
                throw new ConflictHttpException('Only a pending or approved registration can be rejected.');
            }

            $wasApproved = $registration->status === CompetitionRegistration::STATUS_APPROVED;
            if ($wasApproved) {
                $this->assertRosterCanBeChanged($competition);
                $this->assertApprovedRegistrationCanBeRemoved($registration);
            }
            $history = $this->transition($registration, CompetitionRegistration::STATUS_REJECTED, $actor->getKey(), $reason, [
                'rejected_at' => now(),
                'reviewed_at' => now(),
                'reviewed_by' => $actor->getKey(),
                'rejection_reason' => $reason,
            ]);

            if ($wasApproved) {
                $this->decrementPlayerCompetitionCount($registration, $competition->type);
            }

            $event = $wasApproved ? 'competition.registration.removed' : 'competition.registration.rejected';
            $this->notifications->dispatchSimple(
                [$registration->user_id],
                $event,
                $wasApproved ? 'Registration Removed' : 'Registration Rejected',
                $wasApproved
                    ? sprintf('Your approved registration for %s has been removed by the organizer.', $competition->name)
                    : sprintf('Your registration request for %s was rejected.', $competition->name),
                $wasApproved ? 'تمت إزالة التسجيل' : 'تم رفض التسجيل',
                $wasApproved
                    ? sprintf('أزال المنظّم تسجيلك المعتمد في %s.', $competition->name)
                    : sprintf('تم رفض طلب تسجيلك في %s.', $competition->name),
                'registration',
                $registration->getKey(),
                'registration-status:'.$history->getKey(),
                (int) $actor->getKey(),
            );

            return $registration->fresh()->load(self::DETAIL_RELATIONS);
        }, 3);
    }

    public function rejectPaymentProof(User $actor, int $registrationId, ?string $reason): CompetitionRegistration
    {
        return DB::transaction(function () use ($actor, $registrationId, $reason): CompetitionRegistration {
            [, $registration] = $this->lockOrganizerRegistration($actor, $registrationId);
            if ($registration->status !== CompetitionRegistration::STATUS_PAYMENT_UNDER_REVIEW
                || !$registration->paymentProof()->exists()) {
                throw new ConflictHttpException('Only a registration with payment proof under review can be rejected.');
            }

            $latestProof = $registration->paymentProof()->firstOrFail();
            $latestProof->forceFill(['rejected_at' => now(), 'rejection_reason' => $reason])->save();

            $isLegacy = $registration->payment_method === null;
            $targetStatus = $isLegacy
                ? CompetitionRegistration::STATUS_PAYMENT_REJECTED
                : CompetitionRegistration::STATUS_PAYMENT_LINK_SENT;
            $history = $this->transition($registration, $targetStatus, $actor->getKey(), $reason, [
                'rejected_at' => now(),
                'reviewed_at' => now(),
                'reviewed_by' => $actor->getKey(),
                'rejection_reason' => $reason,
                'payment_rejection_reason' => $isLegacy ? null : $reason,
                'cash_received_at' => $registration->payment_method === Competition::PAYMENT_METHOD_CASH ? null : $registration->cash_received_at,
                'cash_received_by' => $registration->payment_method === Competition::PAYMENT_METHOD_CASH ? null : $registration->cash_received_by,
            ]);

            $competition = $registration->competition;
            $this->notifications->dispatchSimple(
                [$registration->user_id],
                'competition.payment_proof.rejected',
                'Payment Proof Rejected',
                sprintf('Your payment proof for %s was rejected. Review the payment details and try again.', $competition->name),
                'تم رفض إثبات الدفع',
                sprintf('تم رفض إثبات الدفع الخاص بك في %s. راجع تفاصيل الدفع وحاول مرة أخرى.', $competition->name),
                'registration',
                $registration->getKey(),
                'registration-status:'.$history->getKey(),
                (int) $actor->getKey(),
            );

            return $registration->fresh()->load(self::DETAIL_RELATIONS);
        }, 3);
    }

    /** @return array{can_request: bool, unavailable_reason: ?string} */
    public function registrationAvailability(
        User $user,
        Competition $competition,
        ?bool $invitationExists = null,
        bool $checkActiveRegistration = true,
    ): array {
        $eligibility = $this->evaluateRegistrationAvailability(
            $user,
            $competition,
            $invitationExists,
            $checkActiveRegistration,
        );

        return [
            'can_request' => $eligibility['allowed'],
            'unavailable_reason' => $eligibility['message'],
        ];
    }

    private function assertCompetitionCanBeJoined(Competition $competition, User $user): void
    {
        $eligibility = $this->evaluateRegistrationAvailability($user, $competition, null, false);
        if ($eligibility['allowed']) {
            return;
        }

        if ($eligibility['error'] === 'authorization') {
            throw new AuthorizationException($eligibility['message']);
        }
        if ($eligibility['error'] === 'not_found') {
            throw (new ModelNotFoundException())->setModel(Competition::class, [$competition->getKey()]);
        }

        throw new ConflictHttpException($eligibility['message']);
    }

    /** @return array{allowed: bool, message: ?string, error: ?string} */
    private function evaluateRegistrationAvailability(
        User $user,
        Competition $competition,
        ?bool $invitationExists,
        bool $checkActiveRegistration,
    ): array {
        if (!$this->hasEligiblePlayerProfile($user)) {
            return ['allowed' => false, 'message' => 'An active Player profile is required to register.', 'error' => 'authorization'];
        }

        if (in_array($competition->process_status, ['completed', 'cancelled'], true)) {
            return ['allowed' => false, 'message' => 'This competition is no longer accepting registrations.', 'error' => 'conflict'];
        }

        if ($competition->type === 'tournament' && $competition->is_match_generated) {
            return ['allowed' => false, 'message' => 'Registration is closed because matches have already been generated.', 'error' => 'conflict'];
        }
        if ($this->isLeagueRosterFinalized($competition)) {
            return ['allowed' => false, 'message' => 'League registration and approval are closed because the round-robin fixtures have been generated.', 'error' => 'conflict'];
        }

        if ($competition->status !== 'published') {
            return ['allowed' => false, 'message' => 'This competition is not accepting registrations.', 'error' => 'conflict'];
        }
        if (!in_array($competition->visibility, ['public', 'unlisted'], true)) {
            return ['allowed' => false, 'message' => 'This competition is not available.', 'error' => 'not_found'];
        }
        if ($competition->registration_type === 'invite_only') {
            $invitationExists ??= CompetitionInvitation::query()
                ->where('competition_id', $competition->getKey())
                ->where('user_id', $user->getKey())
                ->exists();
            if (!$invitationExists) {
                return ['allowed' => false, 'message' => 'An invitation is required to register for this competition.', 'error' => 'authorization'];
            }
        }
        if ($competition->registration_type !== 'open') {
            if ($competition->registration_type !== 'invite_only') {
                return ['allowed' => false, 'message' => 'This competition is not configured for registration.', 'error' => 'conflict'];
            }
        }

        $timezone = $competition->timezone ?: config('app.timezone');
        try {
            $today = Carbon::now($timezone)->toDateString();
        } catch (Throwable) {
            $today = Carbon::now(config('app.timezone'))->toDateString();
        }

        $opens = $competition->registration_start_date?->toDateString();
        $deadline = $competition->registration_deadline?->toDateString();
        if ($opens !== null && $today < $opens) {
            return ['allowed' => false, 'message' => 'Registration for this competition has not opened yet.', 'error' => 'conflict'];
        }
        if ($deadline !== null && $today > $deadline) {
            return ['allowed' => false, 'message' => 'The registration deadline has passed.', 'error' => 'conflict'];
        }

        if ($checkActiveRegistration && CompetitionRegistration::query()
            ->where('competition_id', $competition->getKey())
            ->where('user_id', $user->getKey())
            ->whereIn('status', CompetitionRegistration::ACTIVE_STATUSES)
            ->exists()) {
            return ['allowed' => false, 'message' => 'You already have an active registration for this competition.', 'error' => 'conflict'];
        }

        $feeAmount = (string) ($competition->entry_fee ?? '0.00');
        if (str_starts_with($feeAmount, '-')) {
            return ['allowed' => false, 'message' => 'This competition has an invalid entry fee.', 'error' => 'conflict'];
        }
        $isPaid = $this->hasPositiveAmount($feeAmount);
        if ($isPaid && !$competition->currency) {
            return ['allowed' => false, 'message' => 'This competition is missing its payment currency.', 'error' => 'conflict'];
        }

        if (!$isPaid && !$competition->approval_required && $competition->max_players !== null) {
            $approvedCount = $competition->getAttribute('approved_players_count');
            if ($approvedCount === null) {
                $approvedCount = CompetitionRegistration::query()
                    ->where('competition_id', $competition->getKey())
                    ->where('status', CompetitionRegistration::STATUS_APPROVED)
                    ->count();
            }
            if ((int) $approvedCount >= (int) $competition->max_players) {
                return ['allowed' => false, 'message' => 'This competition has reached its player capacity.', 'error' => 'conflict'];
            }
        }

        return ['allowed' => true, 'message' => null, 'error' => null];
    }

    private function hasEligiblePlayerProfile(User $user): bool
    {
        if ($user->type !== 'user' || $user->status !== 'ACTIVE' || $user->is_placeholder) {
            return false;
        }

        if ($user->relationLoaded('player')) {
            return $user->player !== null && !$user->player->is_placeholder && !$user->player->admin_blocked;
        }

        return Player::query()->where('user_id', $user->getKey())->where('is_placeholder', false)->where('admin_blocked', false)->exists();
    }

    private function assertLeagueRosterIsOpen(Competition $competition): void
    {
        if ($this->isLeagueRosterFinalized($competition)) {
            throw new ConflictHttpException('League registration and approval are closed because the round-robin fixtures have been generated.');
        }
    }

    private function isLeagueRosterFinalized(Competition $competition): bool
    {
        return $competition->type === 'league'
            && ($competition->is_match_generated
                || in_array($competition->process_status, ['in_progress', 'completed'], true));
    }

    private function assertRosterCanBeChanged(Competition $competition): void
    {
        if (in_array($competition->process_status, ['in_progress', 'completed', 'cancelled'], true)
            || $competition->process_status !== 'waiting_registration'
            || $competition->is_match_generated
            || $competition->matches()->exists()) {
            throw new ConflictHttpException('The roster cannot be changed after fixtures or brackets have been generated or the competition has started.');
        }
    }

    private function assertApprovedRegistrationCanBeRemoved(CompetitionRegistration $registration): void
    {
        if ($this->hasPositiveAmount($registration->entry_fee_amount)
            && ($registration->payment_waived_at === null
                || $registration->payment_method !== null
                || $registration->cash_received_at !== null
                || $registration->paymentProof()->exists())) {
            throw new ConflictHttpException('This paid registration cannot be removed because the application has no configured refund workflow.');
        }
    }

    private function assertCapacityAvailable(Competition $competition): void
    {
        if ($competition->max_players === null) {
            return;
        }

        $approvedCount = CompetitionRegistration::query()
            ->where('competition_id', $competition->getKey())
            ->where('status', CompetitionRegistration::STATUS_APPROVED)
            ->selectRaw('COUNT(*) AS aggregate')
            ->lockForUpdate()
            ->value('aggregate');
        if ($approvedCount >= (int) $competition->max_players) {
            throw new ConflictHttpException('This competition has reached its player capacity.');
        }
    }

    private function hasPositiveAmount(?string $amount): bool
    {
        return preg_match('/[1-9]/', $amount ?? '') === 1;
    }

    /** @return array{Competition, CompetitionRegistration} */
    private function lockOrganizerRegistration(User $actor, int $registrationId): array
    {
        $organizer = $this->organizerFor($actor);
        $initial = CompetitionRegistration::query()
            ->whereHas('competition', fn (Builder $query) => $query->where('organizer_id', $organizer->getKey()))
            ->findOrFail($registrationId);

        $competition = Competition::query()->whereKey($initial->competition_id)->lockForUpdate()->firstOrFail();
        $registration = CompetitionRegistration::query()
            ->where('competition_id', $competition->getKey())
            ->whereKey($registrationId)
            ->lockForUpdate()
            ->firstOrFail();

        if ((int) $competition->organizer_id !== (int) $organizer->getKey()) {
            throw (new ModelNotFoundException())->setModel(CompetitionRegistration::class, [$registrationId]);
        }

        return [$competition, $registration];
    }

    /**
     * Build the shared, organizer-scoped list query for both list endpoints.
     *
     * @param array{status?: string, type?: string, competition_id?: int, search?: string, sort?: string} $filters
     */
    private function organizerRegistrationsQuery(
        User $user,
        array $filters,
        ?int $competitionId = null,
    ): Builder {
        $organizer = $this->organizerFor($user);

        if ($competitionId !== null) {
            Competition::query()
                ->where('organizer_id', $organizer->getKey())
                ->findOrFail($competitionId);
        }

        $query = CompetitionRegistration::query()
            ->select([
                'competition_registrations.id',
                'competition_registrations.competition_id',
                'competition_registrations.user_id',
                'competition_registrations.status',
                'competition_registrations.registration_source',
                'competition_registrations.created_at',
                'competition_registrations.approved_at',
                'competition_registrations.entry_fee_amount',
                'competition_registrations.currency',
                'competition_registrations.payment_method',
                'competition_registrations.payment_waived_at',
                'competition_registrations.payment_waived_by',
                'competition_registrations.payment_rejection_reason',
                'competition_registrations.payment_instructions_sent_at',
                'competition_registrations.payment_link_prepared_at',
                'competition_registrations.payment_link_sent_at',
            ])
            ->join('competitions as organizer_competitions', 'organizer_competitions.id', '=', 'competition_registrations.competition_id')
            ->where('organizer_competitions.organizer_id', $organizer->getKey())
            ->with([
                'competition:id,type,name,cover,start_date,end_date',
                'user:id,name,is_placeholder',
                'user.player:id,user_id,country_id,full_name,image,city,international_rank,cue_rank,billiards_ranking,is_placeholder',
                'user.player.country:id,name,iso2,iso3,flag_emoji',
            ])
            ->withExists('paymentProof');

        if ($competitionId !== null) {
            $query->where('competition_registrations.competition_id', $competitionId);
        }

        if (isset($filters['status'])) {
            $query->where('competition_registrations.status', $filters['status']);
        }

        if (isset($filters['type'])) {
            $query->where('organizer_competitions.type', $filters['type']);
        }

        if (isset($filters['competition_id'])) {
            $query->where('competition_registrations.competition_id', (int) $filters['competition_id']);
        }

        if (!empty($filters['search'])) {
            $search = '%'.addcslashes(trim($filters['search']), '%_\\').'%';
            $query->where(function (Builder $registrations) use ($search): void {
                $registrations->where('organizer_competitions.name', 'like', $search)
                    ->orWhereHas('user', function (Builder $users) use ($search): void {
                        $users->where('name', 'like', $search)
                            ->orWhereHas('player', fn (Builder $players) => $players->where('full_name', 'like', $search));
                    });
            });
        }

        $descending = ($filters['sort'] ?? '-created_at') === '-created_at';

        return $query
            ->orderBy('competition_registrations.created_at', $descending ? 'desc' : 'asc')
            ->orderBy('competition_registrations.id', $descending ? 'desc' : 'asc');
    }

    private function organizerFor(User $user): Organizer
    {
        if (!$user->is_organizer) {
            throw new AuthorizationException('An Organizer profile is required for this action.');
        }

        return Organizer::query()->where('user_id', $user->getKey())->first()
            ?? throw new AuthorizationException('An Organizer profile is required for this action.');
    }

    private function transition(
        CompetitionRegistration $registration,
        string $toStatus,
        ?int $changedBy,
        ?string $reason = null,
        array $attributes = [],
    ): RegistrationStatusHistory {
        $fromStatus = $registration->status;
        $this->assertTransition($fromStatus, $toStatus);

        $registration->forceFill(array_merge($attributes, ['status' => $toStatus]))->save();
        return $this->recordTransition($registration, $fromStatus, $toStatus, $changedBy, $reason);
    }

    private function assertTransition(?string $fromStatus, string $toStatus): void
    {
        $allowed = $fromStatus === null
            ? [CompetitionRegistration::STATUS_PENDING, CompetitionRegistration::STATUS_APPROVED]
            : (self::TRANSITIONS[$fromStatus] ?? []);

        if (!in_array($toStatus, $allowed, true)) {
            throw new ConflictHttpException('The requested registration status transition is not allowed.');
        }
    }

    private function recordTransition(
        CompetitionRegistration $registration,
        ?string $fromStatus,
        string $toStatus,
        ?int $changedBy,
        ?string $reason = null,
    ): RegistrationStatusHistory {
        return RegistrationStatusHistory::query()->create([
            'registration_id' => $registration->getKey(),
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'changed_by' => $changedBy,
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }

    private function activeOrganizerUserId(Competition $competition): ?int
    {
        $organizer = $competition->organizer()->with('user')->first();
        $user = $organizer?->user;

        if (! $user || $organizer->admin_blocked || $user->status !== 'ACTIVE') {
            return null;
        }

        return (int) $user->getKey();
    }

    private function notifyPaymentInstructions(
        CompetitionRegistration $registration,
        Competition $competition,
        User $actor,
        int $historyId,
        string $method,
    ): void {
        $label = match ($method) {
            Competition::PAYMENT_METHOD_BANK_TRANSFER => 'bank transfer',
            Competition::PAYMENT_METHOD_CASH => 'cash payment',
            default => 'payment',
        };
        $this->notifications->dispatchSimple(
            [(int) $registration->user_id],
            'competition.payment_instructions.ready', 'Payment Instructions Ready',
            sprintf('Payment instructions for your %s registration in %s are ready.', $label, $competition->name),
            'تعليمات الدفع جاهزة', sprintf('تعليمات الدفع لتسجيلك في %s جاهزة.', $competition->name),
            'registration', $registration->getKey(), 'registration-status:'.$historyId.':payment-instructions',
            (int) $actor->getKey(),
        );
    }

    private function incrementPlayerCompetitionCount(CompetitionRegistration $registration, string $competitionType): void
    {
        $column = match ($competitionType) {
            'tournament' => 'tournaments',
            'league' => 'leagues',
            default => null,
        };

        if ($column !== null) {
            Player::query()->where('user_id', $registration->user_id)->increment($column);
        }
    }

    private function decrementPlayerCompetitionCount(CompetitionRegistration $registration, string $competitionType): void
    {
        $column = match ($competitionType) {
            'tournament' => 'tournaments',
            'league' => 'leagues',
            default => null,
        };

        if ($column !== null) {
            Player::query()
                ->where('user_id', $registration->user_id)
                ->where($column, '>', 0)
                ->decrement($column);
        }
    }

    private function isActiveRegistrationUniqueViolation(QueryException $exception): bool
    {
        $message = $exception->getMessage();

        return str_contains($message, 'competition_registrations_active_unique')
            || str_contains($message, 'competition_registrations.competition_id, competition_registrations.user_id, competition_registrations.active_slot');
    }
}
