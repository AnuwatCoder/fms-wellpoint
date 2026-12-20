<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string|null $authentik_id
 * @property bool $requires_health_profile
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $approved_at
 * @property string|null $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'department_id',
    'authentik_id',
    'requires_health_profile',
    'employee_no',
    'name',
    'email',
    'email_verified_at',
    'password',
    'approved_at',
    'status',
    'daily_step_goal',
    'joined_project_at',
    'last_login_at',
])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    protected $attributes = ['status' => 'active'];

    public function offlineKey(): string
    {
        return hash_hmac('sha256', 'wellpoint.offline.'.$this->id.'.'.$this->created_at?->getTimestamp(), (string) config('app.key'));
    }

    public function participationStatus(): string
    {
        if ($this->approved_at === null) {
            return $this->status === 'active' ? 'pending' : 'rejected';
        }

        return $this->status === 'active' ? 'approved' : 'suspended';
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return HasOne<UserProfile, $this> */
    public function profile(): HasOne
    {
        return $this->hasOne(UserProfile::class);
    }

    /** @return HasMany<ConsentRecord, $this> */
    public function consentRecords(): HasMany
    {
        return $this->hasMany(ConsentRecord::class);
    }

    /** @return HasMany<StepEvidence, $this> */
    public function stepEvidences(): HasMany
    {
        return $this->hasMany(StepEvidence::class);
    }

    /** @return HasMany<StepRecord, $this> */
    public function stepRecords(): HasMany
    {
        return $this->hasMany(StepRecord::class);
    }

    /** @return HasMany<WalkingSession, $this> */
    public function walkingSessions(): HasMany
    {
        return $this->hasMany(WalkingSession::class);
    }

    /** @return HasOne<PointWallet, $this> */
    public function pointWallet(): HasOne
    {
        return $this->hasOne(PointWallet::class);
    }

    /** @return HasMany<PointTransaction, $this> */
    public function pointTransactions(): HasMany
    {
        return $this->hasMany(PointTransaction::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requires_health_profile' => 'boolean',
            'email_verified_at' => 'datetime',
            'approved_at' => 'datetime',
            'password' => 'hashed',
            'daily_step_goal' => 'integer',
            'joined_project_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}
