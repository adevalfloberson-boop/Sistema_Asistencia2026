<?php

use App\Http\Controllers\GuardianPortalController;
use App\Models\Attendance;
use App\Models\Course;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

test('administrator can activate and revoke a private guardian portal', function () {
    $school = School::query()->create(['code' => 'PWA001', 'name' => 'Centro PWA']);
    $course = Course::factory()->create(['school_id' => $school->id, 'name' => '5to A']);
    $student = Student::query()->create([
        'school_id' => $school->id,
        'course_id' => $course->id,
        'matricula' => 'PWA-001',
        'nombre' => 'Ana',
        'apellido' => 'Familia',
        'curso' => $course->name,
        'id_lector' => '501',
        'is_active' => true,
    ]);
    $admin = User::factory()->create(['school_id' => $school->id, 'role' => 'admin']);
    $session = ['user' => ['id' => $admin->id, 'role' => 'admin', 'school_id' => $school->id]];

    $this->withSession($session)->post(route('students.guardian-portal.generate', $student))->assertRedirect();

    $student->refresh();
    $portalUrl = GuardianPortalController::portalUrl($student);
    $version = hash('sha256', $student->updated_at->format('U.u'));
    $manifestUrl = URL::signedRoute('guardian.manifest', ['student' => $student, 'version' => $version]);
    $this->get($portalUrl)->assertOk()->assertSee('Portal de familias')->assertSee('Ana Familia');
    $this->getJson($manifestUrl)->assertOk()->assertJsonPath('display', 'standalone');

    $this->withSession($session)->delete(route('students.guardian-portal.revoke', $student))->assertRedirect();
    $this->get($portalUrl)->assertNotFound();
});

test('guardian activity exposes only the linked student records', function () {
    $school = School::query()->create(['code' => 'PWA002', 'name' => 'Centro Privado']);
    $course = Course::factory()->create(['school_id' => $school->id, 'name' => '6to B']);
    $student = Student::query()->create([
        'school_id' => $school->id,
        'course_id' => $course->id,
        'matricula' => 'PWA-002',
        'nombre' => 'Luis',
        'apellido' => 'Protegido',
        'curso' => $course->name,
        'id_lector' => '502',
        'is_active' => true,
    ]);
    $otherStudent = Student::query()->create([
        'school_id' => $school->id,
        'course_id' => $course->id,
        'matricula' => 'PWA-003',
        'nombre' => 'Otra',
        'apellido' => 'Persona',
        'curso' => $course->name,
        'id_lector' => '503',
        'is_active' => true,
    ]);

    foreach ([$student, $otherStudent] as $index => $person) {
        Attendance::query()->create([
            'school_id' => $school->id,
            'student_id' => $person->id,
            'matricula' => $person->matricula,
            'id_lector' => $person->id_lector,
            'fecha_hora' => now()->subMinutes($index),
            'curso' => $course->name,
            'estado' => 'A tiempo',
            'tipo' => 'Entrada',
            'reader_name' => $index === 0 ? 'Puerta familiar' : 'Puerta ajena',
            'is_late' => false,
            'is_ignored' => false,
        ]);
    }

    $version = hash('sha256', $student->updated_at->format('U.u'));
    $activityUrl = URL::signedRoute('guardian.activity', ['student' => $student, 'version' => $version]);

    $this->getJson($activityUrl)
        ->assertOk()
        ->assertJsonPath('status.label', 'Presente')
        ->assertJsonCount(1, 'today')
        ->assertJsonPath('today.0.reader', 'Puerta familiar')
        ->assertJsonMissing(['reader' => 'Puerta ajena']);
});

test('school administrator cannot manage a guardian portal from another school', function () {
    $school = School::query()->create(['code' => 'PWA003', 'name' => 'Centro Uno']);
    $otherSchool = School::query()->create(['code' => 'PWA004', 'name' => 'Centro Dos']);
    $course = Course::factory()->create(['school_id' => $otherSchool->id, 'name' => '4to A']);
    $student = Student::query()->create([
        'school_id' => $otherSchool->id,
        'course_id' => $course->id,
        'matricula' => 'PWA-004',
        'nombre' => 'Estudiante',
        'apellido' => 'Ajeno',
        'curso' => $course->name,
        'id_lector' => '504',
        'is_active' => true,
    ]);
    $admin = User::factory()->create(['school_id' => $school->id, 'role' => 'admin']);
    $previousUpdatedAt = $student->updated_at;

    $this->withSession(['user' => ['id' => $admin->id, 'role' => 'admin', 'school_id' => $school->id]])
        ->post(route('students.guardian-portal.generate', $student))
        ->assertForbidden();

    expect($student->fresh()->updated_at->equalTo($previousUpdatedAt))->toBeTrue();
});
