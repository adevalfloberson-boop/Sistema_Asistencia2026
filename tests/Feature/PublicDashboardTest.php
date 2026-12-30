<?php

use App\Models\AdmsEvent;
use App\Models\Attendance;
use App\Models\BiometricDevice;
use App\Models\Course;
use App\Models\DeviceCommand;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('administrator can generate and revoke a public dashboard link', function () {
    $school = School::query()->create(['code' => 'PUB001', 'name' => 'Escuela Pública']);
    $admin = User::factory()->create(['school_id' => $school->id, 'role' => 'admin']);
    $session = ['user' => ['id' => $admin->id, 'role' => 'admin', 'school_id' => $school->id]];

    $this->withSession($session)->post(route('schools.public-dashboard.generate', $school))->assertRedirect();

    $token = $school->fresh()->public_dashboard_token;
    expect($token)->toBeString()->toHaveLength(64);
    $this->get(route('public.dashboard.show', $token))->assertOk()->assertSee('Asistencia en tiempo real');

    $this->withSession($session)->delete(route('schools.public-dashboard.revoke', $school))->assertRedirect();
    $this->get(route('public.dashboard.show', $token))->assertNotFound();
});

test('public dashboard shows live attendance without authentication', function () {
    $school = School::query()->create([
        'code' => 'LIVE001',
        'name' => 'Centro Escolar en Vivo',
        'public_dashboard_token' => str_repeat('a', 64),
    ]);
    $course = Course::factory()->create([
        'school_id' => $school->id,
        'name' => '5to A',
    ]);
    $student = Student::query()->create([
        'school_id' => $school->id,
        'course_id' => $course->id,
        'matricula' => 'EST-002',
        'nombre' => 'María',
        'apellido' => 'Pérez',
        'curso' => '5to A',
        'sexo' => 'Femenino',
        'id_lector' => '2',
    ]);
    Student::query()->create([
        'school_id' => $school->id,
        'course_id' => $course->id,
        'matricula' => 'EST-003',
        'nombre' => 'José',
        'apellido' => 'Ausente',
        'curso' => '5to A',
        'sexo' => 'Masculino',
        'id_lector' => '3',
    ]);
    $internshipStudent = Student::query()->create([
        'school_id' => $school->id,
        'course_id' => $course->id,
        'matricula' => 'EST-004',
        'nombre' => 'Laura',
        'apellido' => 'Pasantía',
        'curso' => '5to A',
        'sexo' => 'Femenino',
        'id_lector' => '4',
    ]);
    $internshipStudent->attendanceExceptions()->create(['date' => today(), 'reason' => 'Pasantía individual']);
    Attendance::query()->create([
        'school_id' => $school->id,
        'student_id' => $student->id,
        'matricula' => $student->matricula,
        'id_lector' => '2',
        'fecha_hora' => now(),
        'curso' => '5to A',
        'estado' => 'A tiempo',
        'tipo' => 'Entrada',
        'reader_name' => 'Entrada principal',
        'is_late' => false,
        'is_ignored' => false,
    ]);

    $this->get(route('public.dashboard.show', $school->public_dashboard_token))
        ->assertOk()
        ->assertSee('Centro Escolar en Vivo')
        ->assertSee('María Pérez')
        ->assertSee('José Ausente')
        ->assertSee('Actividad en vivo')
        ->assertSee('Docentes')
        ->assertSee('Personal de apoyo')
        ->assertSee('Presentes / Total')
        ->assertSee('data-open-dialog="public-present-dialog"', escape: false)
        ->assertSee('data-open-dialog="public-late-dialog"', escape: false)
        ->assertSee('data-open-dialog="public-total-dialog"', escape: false)
        ->assertSee('data-open-dialog="public-absent-dialog"', escape: false)
        ->assertSee('Hembras')
        ->assertSee('Varones')
        ->assertDontSee('Eventos ADMS sin filtrar');

    $this->getJson(route('public.dashboard.activity', $school->public_dashboard_token))
        ->assertOk()
        ->assertJsonPath('summary.present', 1)
        ->assertJsonPath('summary.absent', 1)
        ->assertJsonPath('summary.female', 2)
        ->assertJsonPath('summary.male', 1)
        ->assertJsonPath('courses.0.present_female', 1)
        ->assertJsonPath('courses.0.male', 1)
        ->assertJsonPath('rosters.absent.0.name', 'José Ausente')
        ->assertJsonMissing(['name' => 'Laura Pasantía'])
        ->assertJsonPath('records.0.name', 'María Pérez');
});

