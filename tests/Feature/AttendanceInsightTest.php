<?php

use App\Models\Attendance;
use App\Models\AttendanceInsight;
use App\Models\AttendanceInsightAlert;
use App\Models\Course;
use App\Models\Guardian;
use App\Models\GuardianExcuse;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Services\AttendanceInsightService;
use App\Services\GuardianPushNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('automatic reports count closed school days and send each consecutive alert only once', function () {
    $this->travelTo('2026-12-04 18:30:00');
    $school = School::query()->create(['code' => 'INSIGHT', 'name' => 'Centro de indicadores']);
    $course = Course::factory()->create(['school_id' => $school->id, 'internship_weekday' => null]);
    $createStudent = function (string $name, string $pin) use ($school, $course): Student {
        $student = Student::query()->create(['school_id' => $school->id, 'course_id' => $course->id, 'curso' => $course->name, 'nombre' => $name, 'apellido' => 'Prueba', 'matricula' => 'INS-'.$pin, 'id_lector' => $pin, 'is_active' => true]);
        $student->forceFill(['created_at' => '2026-08-01 08:00:00'])->save();

        return $student;
    };
    $absent = $createStudent('Ana', '101');
    $late = $createStudent('Luis', '102');
    $present = $createStudent('Maria', '103');
    $excused = $createStudent('Rosa', '104');
    $guardian = Guardian::factory()->create();
    $guardian->students()->attach($absent->id, ['relationship' => 'father']);
    $record = function (Student $student, string $date, bool $late = false) use ($school): void {
        Attendance::query()->create(['school_id' => $school->id, 'student_id' => $student->id, 'matricula' => $student->matricula, 'id_lector' => $student->id_lector, 'curso' => $student->curso, 'fecha_hora' => $date.' 08:00:00', 'estado' => 'Entrada', 'tipo' => 'Entrada', 'is_ignored' => false, 'is_late' => $late]);
    };

    foreach (['2026-11-27', '2026-11-30'] as $day) {
        foreach ([$absent, $late, $present, $excused] as $student) {
            $record($student, $day);
        }
    }
    $school->scheduleExceptions()->create(['date' => '2026-12-02', 'is_non_school_day' => true, 'reason' => 'No school']);
    foreach (['2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04'] as $day) {
        $record($present, $day);
        $record($late, $day, true);
    }
    GuardianExcuse::query()->create(['school_id' => $school->id, 'student_id' => $excused->id, 'guardian_id' => $guardian->id, 'type' => 'medical', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-04', 'message' => 'Test license', 'voice_path' => 'test.wav', 'voice_mime' => 'audio/wav', 'status' => 'approved']);

    $push = Mockery::mock(GuardianPushNotificationService::class);
    $push->shouldReceive('sendInsightAlert')->twice();
    $this->app->instance(GuardianPushNotificationService::class, $push);
    $service = app(AttendanceInsightService::class);
    $this->artisan('attendance:generate-insights', ['--school' => $school->id])->assertSuccessful();
    expect(AttendanceInsight::query()->where('school_id', $school->id)->count())->toBe(4);
    $service->generate($school, today());

    $insight = AttendanceInsight::query()->where('student_id', $absent->id)->sole();
    $lateInsight = AttendanceInsight::query()->where('student_id', $late->id)->sole();
    $excusedInsight = AttendanceInsight::query()->where('student_id', $excused->id)->sole();
    expect($insight->metrics['month']['expected'])->toBe(3)
        ->and($insight->metrics['month']['absent'])->toBe(3)
        ->and($insight->metrics['month']['percentage'])->toEqual(0)
        ->and($insight->metrics['previous_month']['percentage'])->toEqual(100)
        ->and($insight->flags)->toContain('accumulated', 'consecutive', 'risk', 'decline')
        ->and($lateInsight->metrics['streak']['days'])->toBe(3)
        ->and($lateInsight->metrics['streak']['type'])->toBe('late')
        ->and($excusedInsight->metrics['month']['expected'])->toBe(0)
        ->and($excusedInsight->flags)->toBe([])
        ->and(AttendanceInsightAlert::query()->count())->toBe(2);

    $admin = User::factory()->create(['school_id' => $school->id, 'role' => 'admin']);
    $adminSession = ['user' => ['id' => $admin->id, 'name' => $admin->name, 'role' => 'admin', 'school_id' => $school->id]];
    $this->withSession($adminSession)->get(route('dashboard.admin.page', ['page' => 'reports']))
        ->assertOk()->assertSee('Reportes inteligentes')->assertSee('Ana Prueba')->assertSee('3 ausencias consecutivas');
    $this->withSession(['guardian' => ['id' => $guardian->id, 'name' => $guardian->name, 'email' => $guardian->email]])->get(route('families.dashboard'))
        ->assertOk()->assertSee('Avisos de asistencia')->assertSee('Ana Prueba')->assertDontSee('Luis Prueba');
    $this->withSession($adminSession)->put(route('schools.attendance-insights.update', $school), [
        'weekly_absences' => 4, 'monthly_absences' => 8, 'yearly_absences' => 15,
        'consecutive_days' => 4, 'risk_percentage' => 60, 'decline_points' => 15, 'school_year_start_month' => 8,
    ])->assertRedirect();
    expect($school->fresh()->insightSettings()['weekly_absences'])->toBe(4)
        ->and(AttendanceInsight::query()->where('student_id', $absent->id)->sole()->flags)->not->toContain('accumulated', 'consecutive')
        ->and(AttendanceInsightAlert::query()->whereNull('resolved_on')->count())->toBe(0);

    $this->travelTo('2026-12-08 18:30:00');
    $record($present, '2026-12-08');
    $service->generate($school->fresh(), today());
    $afterGap = AttendanceInsight::query()->where('student_id', $absent->id)->whereDate('as_of', today())->sole();
    expect($afterGap->metrics['streak']['days'])->toBe(1)
        ->and($afterGap->metrics['month']['unconfirmed'])->toBe(1)
        ->and($afterGap->metrics['month']['absent'])->toBe(4);
});
