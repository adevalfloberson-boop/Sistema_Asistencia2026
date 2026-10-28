<?php

use App\Models\School;
use App\Models\SystemAuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->superadmin = User::factory()->create(['role' => 'superadmin', 'school_id' => null]);
    $this->session = ['user' => ['id' => $this->superadmin->id, 'role' => 'superadmin', 'username' => $this->superadmin->username]];
});

test('superadministrator has an independent saas console', function () {
    $this->withSession($this->session)->get(route('dashboard.superadmin'))
        ->assertOk()
        ->assertSee('Consola global del SuperAdmin')
        ->assertSee('Control real de toda la plataforma')
        ->assertSee('Organizaciones')
        ->assertSee('Auditoría');
});

test('superadministrator can filter organizations using real database records', function () {
    School::query()->create(['code' => 'NORTE', 'name' => 'Colegio Norte']);
    School::query()->create(['code' => 'SUR', 'name' => 'Colegio Sur']);

    $this->withSession($this->session)->get(route('dashboard.superadmin', [
        'section' => 'organizations',
        'organization_search' => 'Norte',
    ]))
        ->assertOk()
        ->assertSee('Colegio Norte')
        ->assertViewHas('schools', function ($schools): bool {
            return $schools->total() === 1 && $schools->first()->name === 'Colegio Norte';
        });
});

test('superadministrator can deactivate another user and the action is audited', function () {
    $user = User::factory()->create(['role' => 'teacher', 'is_active' => true]);

    $this->withSession($this->session)->put(route('superadmin.users.status', $user), [
        'is_active' => false,
    ])->assertRedirect(route('dashboard.superadmin', ['section' => 'users']));

    expect($user->fresh()->is_active)->toBeFalse()
        ->and(SystemAuditLog::query()->where('event', 'user.status_changed')->exists())->toBeTrue();
});

test('superadministrator cannot deactivate their own account', function () {
    $this->withSession($this->session)->put(route('superadmin.users.status', $this->superadmin), [
        'is_active' => false,
    ])->assertUnprocessable();

    expect($this->superadmin->fresh()->is_active)->toBeTrue();
});

test('institution administrator cannot access the global console', function () {
    $administrator = User::factory()->create(['role' => 'admin']);

    $this->withSession(['user' => [
        'id' => $administrator->id,
        'role' => 'admin',
        'username' => $administrator->username,
    ]])->get(route('dashboard.superadmin'))->assertForbidden();
});

test('superadministrator can create and suspend an institution with an audit log', function () {
    $this->withSession($this->session)->post(route('superadmin.schools.store'), [
        'code' => 'COLEGIO01',
        'name' => 'Colegio Uno',
        'tax_id' => 'RUT-123',
        'active_modules' => ['attendance'],
    ])->assertRedirect(route('dashboard.superadmin'));

    $school = School::query()->where('code', 'COLEGIO01')->firstOrFail();
    expect($school->active_modules)->toBe(['attendance']);

    $this->withSession($this->session)->put(route('superadmin.schools.status', $school), ['is_active' => false])
        ->assertRedirect(route('dashboard.superadmin'));

    expect($school->fresh()->is_active)->toBeFalse()
        ->and(SystemAuditLog::query()->where('event', 'school.status_changed')->exists())->toBeTrue();
});

test('superadministrator can upload an organization logo', function () {
    Storage::fake('public');

    $this->withSession($this->session)->post(route('superadmin.schools.store'), [
        'code' => 'LOGO01',
        'name' => 'Colegio con Logo',
        'logo' => UploadedFile::fake()->image('logo.png', 300, 300),
        'active_modules' => ['attendance'],
    ])->assertRedirect(route('dashboard.superadmin'));

    $school = School::query()->where('code', 'LOGO01')->firstOrFail();

    expect($school->logo_path)->toStartWith('school-logos/');
    Storage::disk('public')->assertExists($school->logo_path);
});

test('superadministrator can create a master administrator and download an encrypted backup', function () {
    $school = School::query()->create(['code' => 'COLEGIO02', 'name' => 'Colegio Dos']);

    $this->withSession($this->session)->post(route('superadmin.administrators.store'), [
        'school_id' => $school->id,
        'name' => 'Directora Dos',
        'username' => 'directora',
        'email' => 'directora@colegio.test',
        'password' => 'clave-segura-2026',
        'password_confirmation' => 'clave-segura-2026',
    ])->assertRedirect(route('dashboard.superadmin'));

    expect(User::query()->where('username', 'directora')->value('role'))->toBe('admin');

    $this->withSession($this->session)->get(route('superadmin.schools.backup', $school))
        ->assertOk()
        ->assertHeader('content-type', 'application/octet-stream')
        ->assertDontSee('Colegio Dos');
});