test('staff registered in the teacher panel count separately when ADMS sends a punch', function () {
    $this->travelTo('2026-12-28 07:00:00');
    $school = School::query()->create([
        'code' => 'STAFF001', 'name' => 'Escuela de Personal', 'public_dashboard_token' => str_repeat('s', 64),
    ]);
    $admin = User::factory()->create(['school_id' => $school->id, 'role' => 'admin']);
    $teacher = User::factory()->create(['school_id' => $school->id, 'role' => 'teacher']);
    User::factory()->create(['school_id' => $school->id, 'role' => 'teacher']);
    $session = ['user' => ['id' => $admin->id, 'role' => 'admin', 'school_id' => $school->id]];

    $this->withSession($session)->put(route('teachers.bind-pin', $teacher), ['id_lector' => '801'])->assertRedirect();
    $this->withSession($session)->post(route('staff.store'), [
        'school_id' => $school->id, 'name' => 'Personal de prueba', 'job_title' => 'Seguridad', 'id_lector' => '802',
    ])->assertRedirect();
    $this->withSession($session)->post(route('staff.store'), [
        'school_id' => $school->id, 'name' => 'Otro personal', 'job_title' => 'Apoyo', 'id_lector' => '801',
    ])->assertSessionHasErrors('id_lector');
    $this->assertDatabaseCount('staff_members', 2);
    $this->assertDatabaseCount('users', 3);
    $this->withSession($session)->get(route('dashboard.admin.page', 'teachers'))
        ->assertOk()->assertSee('Personal de prueba')->assertSee('802')
        ->assertSee('data-personnel-filter="teachers"', escape: false)
        ->assertSee('data-personnel-filter="support"', escape: false)
        ->assertSee('data-personnel-search-value="Personal de prueba Seguridad 802"', escape: false)
        ->assertSee('data-personnel-state="active"', escape: false)
        ->assertSee('data-personnel-status', escape: false);

    $device = BiometricDevice::query()->create([
        'school_id' => $school->id, 'key' => 'staff-reader', 'name' => 'Lector de prueba',
        'serial_number' => 'STAFF-READER', 'connection_mode' => 'adms',
    ]);
    $this->withSession($session)->get(route('dashboard.admin.page', 'enrollment'))
        ->assertOk()->assertSee('Registrar biometría del personal')
        ->assertSee('Personal de prueba')->assertSee($teacher->name);
    $this->withSession($session)->post(route('staff.enroll'), [
        'staff_member_id' => $teacher->staffMember->id,
        'biometric_device_id' => $device->id,
        'biometric_type' => 'fingerprint',
        'finger_index' => 1,
        'biometric_consent' => 1,
    ])->assertRedirect();
    $enrollmentCommand = DeviceCommand::query()->where('type', 'enroll')->firstOrFail();
    expect($enrollmentCommand->student_id)->toBeNull()
        ->and($enrollmentCommand->payload['staff_member_id'])->toBe($teacher->staffMember->id)
        ->and($enrollmentCommand->payload['user_id'])->toBe('801');
    $this->get('/iclock/getrequest?SN=STAFF-READER')->assertOk()->assertSeeText('DATA UPDATE USERINFO PIN=801');
    $this->get('/iclock/getrequest?SN=STAFF-READER')->assertOk()->assertSeeText("ENROLL_FP PIN=801\tFID=1");
    $this->call('POST', '/iclock/devicecmd?SN=STAFF-READER', [], [], [], [], "ID={$enrollmentCommand->id}&Return=0&CMD=ENROLL_FP")->assertOk();
    expect($enrollmentCommand->fresh()->status)->toBe('completed');
    $this->travel(5)->minutes();
    $payload = "801\t2026-12-28 07:05:00\t0\t1\t0\t0\t0\n802\t2026-12-28 07:05:00\t0\t1\t0\t0\t0\n";
    $this->call('POST', '/iclock/cdata?SN=STAFF-READER&table=ATTLOG', [], [], [], [], $payload)->assertOk();
    $this->call('POST', '/iclock/cdata?SN=STAFF-READER&table=ATTLOG', [], [], [], [], $payload)->assertOk();
    expect(AdmsEvent::query()->whereNotNull('staff_member_id')->count())->toBe(2);
    $this->assertDatabaseCount('attendances', 0);

    $this->getJson(route('public.dashboard.activity', $school->public_dashboard_token))
        ->assertOk()
        ->assertJsonPath('summary.teachers_present', 1)
        ->assertJsonPath('summary.teachers_total', 2)
        ->assertJsonPath('summary.support_present', 1)
        ->assertJsonPath('summary.support_total', 1)
        ->assertJsonPath('summary.present', 0);

    $this->travelBack();
});

test('public dashboard excludes students and records from deactivated courses', function () {
    $school = School::query()->create([
        'code' => 'ARCHIVE001',
        'name' => 'Centro con cursos archivados',
        'public_dashboard_token' => str_repeat('b', 64),
    ]);
    $activeCourse = Course::factory()->create([
        'school_id' => $school->id,
        'name' => 'Curso Activo',
        'is_active' => true,
    ]);
    $inactiveCourse = Course::factory()->create([
        'school_id' => $school->id,
        'name' => 'Curso Archivado',
        'is_active' => false,
    ]);
    $activeStudent = Student::query()->create([
        'school_id' => $school->id,
        'course_id' => $activeCourse->id,
        'matricula' => 'ACTIVE-001',
        'nombre' => 'Alumno',
        'apellido' => 'Activo',
        'curso' => $activeCourse->name,
        'id_lector' => 'ACTIVE-1',
    ]);
    $archivedStudent = Student::query()->create([
        'school_id' => $school->id,
        'course_id' => $inactiveCourse->id,
        'matricula' => 'ARCHIVED-001',
        'nombre' => 'Alumno',
        'apellido' => 'Archivado',
        'curso' => $inactiveCourse->name,
        'id_lector' => 'ARCHIVED-1',
    ]);

    foreach ([$activeStudent, $archivedStudent] as $student) {
        Attendance::query()->create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'matricula' => $student->matricula,
            'id_lector' => $student->id_lector,
            'fecha_hora' => now(),
            'curso' => $student->curso,
            'estado' => 'A tiempo',
            'tipo' => 'Entrada',
            'is_ignored' => false,
        ]);
    }

    $this->getJson(route('public.dashboard.activity', $school->public_dashboard_token))
        ->assertOk()
        ->assertJsonPath('summary.total', 1)
        ->assertJsonPath('summary.present', 1)
        ->assertJsonPath('courses.0.name', 'Curso Activo')
        ->assertJsonMissing(['name' => 'Alumno Archivado']);
});
