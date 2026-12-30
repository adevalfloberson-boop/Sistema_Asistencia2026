<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceInsightAlert extends Model
{
    use HasFactory;

    protected $fillable = ['school_id', 'student_id', 'type', 'starts_on', 'last_seen_on', 'resolved_on', 'days'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'last_seen_on' => 'date', 'resolved_on' => 'date', 'days' => 'integer'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function label(): string
    {
        return $this->type === 'absent' ? 'Ausencias consecutivas' : 'Tardanzas consecutivas';
    }
}
