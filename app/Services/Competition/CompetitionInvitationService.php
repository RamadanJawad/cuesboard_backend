<?php

namespace App\Services\Competition;

use App\Models\Competition\Competition;
use App\Models\Competition\CompetitionInvitation;
use App\Models\Organizer\Organizer;
use App\Models\Player\Player;
use App\Models\Registration\CompetitionRegistration;
use App\Models\User;
use App\Services\Notifications\DatabaseNotificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CompetitionInvitationService
{
    public function __construct(private readonly DatabaseNotificationService $notifications) {}

    /** @param array{search?: string, per_page?: int, page?: int} $filters */
    public function listInvitablePlayers(User $actor, int $competitionId, array $filters): LengthAwarePaginator
    {
        $competition = $this->ownedCompetition($actor, $competitionId);
        $this->assertInviteOnly($competition);

        $query = Player::query()
            ->select(['id', 'user_id', 'full_name', 'image', 'country_id', 'city'])
            ->with([
                'user:id,name',
                'country:id,name,iso2,flag_emoji',
            ])
            ->where('admin_blocked', false)
            ->where('is_placeholder', false)
            ->whereHas('user', fn (Builder $users) => $users
                ->where('type', 'user')
                ->where('status', 'ACTIVE')
                ->where('is_placeholder', false))
            ->whereDoesntHave('user.competitionInvitations', fn (Builder $invitations) =>
                $invitations->where('competition_id', $competition->getKey()))
            ->whereDoesntHave('user.competitionRegistrations', fn (Builder $registrations) =>
                $registrations->where('competition_id', $competition->getKey()));

        $this->applyPlayerSearch($query, $filters['search'] ?? null);

        return $query->orderBy('full_name')->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 12));
    }

    public function sendInvitation(User $actor, int $competitionId, int $targetUserId): CompetitionInvitation
    {
        try {
            return DB::transaction(function () use ($actor, $competitionId, $targetUserId): CompetitionInvitation {
                $competition = $this->lockOwnedCompetition($actor, $competitionId);
                $this->assertInviteOnly($competition);
                $this->assertLeagueInvitationsAreOpen($competition);

                $target = User::query()
                    ->whereKey($targetUserId)
                    ->where('type', 'user')
                    ->where('status', 'ACTIVE')
                    ->where('is_placeholder', false)
                    ->first();

                $player = $target
                    ? Player::query()->where('user_id', $target->getKey())->where('admin_blocked', false)->where('is_placeholder', false)->first()
                    : null;

                if (!$target || !$player) {
                    throw ValidationException::withMessages([
                        'user_id' => 'The selected user must have an active, eligible Player profile.',
                    ]);
                }

                $existingRegistration = CompetitionRegistration::query()
                    ->where('competition_id', $competition->getKey())
                    ->where('user_id', $target->getKey())
                    ->exists();
                if ($existingRegistration) {
                    throw new ConflictHttpException('This Player already has a registration for this competition.');
                }

                if (CompetitionInvitation::query()
                    ->where('competition_id', $competition->getKey())
                    ->where('user_id', $target->getKey())
                    ->exists()) {
                    throw new ConflictHttpException('This Player has already been invited to this competition.');
                }

                $invitation = CompetitionInvitation::query()->create([
                    'competition_id' => $competition->getKey(),
                    'user_id' => $target->getKey(),
                ]);

                $this->notifications->dispatchSimple(
                    [$target],
                    'competition.invitation.received',
                    'Competition Invitation',
                    sprintf('You were invited to join %s.', $competition->name),
                    'دعوة للمشاركة',
                    sprintf('تمت دعوتك للمشاركة في %s.', $competition->name),
                    'invitation',
                    $invitation->getKey(),
                    'invitation:'.$invitation->getKey().':created',
                    (int) $actor->getKey(),
                );

                return $invitation->load(['user:id,name', 'user.player:id,user_id,full_name,image,country_id,city', 'user.player.country:id,name,iso2,flag_emoji']);
            }, 3);
        } catch (QueryException $exception) {
            if ($this->isInvitationUniqueViolation($exception)) {
                throw new ConflictHttpException('This Player has already been invited to this competition.', $exception);
            }

            throw $exception;
        }
    }

    /** @param array{search?: string, per_page?: int, page?: int} $filters */
    public function listForOrganizer(User $actor, int $competitionId, array $filters): LengthAwarePaginator
    {
        $competition = $this->ownedCompetition($actor, $competitionId);

        $query = CompetitionInvitation::query()
            ->where('competition_id', $competition->getKey())
            ->whereHas('user', fn (Builder $users) => $users
                ->where('is_placeholder', false)
                ->whereHas('player', fn (Builder $players) => $players->where('is_placeholder', false)))
            ->with([
                'user:id,name',
                'user.player:id,user_id,full_name,image,country_id,city',
                'user.player.country:id,name,iso2,flag_emoji',
            ])
            ->addSelect(['has_registration' => CompetitionRegistration::query()
                ->selectRaw('1')
                ->whereColumn('competition_registrations.user_id', 'competition_invitations.user_id')
                ->where('competition_registrations.competition_id', $competition->getKey())
                ->limit(1)]);

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $term = '%'.mb_strtolower($search).'%';
            $query->whereHas('user', fn (Builder $users) => $users->where(function (Builder $matches) use ($term): void {
                $matches->whereRaw('LOWER(name) LIKE ?', [$term])
                    ->orWhereHas('player', fn (Builder $players) => $players
                        ->whereRaw('LOWER(full_name) LIKE ?', [$term]));
            }));
        }

        return $query->orderByDesc('created_at')->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 12));
    }

    public function revokeInvitation(User $actor, int $competitionId, int $invitationId): void
    {
        DB::transaction(function () use ($actor, $competitionId, $invitationId): void {
            $competition = $this->lockOwnedCompetition($actor, $competitionId);
            $this->assertLeagueInvitationsAreOpen($competition);
            $invitation = CompetitionInvitation::query()
                ->where('competition_id', $competition->getKey())
                ->whereKey($invitationId)
                ->lockForUpdate()
                ->firstOrFail();

            $hasRegistration = CompetitionRegistration::query()
                ->where('competition_id', $competition->getKey())
                ->where('user_id', $invitation->user_id)
                ->exists();

            if ($hasRegistration) {
                throw new ConflictHttpException('This invitation cannot be revoked because the Player has created a registration.');
            }

            $this->notifications->dispatchSimple(
                [$invitation->user_id],
                'competition.invitation.revoked',
                'Invitation Revoked',
                sprintf('Your invitation to %s has been revoked.', $competition->name),
                'تم إلغاء الدعوة',
                sprintf('تم إلغاء دعوتك إلى %s.', $competition->name),
                'competition',
                $competition->getKey(),
                'invitation:'.$invitation->getKey().':revoked',
                (int) $actor->getKey(),
            );
            $invitation->delete();
        }, 3);
    }

    /** @param array{per_page?: int, page?: int} $filters */
    public function listForPlayer(User $user, array $filters): LengthAwarePaginator
    {
        $this->assertEligiblePlayer($user);

        return CompetitionInvitation::query()
            ->where('competition_invitations.user_id', $user->getKey())
            ->whereHas('user', fn (Builder $users) => $users->where('is_placeholder', false))
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('competition_registrations')
                    ->whereColumn('competition_registrations.user_id', 'competition_invitations.user_id')
                    ->whereColumn('competition_registrations.competition_id', 'competition_invitations.competition_id');
            })
            ->with([
                'competition' => fn ($competitions) => $competitions
                    ->select([
                        'id', 'organizer_id', 'type', 'name', 'cover', 'start_date', 'registration_start_date',
                        'registration_deadline', 'timezone', 'entry_fee', 'currency', 'accepted_payment_methods', 'status', 'visibility',
                        'process_status', 'registration_type', 'approval_required', 'max_players', 'is_match_generated',
                    ])
                    ->with('organizer:id,name')
                    ->withCount(['registrations as approved_players_count' => fn (Builder $registrations) =>
                        $registrations->where('status', CompetitionRegistration::STATUS_APPROVED)]),
            ])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 12));
    }

    public function assertEligiblePlayer(User $user): void
    {
        $user->loadMissing('player');
        if ($user->type !== 'user' || $user->status !== 'ACTIVE'
            || $user->is_placeholder || $user->player === null || $user->player->is_placeholder || $user->player->admin_blocked) {
            throw new AuthorizationException('An active Player profile is required to view competition invitations.');
        }
    }

    private function ownedCompetition(User $actor, int $competitionId): Competition
    {
        $organizer = $this->organizerFor($actor);

        return Competition::query()
            ->where('organizer_id', $organizer->getKey())
            ->whereKey($competitionId)
            ->firstOrFail();
    }

    private function lockOwnedCompetition(User $actor, int $competitionId): Competition
    {
        $organizer = $this->organizerFor($actor);

        return Competition::query()
            ->where('organizer_id', $organizer->getKey())
            ->whereKey($competitionId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function organizerFor(User $actor): Organizer
    {
        if (!$actor->is_organizer) {
            throw new AuthorizationException('An Organizer profile is required for this action.');
        }

        return Organizer::query()->where('user_id', $actor->getKey())->first()
            ?? throw new AuthorizationException('An Organizer profile is required for this action.');
    }

    private function assertInviteOnly(Competition $competition): void
    {
        if ($competition->registration_type !== 'invite_only') {
            throw new ConflictHttpException('Invitations can only be managed for invite-only competitions.');
        }
    }

    private function assertLeagueInvitationsAreOpen(Competition $competition): void
    {
        if ($competition->type === 'league'
            && ($competition->is_match_generated
                || in_array($competition->process_status, ['in_progress', 'completed'], true))) {
            throw new ConflictHttpException('League invitations are closed after fixtures have been generated.');
        }
    }

    private function applyPlayerSearch(Builder $query, ?string $search): void
    {
        $search = trim((string) $search);
        if ($search === '') {
            return;
        }

        $term = '%'.mb_strtolower($search).'%';
        $query->where(function (Builder $players) use ($term): void {
            $players->whereRaw('LOWER(full_name) LIKE ?', [$term])
                ->orWhereHas('user', fn (Builder $users) => $users->whereRaw('LOWER(name) LIKE ?', [$term]));
        });
    }

    private function isInvitationUniqueViolation(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());
        return str_contains($message, 'competition_invitations_competition_user_unique')
            || (str_contains($message, 'competition_invitations.competition_id')
                && str_contains($message, 'competition_invitations.user_id')
                && (str_contains($message, 'unique') || str_contains($message, 'duplicate')));
    }
}
