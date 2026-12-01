<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Carbon\Carbon;
use Database\Factories\UserFactory;
use App\Models\Organizer\Organizer;
use App\Models\Player\Player;
use App\Models\Competition\CompetitionInvitation;
use App\Models\Challenge;
use App\Models\Registration\CompetitionRegistration;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'password',
        'type',
        'status',
        'verification_code',
        'verification_code_expires_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'verification_code',
        'verification_code_expires_at',
        'temp_email',
        'temp_email_verification_code',
        'temp_email_verification_code_expires_at',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'player_profile_complete' => 'boolean',
            'organizer_profile_complete' => 'boolean',
            'is_organizer' => 'boolean',
            'is_placeholder' => 'boolean',
            'verification_code_expires_at' => 'datetime',
            'temp_email_verification_code_expires_at' => 'datetime',
        ];
    }

    protected function createdAt(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => Carbon::parse($value)?->format('Y-m-d')
        );
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function player(): HasOne
    {
        return $this->hasOne(Player::class);
    }

    public function organizer(): HasOne
    {
        return $this->hasOne(Organizer::class);
    }

    public function competitionRegistrations(): HasMany
    {
        return $this->hasMany(CompetitionRegistration::class);
    }

    public function competitionInvitations(): HasMany
    {
        return $this->hasMany(CompetitionInvitation::class);
    }

    public function challengesCreated(): HasMany
    {
        return $this->hasMany(Challenge::class, 'creator_user_id');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function adminRoles(): BelongsToMany
    {
        return $this->belongsToMany(AdminRole::class, 'admin_role_user', 'admin_user_id', 'admin_role_id')->withTimestamps();
    }

    public function hasAdminRole(string $slug): bool
    {
        return $this->type === 'management' && $this->adminRoles()->where('slug', $slug)->exists();
    }

    public function isSuperAdmin(): bool
    {
        // Kept for compatibility with legacy role records; Admin access no longer depends on it.
        return $this->type === 'management' && $this->status === 'ACTIVE' && $this->hasAdminRole('super-admin');
    }

    public function hasAdminPermission(string $key): bool
    {
        if ($this->status !== 'ACTIVE') {
            return false;
        }

        if ($this->type === 'admin') {
            return array_key_exists($key, \App\Support\AdminPermissionCatalog::all());
        }

        if ($this->type !== 'management') {
            return false;
        }

        return $this->adminRoles()
            ->whereNotIn('slug', ['admin', 'super-admin'])
            ->whereHas('permissions', fn ($query) => $query->where('key', $key))
            ->exists();
    }

    /** @return list<string> */
    public function adminPermissionKeys(): array
    {
        if ($this->status !== 'ACTIVE') {
            return [];
        }

        if ($this->type === 'admin') {
            return array_keys(\App\Support\AdminPermissionCatalog::all());
        }

        if ($this->type !== 'management') {
            return [];
        }

        return \App\Models\AdminPermission::query()
            ->whereHas('roles', fn ($roles) => $roles->whereNotIn('slug', ['admin', 'super-admin'])
                ->whereHas('users', fn ($users) => $users->whereKey($this->getKey())))
            ->orderBy('key')
            ->pluck('key')
            ->all();
    }
}
