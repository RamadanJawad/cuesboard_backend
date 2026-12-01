<?php

namespace App\Models\Registration;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegistrationPaymentMethodHistory extends Model
{
    protected $table = 'registration_payment_method_history';
    public $timestamps = false;
    protected $fillable = ['registration_id', 'from_method', 'to_method', 'changed_by', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
