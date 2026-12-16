<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class GuardianAttendanceService
{
    /** @return array{status: array{label: string, tone: string, detail: string}, summary: array{present: int, on_time: int, late: int, absent: int, expected: int, percentage: float, period: string}, today: array<int, array<string, mixed>>, recent: array<int, array<string, mixed>>, last_record_id: int|null} */
    public function forStudent(Student $student): array
    {
        $student->loadMissing(['school', 'course']);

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
        $summary = $this->attendanceSummary($student);

        $status = match (true) {
            $latest === null && $summary['expected_today'] => ['label' => 'Ausente', 'tone' => 'absent', 'detail' => 'Todavía no se ha recibido una entrada hoy.'],
            $latest === null => ['label' => 'Sin jornada hoy', 'tone' => 'pending', 'detail' => 'Hoy no se contabiliza como día lectivo.'],
            $latest->tipo === 'Salida' => ['label' => 'Salida registrada', 'tone' => 'departed', 'detail' => 'Última marcación a las '.$latest->fecha_hora->format('H:i').'.'],
            $latest->is_late => ['label' => 'Presente con tardanza', 'tone' => 'late', 'detail' => 'Entrada registrada a las '.$latest->fecha_hora->format('H:i').'.'],
            default => ['label' => 'Presente', 'tone' => 'present', 'detail' => 'Entrada registrada a las '.$latest->fecha_hora->format('H:i').'.'],
        };

        return [
            'status' => $status,
            'summary' => collect($summary)->except('expected_today')->all(),
            'today' => $todayAttendances->map(fn (Attendance $attendance): array => $this->attendanceData($attendance))->all(),
            'recent' => $recentAttendances->map(fn (Attendance $attendance): array => $this->attendanceData($attendance))->all(),
            'last_record_id' => $recentAttendances->first()?->id,
        ];
    }

    /** @return array{present: int, on_time: int, late: int, absent: int, expected: int, percentage: float, period: string, expected_today: bool} */
    private function attendanceSummary(Student $student): array
    {
        $endDate = today();
        $startDate = $endDate->copy()->subDays(29);
        $expectedDates = $this->expectedSchoolDates($student, $startDate, $endDate);
        $expectedDateKeys = $expectedDates->map(fn (Carbon $date): string => $date->toDateString());
        $entries = Attendance::query()
            ->where('student_id', $student->id)
            ->where('school_id', $student->school_id)
            ->where('is_ignored', false)
            ->where('tipo', 'Entrada')
            ->whereBetween('fecha_hora', [$startDate->copy()->startOfDay(), $endDate->copy()->endOfDay()])
            ->oldest('fecha_hora')
            ->get()
            ->unique(fn (Attendance $attendance): string => $attendance->fecha_hora->toDateString())
            ->filter(fn (Attendance $attendance): bool => $expectedDateKeys->contains($attendance->fecha_hora->toDateString()))
            ->values();

        $present = $entries->count();
        $late = $entries->where('is_late', true)->count();
        $expected = $expectedDates->count();

        return [
            'present' => $present,
            'on_time' => max(0, $present - $late),
            'late' => $late,
            'absent' => max(0, $expected - $present),
            'expected' => $expected,
            'percentage' => $expected === 0 ? 0.0 : round(($present / $expected) * 100, 1),
            'period' => 'Últimos 30 días',
            'expected_today' => $expectedDateKeys->contains($endDate->toDateString()),
        ];
    }

    /** @return Collection<int, Carbon> */
    private function expectedSchoolDates(Student $student, Carbon $startDate, Carbon $endDate): Collection
    {
        $nonSchoolDates = $student->school?->scheduleExceptions()
            ->where('is_non_school_day', true)
            ->whereBetween('date', [$startDate->toDateString(), $endDate->toDateString()])
            ->pluck('date')
            ->map(fn ($date): string => Carbon::parse($date)->toDateString())
            ->all() ?? [];
        $studentExceptionDates = $student->attendanceExceptions()
            ->whereBetween('date', [$startDate->toDateString(), $endDate->toDateString()])
            ->pluck('date')
            ->map(fn ($date): string => Carbon::parse($date)->toDateString())
            ->all();
        $internshipWeekday = $student->course?->internship_weekday;

        return collect(range(0, (int) $startDate->diffInDays($endDate)))
            ->map(fn (int $days): Carbon => $startDate->copy()->addDays($days))
            ->filter(fn (Carbon $date): bool => $date->isWeekday()
                && ! in_array($date->toDateString(), $nonSchoolDates, true)
                && ! in_array($date->toDateString(), $studentExceptionDates, true)
                && ($internshipWeekday === null || $date->isoWeekday() !== $internshipWeekday))
            ->values();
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
