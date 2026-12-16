<?php

use App\Models\Attendance;
use App\Models\Course;
use App\Models\Guardian;
use App\Models\GuardianDeviceToken;
use App\Models\School;
use App\Models\Student;
use App\Services\GuardianSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->school = School::query()->create(['code' => 'FAM001', 'name' => 'Centro Familiar']);
    $this->course = Course::factory()->create(['school_id' => $this->school->id, 'name' => '5to A']);
    $this->student = Student::query()->create([
        'school_id' => $this->school->id,
        'course_id' => $this->course->id,
        'matricula' => 'FAM-001',
        'nombre' => 'María Elena',
        'apellido' => 'Pérez',
        'curso' => $this->course->name,
        'id_lector' => 'FAM-501',
        'father_email' => 'padre@example.com',
        'mother_email' => 'madre@example.com',
        'is_active' => true,
    ]);
});

test('family landing starts with installation before registration', function () {
    $this->get(route('families.home'))
        ->assertOk()
        ->assertSee('Instalar aplicación')
        ->assertSee('Continuar al registro');

    $this->get(route('families.download'))
        ->assertOk()
        ->assertSee('Descarga la aplicación')
        ->assertSee('Instalar aplicación');
});

test('family manifest launches the installed app on the authenticated dashboard', function () {
    $this->get(route('families.manifest'))
        ->assertOk()
        ->assertJsonPath('start_url', route('families.dashboard'));
});

test('parent registers immediately with email and child name', function () {
    $response = $this->post(route('families.register.store'), [
        'guardian_name' => 'Juan Pérez',
        'email' => 'PADRE@example.com',
        'student_name' => 'Maria Elena Perez',
        'password' => 'clave-segura-2026',
        'password_confirmation' => 'clave-segura-2026',
    ]);

    $guardian = Guardian::query()->firstOrFail();

    $response->assertRedirect(route('families.dashboard'))
        ->assertSessionHas('guardian.id', $guardian->id)
        ->assertCookie(GuardianSessionService::COOKIE_NAME);
    expect($guardian->students()->whereKey($this->student->id)->exists())->toBeTrue()
        ->and($guardian->deviceTokens()->count())->toBe(1)
        ->and($guardian->email)->toBe('padre@example.com');
});

test('registration rejects an email that is not stored for the student', function () {
    $this->post(route('families.register.store'), [
        'guardian_name' => 'Persona Desconocida',
        'email' => 'intruso@example.com',
        'student_name' => 'María Elena Pérez',
        'password' => 'clave-segura-2026',
        'password_confirmation' => 'clave-segura-2026',
    ])->assertSessionHasErrors('student_name');

    expect(Guardian::query()->count())->toBe(0);
});

test('guardian dashboard only exposes linked students', function () {
    $guardian = Guardian::factory()->create(['email' => 'padre@example.com']);
    $guardian->students()->attach($this->student->id, ['relationship' => 'father']);
    $otherStudent = Student::query()->create([
        'school_id' => $this->school->id,
        'course_id' => $this->course->id,
        'matricula' => 'FAM-002',
        'nombre' => 'Otro',
        'apellido' => 'Estudiante',
        'curso' => $this->course->name,
        'id_lector' => 'FAM-502',
        'is_active' => true,
    ]);

    $session = ['guardian' => ['id' => $guardian->id, 'name' => $guardian->name, 'email' => $guardian->email]];

    $this->withSession($session)->get(route('families.dashboard'))
        ->assertOk()
        ->assertSee('María Elena Pérez')
        ->assertDontSee('Otro Estudiante');
    $this->withSession($session)->get(route('families.children.show', $otherStudent))->assertNotFound();
});

