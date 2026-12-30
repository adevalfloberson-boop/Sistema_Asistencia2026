<?php

namespace App\Models;

use Database\Factories\StaffMemberFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StaffMember extends Model
{
    /** @use HasFactory<StaffMemberFactory> */
    use HasFactory;

    protected $fillable = ['school_id', 'teacher_id', 'name', 'job_title', 'id_lector', 'pin_assigned_at', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'pin_assigned_at' => 'datetime'];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(AdmsEvent::class);
    }
}
