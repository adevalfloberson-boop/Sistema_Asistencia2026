<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Student;

class GuardianAttendanceService
{
    /** @return array{status: array{label: string, tone: string, detail: string}, today: array<int, array<string, mixed>>, recent: array<int, array<string, mixed>>, last_record_id: int|null} */
    public function forStudent(Student $student): array
    {
        $todayAttendances = Attendance::query()
            ->where('student_id', $student->id)
            ->where('school_id', $student->school_id)
            ->where('is_ignored', false)
            ->whereDate('fecha_hora', today())
            ->orderBy('fecha_hora')
            ->get();
        $recentAttendances = Attendance::query()
            ->where('student_id', $student->id)
            ->where('school_id', $student->school_id)
            ->where('is_ignored', false)
            ->latest('fecha_hora')
            ->limit(12)
            ->get();
        $latest = $todayAttendances->last();

        $status = match (true) {
            $latest === null => ['label' => 'Sin registro hoy', 'tone' => 'pending', 'detail' => 'Todavía no se ha recibido una marcación.'],
            $latest->tipo === 'Salida' => ['label' => 'Salida registrada', 'tone' => 'departed', 'detail' => 'Última marcación a las '.$latest->fecha_hora->format('H:i').'.'],
            $latest->is_late => ['label' => 'Presente con tardanza', 'tone' => 'late', 'detail' => 'Entrada registrada a las '.$latest->fecha_hora->format('H:i').'.'],
            default => ['label' => 'Presente', 'tone' => 'present', 'detail' => 'Entrada registrada a las '.$latest->fecha_hora->format('H:i').'.'],
        };

        return [
            'status' => $status,
            'today' => $todayAttendances->map(fn (Attendance $attendance): array => $this->attendanceData($attendance))->all(),
            'recent' => $recentAttendances->map(fn (Attendance $attendance): array => $this->attendanceData($attendance))->all(),
            'last_record_id' => $recentAttendances->first()?->id,
        ];
    }

    /** @return array{id: int, type: string, status: string|null, date: string, time: string, datetime: string, reader: string} */
    private function attendanceData(Attendance $attendance): array
    {
        return [
            'id' => $attendance->id,
            'type' => $attendance->tipo,
            'status' => $attendance->is_late ? 'Tardanza' : $attendance->estado,
            'date' => $attendance->fecha_hora->locale('es')->isoFormat('D MMM YYYY'),
            'time' => $attendance->fecha_hora->format('H:i'),
            'datetime' => $attendance->fecha_hora->toIso8601String(),
            'reader' => $attendance->reader_name ?: 'Lector escolar',
        ];
    }
}
