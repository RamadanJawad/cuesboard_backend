<?php

namespace App\Http\Resources\Registration;

use App\Models\Registration\CompetitionRegistration;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RegistrationDetailResource extends JsonResource
{
    public function __construct($resource, private readonly bool $organizerView = false)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $displayPaymentMethod = $this->payment_waived_at !== null
            ? null
            : ($this->payment_method ?? ((float) $this->entry_fee_amount > 0 ? 'online_payment_link' : null));
        $canSeePreparedLink = $this->organizerView || in_array($this->status, [
            CompetitionRegistration::STATUS_PAYMENT_LINK_SENT,
            CompetitionRegistration::STATUS_PAYMENT_UNDER_REVIEW,
            CompetitionRegistration::STATUS_APPROVED,
            CompetitionRegistration::STATUS_PAYMENT_REJECTED,
        ], true);

        return [
            'id' => $this->id,
            'competition_id' => $this->competition_id,
            'competition' => $this->whenLoaded('competition', fn () => $this->competition ? [
                'id' => $this->competition->id,
                'type' => $this->competition->type,
                'name' => $this->competition->name,
                'cover' => $this->competition->cover,
                'start_date' => $this->competition->start_date?->toDateString(),
                'end_date' => $this->competition->end_date?->toDateString(),
                'registration_deadline' => $this->competition->registration_deadline?->toDateString(),
            ] : null),
            'player' => $this->whenLoaded('user', fn () => [
                'id' => $this->user?->player?->id,
                'name' => $this->user?->player?->full_name ?: $this->user?->name,
                'image' => $this->user?->player?->image,
                'is_placeholder' => (bool) ($this->user?->is_placeholder || $this->user?->player?->is_placeholder),
            ]),
            'status' => $this->status,
            'registration_source' => $this->registration_source,
            'notes' => $this->notes,
            'entry_fee_amount' => $this->entry_fee_amount,
            'currency' => $this->currency,
            'payment_waived' => $this->payment_waived_at !== null,
            'payment_waived_at' => $this->payment_waived_at,
            'payment_waived_by' => $this->when($this->organizerView, $this->payment_waived_by),
            'payment_method' => $displayPaymentMethod,
            'payment_instructions' => $this->when(
                $this->organizerView || (int) $request->user()?->getKey() === (int) $this->user_id,
                fn () => $displayPaymentMethod === 'online_payment_link'
                    ? ($this->payment_link ? ['payment_link' => $this->payment_link] : null)
                    : $this->payment_instructions,
            ),
            'payment_instructions_sent_at' => $this->payment_instructions_sent_at ?? $this->payment_link_prepared_at,
            'payment_rejection_reason' => $this->payment_rejection_reason,
            'cash_received_at' => $this->cash_received_at,
            'created_at' => $this->created_at,
            'approved_at' => $this->approved_at,
            'rejected_at' => $this->rejected_at,
            'reviewed_at' => $this->reviewed_at,
            'rejection_reason' => $this->rejection_reason,
            'payment_link' => $canSeePreparedLink ? $this->payment_link : null,
            'payment_link_issued_at' => $this->payment_link_prepared_at,
            'payment_link_email_delivered_at' => $this->payment_link_sent_at,
            'payment_link_prepared_at' => $this->payment_link_prepared_at,
            'payment_link_sent_at' => $this->payment_link_sent_at,
            'payment_proof' => $this->whenLoaded('paymentProof', fn () => $this->paymentProof ? [
                'original_filename' => $this->paymentProof->original_filename,
                'mime_type' => $this->paymentProof->mime_type,
                'file_size' => $this->paymentProof->file_size,
                'submitted_at' => $this->paymentProof->submitted_at,
                'attempt_number' => $this->paymentProof->attempt_number,
                'id' => $this->paymentProof->id,
                'rejected_at' => $this->paymentProof->rejected_at,
                'rejection_reason' => $this->paymentProof->rejection_reason,
                'url' => route('registrations.payment-proof-attempt.show', ['registration' => $this->id, 'attempt' => $this->paymentProof->id]),
            ] : null),
            'payment_proof_attempts' => $this->whenLoaded('paymentProofAttempts', fn () => $this->paymentProofAttempts->map(fn ($proof) => [
                'id' => $proof->id,
                'attempt_number' => $proof->attempt_number,
                'original_filename' => $proof->original_filename,
                'submitted_at' => $proof->submitted_at,
                'rejected_at' => $proof->rejected_at,
                'rejection_reason' => $proof->rejection_reason,
                'url' => route('registrations.payment-proof-attempt.show', ['registration' => $this->id, 'attempt' => $proof->id]),
            ])->values()),
            'payment_method_history' => $this->whenLoaded('paymentMethodHistory', fn () => $this->paymentMethodHistory->map(fn ($change) => [
                'from_method' => $change->from_method,
                'to_method' => $change->to_method,
                'actor' => $change->actor?->name,
                'created_at' => $change->created_at,
            ])->values()),
            'available_actions' => $this->availableActions($request),
            'status_history' => $this->whenLoaded('statusHistory', fn () => $this->statusHistory
                ->map(fn ($history) => [
                    'from_status' => $history->from_status,
                    'to_status' => $history->to_status,
                    'actor' => $history->actor?->name,
                    'reason' => $history->reason,
                    'created_at' => $history->created_at,
                ])->values()),
        ];
    }

    private function availableActions(Request $request): array
    {
        $isPlayer = (int) $request->user()?->getKey() === (int) $this->user_id;
        $hasInstructions = $this->payment_instructions_sent_at !== null || $this->payment_link_prepared_at !== null;
        $latestProof = $this->relationLoaded('paymentProof') ? $this->paymentProof : null;
        $hasCurrentProof = $latestProof !== null && $latestProof->rejected_at === null;
        $paymentMethod = $this->payment_waived_at !== null
            ? null
            : ($this->payment_method ?? ((float) $this->entry_fee_amount > 0 ? 'online_payment_link' : null));
        $isCash = $paymentMethod === 'cash';

        if ($isPlayer) {
            return [
                'issue_payment_instructions' => false,
                'change_payment_method' => in_array($this->status, ['pending', 'payment_link_sent'], true)
                    && !$hasCurrentProof && $this->cash_received_at === null && $this->payment_method !== null,
                'upload_payment_proof' => $this->status === 'payment_link_sent' && $hasInstructions
                    && (!$isCash || ($this->payment_instructions['cash_type'] ?? null) === 'wallet_transfer')
                    && !$hasCurrentProof,
                'approve' => false,
                'reject' => false,
                'reject_payment_proof' => false,
                'confirm_cash_received' => false,
            ];
        }

        if ($this->organizerView) {
            $competition = $this->competition;
            $capacityAvailable = !$competition || $competition->max_players === null
                || (int) ($competition->approved_players_count ?? $competition->registrations()
                    ->where('status', CompetitionRegistration::STATUS_APPROVED)->count()) < (int) $competition->max_players;
            $rosterFinalized = $competition
                && ($competition->process_status !== 'waiting_registration'
                    || $competition->is_match_generated
                    || $competition->matches()->exists());
            $leagueFinalized = $competition && $competition->type === 'league'
                && ($competition->is_match_generated || in_array($competition->process_status, ['in_progress', 'completed'], true));
            $paidRemovalAllowed = (float) $this->entry_fee_amount <= 0
                || ($this->payment_waived_at !== null
                    && $this->payment_method === null
                    && $this->cash_received_at === null
                    && (!$this->relationLoaded('paymentProofAttempts') || $this->paymentProofAttempts->isEmpty()));
            return [
                'issue_payment_instructions' => (float) $this->entry_fee_amount > 0 && $this->status === 'pending',
                'change_payment_method' => false,
                'upload_payment_proof' => false,
                'approve' => $isCash
                    ? ($capacityAvailable && !$leagueFinalized && in_array($this->status, ['payment_link_sent', 'payment_under_review'], true) && $this->cash_received_at !== null
                        && ($this->status !== 'payment_under_review' || $hasCurrentProof))
                    : ($capacityAvailable && !$leagueFinalized && (((float) $this->entry_fee_amount > 0 && $this->status === 'payment_under_review' && $hasCurrentProof)
                        || ((float) $this->entry_fee_amount <= 0 && $this->status === 'pending'))),
                'reject' => in_array($this->status, ['pending', 'payment_link_sent'], true)
                    || ($this->status === 'approved' && !$rosterFinalized && $paidRemovalAllowed),
                'reject_payment_proof' => $this->status === 'payment_under_review' && $hasCurrentProof,
                'confirm_cash_received' => $this->organizerView && $isCash && in_array($this->status, ['payment_link_sent', 'payment_under_review'], true) && $this->cash_received_at === null,
            ];
        }

        return ['issue_payment_instructions' => false, 'change_payment_method' => false, 'upload_payment_proof' => false, 'approve' => false, 'reject' => false, 'reject_payment_proof' => false, 'confirm_cash_received' => false];
    }
}
