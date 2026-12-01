<?php

namespace App\Services\Subscription;

use App\Models\AdminAudit;
use App\Models\PackageRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PackageRequestReviewService
{
    public function reject(PackageRequest $packageRequest, User $actor, string $reason): PackageRequest
    {
        return DB::transaction(function () use ($packageRequest, $actor, $reason) {
            $record = PackageRequest::query()->lockForUpdate()->findOrFail($packageRequest->id);
            if ($record->status !== 'pending') {
                throw ValidationException::withMessages(['request' => 'This package request is no longer pending.']);
            }
            $record->forceFill(['status' => 'rejected', 'rejection_reason' => $reason, 'reviewed_by' => $actor->id, 'reviewed_at' => now()])->save();
            AdminAudit::query()->create(['actor_user_id' => $actor->id, 'action' => 'package_request.rejected', 'target_type' => PackageRequest::class, 'target_id' => $record->id, 'before_state' => ['status' => 'pending'], 'after_state' => ['status' => 'rejected', 'reason' => $reason]]);
            return $record;
        }, 3);
    }
}
