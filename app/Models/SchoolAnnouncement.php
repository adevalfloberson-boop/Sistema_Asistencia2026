<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class SchoolAnnouncement extends Model
{
    use HasFactory;

    protected $fillable = ['school_id', 'created_by', 'created_by_name', 'request_id', 'title', 'message', 'course_ids', 'course_names', 'recipient_count', 'push_status', 'push_sent', 'push_failed', 'processing_started_at', 'processed_at'];

    protected function casts(): array
    {
        return [
            'course_ids' => 'array',
            'course_names' => 'array',
            'recipient_count' => 'integer',
            'push_sent' => 'integer',
            'push_failed' => 'integer',
            'processing_started_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function recipients(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'guardian_school_announcement');
    }

    public function audienceLabel(): string
    {
        return $this->course_names === [] ? 'Todos los cursos' : implode(', ', $this->course_names);
    }

    public function pushStatusLabel(): string
    {
        return match ($this->push_status) {
            'pending' => 'Pendiente de envío',
            'processing' => 'Enviando',
            'sent' => 'Enviada',
            'partial' => 'Envío parcial',
            'failed' => 'Envío fallido',
            'no_devices' => 'Sin dispositivos suscritos',
            'unavailable' => 'Push no configurado',
            'no_recipients' => 'Sin familias registradas',
            default => $this->push_status,
        };
    }
}
