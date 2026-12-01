<?php
namespace App\Http\Resources;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
class PackageRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'user_id' => $this->user_id, 'requested_package_id' => $this->requested_package_id,
            'assigned_package_id' => $this->subscription?->subscription_package_id, 'organizer_id' => $this->subscription?->organizer_id,
            'subscription' => $this->subscription ? (new SubscriptionResource($this->subscription))->resolve($request) : null,
            'status' => $this->status, 'rejection_reason' => $this->rejection_reason, 'read_at' => $this->read_at, 'created_at' => $this->created_at, 'reviewed_at' => $this->reviewed_at,
        ];
    }
}
