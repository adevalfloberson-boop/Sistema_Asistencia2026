<?php

namespace App\Models;

use Database\Factories\GuardianFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Guardian extends Authenticatable
{
    /** @use HasFactory<GuardianFactory> */
    use HasFactory;

    protected $fillable = ['name', 'email', 'password', 'is_active', 'last_login_at'];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class)
            ->withPivot('relationship')
            ->withTimestamps();
    }

    public function schoolAnnouncements(): BelongsToMany
    {
        return $this->belongsToMany(SchoolAnnouncement::class, 'guardian_school_announcement');
    }

    public function deviceTokens(): HasMany
    {
        return $this->hasMany(GuardianDeviceToken::class);
    }

    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(GuardianPushSubscription::class);
    }
}
