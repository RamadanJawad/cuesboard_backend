<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PackageRequest extends Model
{
    protected $fillable = ['user_id', 'requested_package_id', 'subscription_id', 'status', 'read_at', 'reviewed_by', 'reviewed_at', 'rejection_reason', 'package_snapshot'];

    protected function casts(): array { return ['read_at' => 'datetime', 'reviewed_at' => 'datetime', 'package_snapshot' => 'array']; }
    public function requestedPackage(): BelongsTo { return $this->belongsTo(SubscriptionPackage::class, 'requested_package_id'); }
    public function subscription(): BelongsTo { return $this->belongsTo(Subscription::class); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
