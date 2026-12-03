<?php

namespace App\Services;

use App\Models\Guardian;
use App\Models\Student;
use Illuminate\Support\Str;

class GuardianStudentSyncService
{
    public function sync(Guardian $guardian): void
    {
        $email = Str::lower(trim($guardian->email));
        $students = Student::query()
            ->select(['id', 'father_email', 'mother_email'])
            ->where('is_active', true)
            ->whereHas('school', fn ($query) => $query->where('is_active', true))
            ->where(function ($query) use ($email): void {
                $query->whereRaw('LOWER(father_email) = ?', [$email])
                    ->orWhereRaw('LOWER(mother_email) = ?', [$email]);
            })
            ->get();

        $studentsWithRelationships = $students->mapWithKeys(function (Student $student) use ($email): array {
            $relationship = Str::lower(trim((string) $student->father_email)) === $email
                ? 'father'
                : 'mother';

            return [$student->getKey() => ['relationship' => $relationship]];
        })->all();

        if ($studentsWithRelationships === []) {
            return;
        }

        $guardian->students()->syncWithoutDetaching($studentsWithRelationships);
    }
}