test('guardian dashboard shows the date and time of the latest attendance', function () {
    $this->travelTo('2026-12-04 08:00:00');
    $guardian = Guardian::factory()->create(['email' => 'padre@example.com']);
    $guardian->students()->attach($this->student->id, ['relationship' => 'father']);
    Attendance::query()->create([
        'school_id' => $this->school->id,
        'student_id' => $this->student->id,
        'matricula' => $this->student->matricula,
        'id_lector' => $this->student->id_lector,
        'fecha_hora' => '2026-12-04 07:42:00',
        'curso' => $this->student->curso,
        'estado' => 'Entrada',
        'tipo' => 'Entrada',
        'is_ignored' => false,
    ]);
    $session = ['guardian' => ['id' => $guardian->id, 'name' => $guardian->name, 'email' => $guardian->email]];

    $this->withSession($session)
        ->get(route('families.dashboard'))
        ->assertOk()
        ->assertSee('Presente')
        ->assertSee('Entrada · 4 dic. 2026 · 07:42');
});

test('guardian dashboard shows the general daily attendance summary and commercial contact', function () {
    $this->travelTo('2026-12-15 10:00:00');
    $guardian = Guardian::factory()->create(['email' => 'padre@example.com']);
    $guardian->students()->attach($this->student->id, ['relationship' => 'father']);

    foreach ([
        ['2026-12-14 07:30:00', false],
        ['2026-12-15 08:15:00', true],
    ] as [$dateTime, $isLate]) {
        Attendance::query()->create([
            'school_id' => $this->school->id,
            'student_id' => $this->student->id,
            'matricula' => $this->student->matricula,
            'id_lector' => $this->student->id_lector,
            'fecha_hora' => $dateTime,
            'curso' => $this->student->curso,
            'estado' => 'Entrada',
            'tipo' => 'Entrada',
            'is_ignored' => false,
            'is_late' => $isLate,
        ]);
    }

    $session = ['guardian' => ['id' => $guardian->id, 'name' => $guardian->name, 'email' => $guardian->email]];

    $this->withSession($session)
        ->get(route('families.dashboard'))
        ->assertOk()
        ->assertSee('Presente con tardanza')
        ->assertSee('data-family-present="2"', escape: false)
        ->assertSee('data-family-late="1"', escape: false)
        ->assertSee('data-family-absent="20"', escape: false)
        ->assertSee('data-family-percentage="9.1"', escape: false)
        ->assertSee('Este porciento (%) es general en base al ponche diario del estudiante.')
        ->assertSee('Cada asignatura tiene su pase de lista y porciento (%) individual como lo indica la norma de registro académico.')
        ->assertSee('Contáctanos al 829-601-1429');
});

test('family child screen marks a school day without an entry as an absence', function () {
    $this->travelTo('2026-12-15 10:00:00');
    $guardian = Guardian::factory()->create(['email' => 'padre@example.com']);
    $guardian->students()->attach($this->student->id, ['relationship' => 'father']);
    $session = ['guardian' => ['id' => $guardian->id, 'name' => $guardian->name, 'email' => $guardian->email]];

    $this->withSession($session)
        ->get(route('families.children.show', $this->student))
        ->assertOk()
        ->assertSee('Ausente')
        ->assertSee('bg-rose-500 text-white');
});

test('guardian dashboard automatically links active students sharing the parent email', function () {
    $guardian = Guardian::factory()->create(['email' => 'padre@example.com']);
    $guardian->students()->attach($this->student->id, ['relationship' => 'father']);
    $sibling = Student::query()->create([
        'school_id' => $this->school->id,
        'course_id' => $this->course->id,
        'matricula' => 'FAM-003',
        'nombre' => 'Pedro Luis',
        'apellido' => 'Pérez',
        'curso' => $this->course->name,
        'id_lector' => 'FAM-503',
        'father_email' => 'PADRE@example.com',
        'is_active' => true,
    ]);

    $session = ['guardian' => ['id' => $guardian->id, 'name' => $guardian->name, 'email' => $guardian->email]];

    $this->withSession($session)->get(route('families.dashboard'))
        ->assertOk()
        ->assertSee('María Elena Pérez')
        ->assertSee('Pedro Luis Pérez');

    expect($guardian->students()->whereKey($sibling->id)->exists())->toBeTrue()
        ->and($guardian->students()->whereKey($sibling->id)->firstOrFail()->pivot->relationship)->toBe('father');
});

