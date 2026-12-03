<?php

namespace App\Models;

use Database\Factories\GuardianDeviceTokenFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GuardianDeviceToken extends Model
{
    /** @use HasFactory<GuardianDeviceTokenFactory> */
    use HasFactory;

    protected $fillable = ['guardian_id', 'token_hash', 'device_name', 'user_agent', 'last_used_at', 'expires_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }
}
