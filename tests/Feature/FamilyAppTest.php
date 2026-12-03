<?php

use App\Models\Course;
use App\Models\Guardian;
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

test('login creates a one year remembered device token and logout revokes it', function () {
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
    expect($guardian->deviceTokens()->where('expires_at', '>', now()->addMonths(11))->exists())->toBeTrue();

    $this->post(route('families.logout'))->assertRedirect(route('families.login'));
    expect($guardian->deviceTokens()->count())->toBe(0);
});

test('family routes redirect guests to their own login', function () {
    $response = $this->get(route('families.dashboard'));

    $response->assertRedirect(route('families.login'));
});

test('family registration and login use separate rate limits', function () {
    foreach (range(1, 10) as $attempt) {
        $this->post(route('families.login.attempt'), [
            'email' => 'padre@example.com',
            'password' => "incorrecta-{$attempt}",
        ])->assertRedirect();
    }

    $this->post(route('families.login.attempt'), [
        'email' => 'padre@example.com',
        'password' => 'incorrecta-11',
    ])->assertStatus(429);

    $this->post(route('families.register.store'), [
        'guardian_name' => 'Juan Pérez',
        'email' => 'padre@example.com',
        'student_name' => 'María Elena Pérez',
        'password' => 'clave-segura-2026',
        'password_confirmation' => 'clave-segura-2026',
    ])->assertRedirect(route('families.dashboard'));
});
