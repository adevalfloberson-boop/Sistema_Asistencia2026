<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceInsight extends Model
{
    use HasFactory;

    protected $fillable = ['school_id', 'student_id', 'as_of', 'metrics', 'flags'];

    protected function casts(): array
    {
        return ['as_of' => 'date', 'metrics' => 'array', 'flags' => 'array'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function scopeLatestForSchools(Builder $query): Builder
    {
        return $query->where('as_of', function ($subquery): void {
            $subquery->from('attendance_insights as latest')->selectRaw('MAX(latest.as_of)')
                ->whereColumn('latest.school_id', 'attendance_insights.school_id');
        });
    }
}
