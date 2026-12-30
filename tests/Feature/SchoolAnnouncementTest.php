<?php

use App\Models\Course;
use App\Models\Guardian;
use App\Models\School;
use App\Models\SchoolAnnouncement;
use App\Models\Student;
use App\Models\User;
use App\Services\GuardianPushNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('school announcements publish once to selected families and send push independently of app visibility', function () {
    $school = School::query()->create(['code' => 'NOTICE-1', 'name' => 'Centro Avisos']);
    $otherSchool = School::query()->create(['code' => 'NOTICE-2', 'name' => 'Otro centro']);
    $course = Course::factory()->create(['school_id' => $school->id, 'name' => '5to A']);
    $otherCourse = Course::factory()->create(['school_id' => $school->id, 'name' => '5to B']);
    $foreignCourse = Course::factory()->create(['school_id' => $otherSchool->id, 'name' => '5to A']);
    $admin = User::factory()->create(['school_id' => $school->id, 'role' => 'admin']);
    $session = ['user' => ['id' => $admin->id, 'name' => $admin->name, 'username' => $admin->username, 'role' => 'admin', 'school_id' => $school->id]];

    $makeStudent = fn (School $center, Course $grade, string $pin) => Student::query()->create([
        'school_id' => $center->id, 'course_id' => $grade->id, 'curso' => $grade->name,
        'nombre' => 'Estudiante', 'apellido' => $pin, 'matricula' => 'NOTICE-'.$pin, 'id_lector' => $pin, 'is_active' => true,
    ]);
    $guardian = Guardian::factory()->create();
    $guardian->students()->attach([
        $makeStudent($school, $course, '101')->id => ['relationship' => 'father'],
        $makeStudent($school, $course, '102')->id => ['relationship' => 'father'],
    ]);
    $otherGuardian = Guardian::factory()->create();
    $otherGuardian->students()->attach($makeStudent($school, $otherCourse, '103')->id, ['relationship' => 'mother']);
    $foreignGuardian = Guardian::factory()->create();
    $foreignGuardian->students()->attach($makeStudent($otherSchool, $foreignCourse, '104')->id, ['relationship' => 'father']);

    $data = [
        'request_id' => (string) Str::uuid(), 'title' => 'Salida a las 2 PM', 'message' => 'Hoy los estudiantes salen a las 2:00 PM.',
        'audience' => 'courses', 'course_ids' => [$course->id],
    ];
    $this->withSession($session)->get(route('dashboard.admin.page', 'announcements'))->assertOk()->assertSee('Avisos a familias');
    $this->withSession($session)->post(route('schools.announcements.store', $otherSchool), $data)->assertForbidden();
    $this->withSession($session)->post(route('schools.announcements.store', $school), array_replace($data, ['course_ids' => [$foreignCourse->id]]))->assertSessionHasErrors('course_ids.0');
    $this->withSession($session)->post(route('schools.announcements.store', $school), $data)->assertRedirect();
    $this->withSession($session)->post(route('schools.announcements.store', $school), $data)->assertRedirect();

    $notice = SchoolAnnouncement::query()->sole();
    expect($notice->recipient_count)->toBe(1)
        ->and($notice->recipients()->pluck('guardians.id')->all())->toBe([$guardian->id])
        ->and($notice->push_status)->toBe('pending');
    $this->withSession(['guardian' => ['id' => $guardian->id, 'name' => $guardian->name, 'email' => $guardian->email]])
        ->get(route('families.announcements.index'))->assertOk()->assertSee('Salida a las 2 PM');
    $this->get(route('families.dashboard'))->assertOk()->assertSee('Salida a las 2 PM');
    $this->withSession(['guardian' => ['id' => $otherGuardian->id, 'name' => $otherGuardian->name, 'email' => $otherGuardian->email]])
        ->get(route('families.announcements.index'))->assertOk()->assertDontSee('Salida a las 2 PM');
    $this->withSession(['guardian' => ['id' => $foreignGuardian->id, 'name' => $foreignGuardian->name, 'email' => $foreignGuardian->email]])
        ->get(route('families.announcements.index'))->assertOk()->assertDontSee('Salida a las 2 PM');

    $push = Mockery::mock(GuardianPushNotificationService::class);
    $push->shouldReceive('sendSchoolAnnouncement')->once()->withArgs(fn (SchoolAnnouncement $announcement) => $announcement->id === $notice->id)->andReturn(['status' => 'sent', 'sent' => 1, 'failed' => 0]);
    $this->app->instance(GuardianPushNotificationService::class, $push);
    $this->artisan('attendance:send-school-announcements')->assertSuccessful();
    $this->artisan('attendance:send-school-announcements')->assertSuccessful();
    expect($notice->fresh()->push_status)->toBe('sent')->and($notice->fresh()->push_sent)->toBe(1);

    $this->withSession($session)->post(route('schools.announcements.store', $school), array_replace($data, [
        'request_id' => (string) Str::uuid(), 'title' => 'Aviso general', 'audience' => 'school',
    ]))->assertRedirect();
    $general = SchoolAnnouncement::query()->where('title', 'Aviso general')->sole();
    expect($general->recipient_count)->toBe(2)
        ->and($general->recipients()->pluck('guardians.id')->sort()->values()->all())->toBe([$guardian->id, $otherGuardian->id])
        ->and($general->course_ids)->toBe([]);
});
