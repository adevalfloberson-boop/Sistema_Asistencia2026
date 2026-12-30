<?php

namespace App\Services;

use App\Models\ClassAttendanceVerification;
use App\Models\ClassSession;
use App\Models\GuardianExcuse;
use Illuminate\Support\Facades\DB;

class GuardianExcuseService
{
    public function review(GuardianExcuse $excuse, array $data): GuardianExcuse
    {
        return DB::transaction(function () use ($excuse, $data): GuardianExcuse {
            $excuse = GuardianExcuse::query()->lockForUpdate()->findOrFail($excuse->id);
            abort_unless($excuse->status === 'pending', 422, 'Esta excusa ya fue revisada.');
            $approved = $data['decision'] === 'approved';
            $days = $excuse->type === 'medical' ? ($data['license_days'] ?? 1) : 1;
            $excuse->update([
                'status' => $data['decision'],
                'ends_on' => $approved ? $excuse->starts_on->copy()->addDays($days - 1) : null,
                'reviewer_name' => $data['reviewer_name'],
                'review_note' => $data['review_note'] ?? null,
                'reviewed_at' => now(),
            ]);

            if ($approved) {
                $this->applyToClasses($excuse);
            }

            return $excuse;
        });
    }

    private function applyToClasses(GuardianExcuse $excuse): void
    {
        $student = $excuse->student;
        $sessions = ClassSession::query()
            ->whereHas('course', fn ($query) => $query->where('school_id', $excuse->school_id))
            ->whereBetween('scheduled_at', [$excuse->starts_on->startOfDay(), $excuse->ends_on->endOfDay()])
            ->where(function ($query) use ($student): void {
                $query->whereHas('verifications', fn ($verification) => $verification->where('student_id', $student->id));
                if ($student->course_id !== null) {
                    $query->orWhere('course_id', $student->course_id);
                } else {
                    $query->orWhereHas('course', fn ($course) => $course->where('name', $student->curso));
                }
            })->orderBy('id')->lockForUpdate()->get();

        foreach ($sessions as $session) {
            $verification = ClassAttendanceVerification::query()->firstOrNew(['class_session_id' => $session->id, 'student_id' => $student->id]);
            if ($verification->exists && ! in_array($verification->status, [ClassAttendanceVerification::StatusAbsentCampus, ClassAttendanceVerification::StatusCampusAbsentClass], true)) {
                continue;
            }
            $verification->fill([
                'teacher_id' => $session->teacher_id,
                'status' => ClassAttendanceVerification::StatusExcused,
                'was_on_campus' => $verification->was_on_campus ?? false,
                'note' => trim(($verification->note ?? '').' Excusa familiar aprobada #'.$excuse->id),
                'verified_at' => now(),
            ])->save();
        }
    }
}
