<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GuardianExcuse extends Model
{
    use HasFactory;

    protected $fillable = ['school_id', 'student_id', 'guardian_id', 'type', 'starts_on', 'ends_on', 'message', 'voice_path', 'voice_mime', 'certificate_path', 'certificate_mime', 'status', 'reviewer_name', 'reviewed_at', 'review_note'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'reviewed_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    public function scopeApprovedOn(Builder $query, CarbonInterface $date): Builder
    {
        return $query->where('status', 'approved')->where('starts_on', '<=', $date->toDateString())->where('ends_on', '>=', $date->toDateString());
    }
}