test('login creates a persistent remembered device token and logout revokes it', function () {
    $guardian = Guardian::factory()->create([
        'email' => 'padre@example.com',
        'password' => 'clave-segura-2026',
    ]);
    $guardian->students()->attach($this->student->id, ['relationship' => 'father']);

    $response = $this->post(route('families.login.attempt'), [
        'email' => 'padre@example.com',
        'password' => 'clave-segura-2026',
    ]);

    $response->assertRedirect(route('families.dashboard'))->assertCookie(GuardianSessionService::COOKIE_NAME);
    expect($guardian->deviceTokens()->where('expires_at', '>', now()->addDays(399))->exists())->toBeTrue();

    $this->post(route('families.logout'))->assertRedirect(route('families.login'));
    expect($guardian->deviceTokens()->count())->toBe(0);
});

test('remembered device restores an expired session and renews persistent access', function () {
    $guardian = Guardian::factory()->create(['email' => 'padre@example.com']);
    $guardian->students()->attach($this->student->id, ['relationship' => 'father']);
    $plainToken = 'token-persistente-de-prueba';
    $deviceToken = GuardianDeviceToken::factory()->create([
        'guardian_id' => $guardian->id,
        'token_hash' => hash('sha256', $plainToken),
        'expires_at' => now()->addDay(),
    ]);

    $this->withCookie(GuardianSessionService::COOKIE_NAME, $plainToken)
        ->get(route('families.dashboard'))
        ->assertOk()
        ->assertSessionHas('guardian.id', $guardian->id)
        ->assertCookie(GuardianSessionService::COOKIE_NAME);

    expect($deviceToken->fresh()->expires_at->greaterThan(now()->addDays(399)))->toBeTrue();
});

test('remembered family bypasses public access screens without entering a password', function () {
    $guardian = Guardian::factory()->create(['email' => 'padre@example.com']);
    $guardian->students()->attach($this->student->id, ['relationship' => 'father']);
    $plainToken = 'token-de-acceso-automatico';
    GuardianDeviceToken::factory()->create([
        'guardian_id' => $guardian->id,
        'token_hash' => hash('sha256', $plainToken),
        'expires_at' => now()->addDays(300),
    ]);

    $this->withCookie(GuardianSessionService::COOKIE_NAME, $plainToken)
        ->get(route('families.home'))
        ->assertRedirect(route('families.dashboard'));
    $this->get(route('families.login'))->assertRedirect(route('families.dashboard'));
    $this->get(route('families.register'))->assertRedirect(route('families.dashboard'));
});

test('guardian can keep sessions active on multiple devices', function () {
    $guardian = Guardian::factory()->create([
        'email' => 'padre@example.com',
        'password' => 'clave-segura-2026',
    ]);
    $guardian->students()->attach($this->student->id, ['relationship' => 'father']);

    foreach (['Android 1', 'Android 2', 'iPhone'] as $device) {
        $this->withHeader('User-Agent', $device)->post(route('families.login.attempt'), [
            'email' => 'padre@example.com',
            'password' => 'clave-segura-2026',
        ])->assertRedirect(route('families.dashboard'));
    }

    expect($guardian->deviceTokens()->count())->toBe(3);
});

test('family routes redirect guests to their own login', function () {
    $response = $this->get(route('families.dashboard'));

    $response->assertRedirect(route('families.login'));
});

test('family access does not rate limit repeated login attempts', function () {
    foreach (range(1, 25) as $attempt) {
        $this->post(route('families.login.attempt'), [
            'email' => 'padre@example.com',
            'password' => "incorrecta-{$attempt}",
        ])->assertRedirect();
    }

    $this->post(route('families.register.store'), [
        'guardian_name' => 'Juan Pérez',
        'email' => 'padre@example.com',
        'student_name' => 'María Elena Pérez',
        'password' => 'clave-segura-2026',
        'password_confirmation' => 'clave-segura-2026',
    ])->assertRedirect(route('families.dashboard'));
});
