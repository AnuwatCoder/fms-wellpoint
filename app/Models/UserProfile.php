<?php

namespace App\Models;

use Database\Factories\UserProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<string,bool>|null $notification_preferences
 * @property string|null $leaderboard_alias
 * @property string|null $weight_kg
 * @property string|null $height_cm
 * @property string|null $age
 */
#[Fillable([
    'user_id',
    'preferred_name',
    'leaderboard_alias',
    'weight_kg',
    'height_cm',
    'age',
    'avatar_path',
    'phone',
    'locale',
    'show_real_name_on_leaderboard',
    'leaderboard_opt_in',
    'notification_preferences',
    'metadata',
])]
#[Hidden(['weight_kg', 'height_cm', 'age'])]
class UserProfile extends Model
{
    /** @use HasFactory<UserProfileFactory> */
    use HasFactory;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'weight_kg' => 'encrypted',
            'height_cm' => 'encrypted',
            'age' => 'encrypted',
            'show_real_name_on_leaderboard' => 'boolean',
            'leaderboard_opt_in' => 'boolean',
            'notification_preferences' => 'array',
            'metadata' => 'array',
        ];
    }
}
