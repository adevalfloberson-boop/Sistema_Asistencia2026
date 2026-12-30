<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceInsight;
use App\Models\AttendanceInsightAlert;
use App\Models\GuardianExcuse;
use App\Models\School;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AttendanceInsightService
{
    public static function closedDate(): Carbon
    {
        return now()->hour >= 18 ? today() : today()->subDay();
    }

    public function __construct(private readonly GuardianPushNotificationService $pushNotifications) {}

    public function generate(School $school, Carbon $asOf, bool $publishAlerts = true): int
    {
        $asOf = $asOf->copy()->startOfDay();
        $settings = $school->insightSettings();
        $yearStart = $asOf->copy()->startOfMonth()->month((int) $settings['school_year_start_month']);
        if ($yearStart->gt($asOf)) {
            $yearStart->subYear();
        }

        $weekStart = $asOf->copy()->startOfWeek();
        $monthStart = $asOf->copy()->startOfMonth();
        $previousStart = $monthStart->copy()->subMonth();
        $previousEnd = $monthStart->copy()->subDay();

        $schoolEntries = [];
        $studentEntries = [];
        $entries = Attendance::query()
            ->where('school_id', $school->id)
            ->whereNotNull('student_id')
            ->where('tipo', 'Entrada')
            ->where('is_ignored', false)
            ->whereBetween('fecha_hora', [$yearStart, $asOf->copy()->endOfDay()])
            ->orderBy('fecha_hora')->orderBy('id')
            ->cursor();

        foreach ($entries as $entry) {
            $date = $entry->fecha_hora->toDateString();
            $schoolEntries[$date] = true;
            $studentEntries[$entry->student_id][$date] ??= $entry->is_late ? 'late' : 'present';
        }

        $nonSchoolDates = $school->scheduleExceptions()
            ->where('is_non_school_day', true)
            ->whereDate('date', '>=', $yearStart)->whereDate('date', '<=', $asOf)
            ->get()->map(fn ($exception) => $exception->date->toDateString())->flip();
        $schoolDates = [];
        for ($day = $yearStart->copy(); $day->lte($asOf); $day->addDay()) {
            if ($day->isWeekday() && ! $nonSchoolDates->has($day->toDateString())) {
                $schoolDates[$day->toDateString()] = $day->isoWeekday();
            }
        }

        $approvedExcuses = GuardianExcuse::query()->where('school_id', $school->id)
            ->where('status', 'approved')
            ->whereDate('starts_on', '<=', $asOf)
            ->whereDate('ends_on', '>=', $yearStart)
            ->get()->groupBy('student_id');
        $courses = $school->courses()->get()->keyBy('name');

        $students = Student::query()->where('school_id', $school->id)->where('is_active', true)
            ->with(['course', 'attendanceExceptions' => fn ($query) => $query->whereDate('date', '>=', $yearStart)->whereDate('date', '<=', $asOf)])
            ->get()->filter(fn (Student $student): bool => ($student->course ?? $courses->get($student->curso))?->is_active !== false);

        $rows = [];
        $streaks = [];
        foreach ($students as $student) {
            $entriesByDate = $studentEntries[$student->id] ?? [];
            $course = $student->course ?? $courses->get($student->curso);
            $exceptions = $student->attendanceExceptions->map(fn ($exception) => $exception->date->toDateString())->flip();
            $excuses = $approvedExcuses->get($student->id, collect());
            $enrolledOn = $student->created_at?->toDateString() ?? $yearStart->toDateString();
            if ($entriesByDate !== []) {
                $enrolledOn = min($enrolledOn, array_key_first($entriesByDate));
            }

            $days = [];
            foreach ($schoolDates as $date => $weekday) {
                if ($date < $enrolledOn || $exceptions->has($date) || $weekday === $course?->internship_weekday) {
                    continue;
                }

                if (! isset($schoolEntries[$date])) {
                    $days[$date] = 'unconfirmed';

                    continue;
                }

                $days[$date] = $entriesByDate[$date] ?? ($excuses->contains(fn (GuardianExcuse $excuse): bool => $excuse->starts_on->toDateString() <= $date && $excuse->ends_on->toDateString() >= $date) ? 'excused' : 'absent');
            }

            $metrics = [
                'week' => $this->period($days, $weekStart, $asOf),
                'month' => $this->period($days, $monthStart, $asOf),
                'year' => $this->period($days, $yearStart, $asOf),
                'previous_month' => $this->period($days, $previousStart, $previousEnd),
                'streak' => $this->streak($days),
            ];
            $flags = [];
            $accumulated = [];
            foreach (['week' => 'weekly_absences', 'month' => 'monthly_absences', 'year' => 'yearly_absences'] as $period => $key) {
                if ($metrics[$period]['absent'] > $settings[$key]) {
                    $accumulated[] = $period;
                }
            }
            $metrics['accumulated_periods'] = $accumulated;
            if ($accumulated !== []) {
                $flags[] = 'accumulated';
            }
            if ($metrics['streak']['days'] >= $settings['consecutive_days']) {
                $flags[] = 'consecutive';
                $streaks[$student->id] = $metrics['streak'];
            }

            $currentPercentage = $metrics['month']['percentage'];
            $previousPercentage = $metrics['previous_month']['percentage'];
            $metrics['decline_points'] = $currentPercentage !== null && $previousPercentage !== null
                ? round($previousPercentage - $currentPercentage, 1) : null;
            if ($currentPercentage !== null && $currentPercentage < $settings['risk_percentage']) {
                $flags[] = 'risk';
            }
            if ($metrics['decline_points'] !== null && $metrics['decline_points'] >= $settings['decline_points']) {
                $flags[] = 'decline';
            }
            $metrics['thresholds'] = $settings;

            $rows[] = [
                'school_id' => $school->id,
                'student_id' => $student->id,
                'as_of' => $asOf->toDateString(),
                'metrics' => json_encode($metrics, JSON_THROW_ON_ERROR),
                'flags' => json_encode($flags, JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::transaction(function () use ($school, $asOf, $rows): void {
            foreach (array_chunk($rows, 100) as $chunk) {
                AttendanceInsight::query()->upsert($chunk, ['school_id', 'student_id', 'as_of'], ['metrics', 'flags', 'updated_at']);
            }
            AttendanceInsight::query()->where('school_id', $school->id)->where('as_of', $asOf->toDateString())
                ->whereNotIn('student_id', array_column($rows, 'student_id'))->delete();
        });

        if ($publishAlerts) {
            $this->publishStreakAlerts($school, $asOf, $students, $streaks);
        }

        return count($rows);
    }

    private function period(array $days, Carbon $start, Carbon $end): array
    {
        $counts = ['present' => 0, 'late' => 0, 'absent' => 0, 'excused' => 0, 'unconfirmed' => 0];
        $startDate = $start->toDateString();
        $endDate = $end->toDateString();
        foreach ($days as $date => $status) {
            if ($date >= $startDate && $date <= $endDate) {
                $counts[$status]++;
            }
        }
        $expected = $counts['present'] + $counts['late'] + $counts['absent'];
        $attended = $counts['present'] + $counts['late'];

        return $counts + [
            'expected' => $expected,
            'percentage' => $expected === 0 ? null : round($attended / $expected * 100, 1),
        ];
    }

    private function streak(array $days): array
    {
        $type = end($days);
        if (! in_array($type, ['absent', 'late'], true)) {
            return ['type' => null, 'days' => 0, 'starts_on' => null, 'ends_on' => null];
        }
        $count = 0;
        $start = null;
        foreach (array_reverse($days, true) as $date => $status) {
            if ($type !== $status) {
                break;
            }
            $count++;
            $start = $date;
        }

        return ['type' => $type, 'days' => $count, 'starts_on' => $start, 'ends_on' => array_key_last($days)];
    }

    private function publishStreakAlerts(School $school, Carbon $asOf, Collection $students, array $streaks): void
    {
        $activeAlerts = AttendanceInsightAlert::query()->where('school_id', $school->id)->whereNull('resolved_on')->get()->groupBy('student_id');
        foreach ($students as $student) {
            $streak = $streaks[$student->id] ?? null;
            foreach ($activeAlerts->get($student->id, collect()) as $alert) {
                if ($streak === null || $alert->type !== $streak['type'] || $alert->starts_on->toDateString() !== $streak['starts_on']) {
                    $alert->update(['resolved_on' => $asOf->toDateString()]);
                }
            }
            if ($streak === null) {
                continue;
            }

            $alert = AttendanceInsightAlert::query()->firstOrCreate([
                'school_id' => $school->id,
                'student_id' => $student->id,
                'type' => $streak['type'],
                'starts_on' => Carbon::parse($streak['starts_on'])->toDateTimeString(),
            ], ['last_seen_on' => $streak['ends_on'], 'days' => $streak['days']]);

            if ($alert->wasRecentlyCreated) {
                $this->pushNotifications->sendInsightAlert($alert);
            } else {
                $alert->update(['last_seen_on' => $streak['ends_on'], 'days' => $streak['days'], 'resolved_on' => null]);
            }
        }
    }
}
