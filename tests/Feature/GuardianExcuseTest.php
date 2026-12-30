<?php

use App\Models\ClassAttendanceVerification;
use App\Models\ClassSession;
use App\Models\Course;
use App\Models\Guardian;
use App\Models\GuardianExcuse;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('family medical excuse requires written voice and certificate evidence and changes only absences after approval', function () {
    Storage::fake('local');
    $school = School::query()->create(['code' => 'EXCUSE', 'name' => 'School Test', 'early_departure_token' => str_repeat('a', 64)]);
    $course = Course::factory()->create(['school_id' => $school->id]);
    $student = Student::query()->create(['school_id' => $school->id, 'course_id' => $course->id, 'matricula' => 'MED001', 'nombre' => 'Ana', 'apellido' => 'Prueba', 'curso' => $course->name, 'id_lector' => '201', 'is_active' => true]);
    $guardian = Guardian::factory()->create();
    $guardian->students()->attach($student->id, ['relationship' => 'father']);
    $teacher = User::factory()->create(['role' => 'teacher', 'school_id' => $school->id]);
    $absence = ClassSession::factory()->create(['course_id' => $course->id, 'teacher_id' => $teacher->id, 'scheduled_at' => today()->addHours(9), 'status' => 'closed']);
    $present = ClassSession::factory()->create(['course_id' => $course->id, 'teacher_id' => $teacher->id, 'scheduled_at' => today()->addHours(10), 'status' => 'closed']);
    $later = ClassSession::factory()->create(['course_id' => $course->id, 'teacher_id' => $teacher->id, 'scheduled_at' => today()->addDay()->addHours(10), 'status' => 'closed']);
    $absentVerification = ClassAttendanceVerification::factory()->create(['class_session_id' => $absence->id, 'student_id' => $student->id, 'teacher_id' => $teacher->id, 'status' => 'absent_campus']);
    $presentVerification = ClassAttendanceVerification::factory()->create(['class_session_id' => $present->id, 'student_id' => $student->id, 'teacher_id' => $teacher->id, 'status' => 'present']);
    $session = ['guardian' => ['id' => $guardian->id, 'name' => $guardian->name, 'email' => $guardian->email]];
    $fields = ['student_id' => $student->id, 'type' => 'medical', 'starts_on' => today()->toDateString()];
    $this->withSession($session)->post(route('families.excuses.store'), $fields)->assertSessionHasErrors(['message', 'voice_note', 'certificate']);
    $this->withSession($session)->post(route('families.excuses.store'), $fields + ['message' => 'Cita medica', 'voice_note' => UploadedFile::fake()->create('nota.webm', 10, 'audio/webm')])->assertSessionHasErrors('certificate');
    $this->withSession($session)->post(route('families.excuses.store'), $fields + ['message' => 'Cita medica', 'voice_note' => UploadedFile::fake()->create('nota.webm', 10, 'audio/webm'), 'certificate' => UploadedFile::fake()->image('licencia.jpg', 600, 800)])->assertRedirect(route('families.excuses.index'));
    $excuse = GuardianExcuse::query()->sole();
    expect($excuse->status)->toBe('pending')->and($absentVerification->fresh()->status)->toBe('absent_campus');
    Storage::disk('local')->assertExists($excuse->voice_path);
    Storage::disk('local')->assertExists($excuse->certificate_path);
    $this->withSession($session)->get(route('families.excuses.index'))->assertOk()->assertSee('Pendiente');
    $anotherSchool = School::query()->create(['code' => 'OTHER-EXC', 'name' => 'Otra escuela', 'early_departure_token' => str_repeat('b', 64)]);
    $this->get(route('public.early-departures.excuses.audio', [$anotherSchool->early_departure_token, $excuse]))->assertNotFound();
    $this->post(route('public.early-departures.excuses.review', [$anotherSchool->early_departure_token, $excuse]), ['decision' => 'approved', 'reviewer_name' => 'Otro', 'license_days' => 2])->assertNotFound();
    $this->get(route('public.early-departures.excuses.audio', [$school->early_departure_token, $excuse]))->assertOk();

    $this->get(route('public.early-departures.excuses.certificate', [$anotherSchool->early_departure_token, $excuse]))->assertNotFound();
    $this->get(route('public.early-departures.excuses.certificate', [$school->early_departure_token, $excuse]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get(route('public.early-departures.excuses.print', [$anotherSchool->early_departure_token, $excuse]))->assertNotFound();
    $this->get(route('public.early-departures.excuses.print', [$school->early_departure_token, $excuse]))->assertOk()->assertSee('Imprimir / Guardar PDF')->assertSee('Ana Prueba')->assertDontSee('ESTADO:')->assertSee('Cita medica')->assertDontSee('Evidencias recibidas')->assertDontSee('name="include-certificate"', false);

    Student::query()->create(['school_id' => $school->id, 'course_id' => $course->id, 'matricula' => 'OTHER001', 'nombre' => 'Sin', 'apellido' => 'Solicitud', 'curso' => $course->name, 'id_lector' => '202', 'is_active' => true]);
    $this->get(route('public.early-departures.show', ['token' => $school->early_departure_token, 'tab' => 'excusas']))->assertOk()->assertSee('Cita medica')->assertSee('Ana Prueba')->assertDontSee('Sin Solicitud')->assertSee('Abrir imagen completa')->assertDontSee('Buscar estudiante');
    $this->get(route('public.early-departures.show', $school->early_departure_token))->assertOk()->assertSee('Sin Solicitud')->assertDontSee('Cita medica');

    $admin = User::factory()->create(['school_id' => $school->id, 'role' => 'admin', 'name' => 'Encargada del centro']);
    $this->withSession(['user' => ['id' => $admin->id]])->get(route('public.early-departures.show', ['token' => $school->early_departure_token, 'tab' => 'excusas']))->assertOk()->assertSee($admin->name)->assertDontSee('name="reviewer_name"', false);
    $this->withSession(['user' => ['id' => $admin->id]])->post(route('public.early-departures.excuses.review', [$school->early_departure_token, $excuse]), ['decision' => 'approved', 'reviewer_name' => 'Nombre manipulado', 'license_days' => 2])->assertRedirect();
    expect($excuse->fresh()->reviewer_name)->toBe($admin->name);
    $this->get(route('public.early-departures.excuses.print', [$school->early_departure_token, $excuse]))->assertOk()->assertSee('Imprimir / Guardar PDF')->assertSee($admin->name)->assertSee('Ana Prueba')->assertDontSee('ESTADO:')->assertSee('Cita medica')->assertDontSee('Evidencias recibidas');

    $secondExcuse = GuardianExcuse::factory()->create([
        'school_id' => $school->id,
        'student_id' => $student->id,
        'guardian_id' => $guardian->id,
        'message' => 'Second printable excuse',
    ]);
    $singlePrint = $this->get(route('public.early-departures.excuses.print', [$school->early_departure_token, $excuse]))->assertOk();
    expect(substr_count($singlePrint->getContent(), 'class="excuse-copy"'))->toBe(2);
    $batchPrint = $this->get(route('public.early-departures.excuses.print-batch', ['token' => $school->early_departure_token, 'excuse_ids' => [$excuse->id, $secondExcuse->id]]))->assertOk()->assertSee('Cita medica')->assertSee('Second printable excuse');
    expect(substr_count($batchPrint->getContent(), 'class="excuse-copy"'))->toBe(2)
        ->and(substr_count($batchPrint->getContent(), 'class="paper"'))->toBe(1);
    $this->get(route('public.early-departures.excuses.print-batch', ['token' => $anotherSchool->early_departure_token, 'excuse_ids' => [$excuse->id, $secondExcuse->id]]))->assertNotFound();

    expect($excuse->fresh()->ends_on->toDateString())->toBe(today()->addDay()->toDateString())
        ->and($absentVerification->fresh()->status)->toBe('excused')
        ->and($presentVerification->fresh()->status)->toBe('present')
        ->and($later->verifications()->sole()->status)->toBe('excused');
});
