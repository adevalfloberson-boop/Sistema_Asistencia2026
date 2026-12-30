<?php

use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function schoolAdminSession(User $admin): array
{
    return ['user' => ['id' => $admin->id, 'username' => $admin->username, 'role' => 'admin', 'school_id' => $admin->school_id]];
}

test('school administrator sees the configuration center for only their school', function () {
    $school = School::query()->create(['code' => 'CONF-A', 'name' => 'Centro A']);
    $otherSchool = School::query()->create(['code' => 'CONF-B', 'name' => 'Centro B']);
    $admin = User::factory()->create(['role' => 'admin', 'school_id' => $school->id]);

    $this->withSession(schoolAdminSession($admin))->get(route('dashboard.admin.page', 'settings'))
        ->assertOk()->assertSee('Horarios y asistencia')->assertSee('Días sin clases')->assertDontSee('Servidor SMTP')
        ->assertDontSee('Enviar notificaciones por correo')
        ->assertSee('Resumen de reglas actuales')->assertSee($school->name)->assertDontSee($otherSchool->name);
});

test('legacy email configuration endpoints are unavailable', function () {
    $school = School::query()->create(['code' => 'NO-MAIL', 'name' => 'Centro App']);
    $admin = User::factory()->create(['role' => 'admin', 'school_id' => $school->id]);
    $session = schoolAdminSession($admin);

    $this->withSession($session)->put(route('schools.notifications.update', $school), [
        'email_enabled' => '1',
    ])->assertNotFound();

    $this->withSession($session)->put(route('schools.mail.update', $school), [
        'smtp_host' => 'smtp.gmail.com',
    ])->assertNotFound();
});

test('administrator updates schedules and notification preferences for their school', function () {
    config()->set('attendance.email_notifications_enabled', true);
    $school = School::query()->create(['code' => 'RULES', 'name' => 'Centro Reglas']);
    $admin = User::factory()->create(['role' => 'admin', 'school_id' => $school->id]);
    $session = schoolAdminSession($admin);

    $this->withSession($session)->put(route('schools.settings.update', $school), [
        'attendance_entry_time' => '07:30', 'attendance_exit_time' => '13:30',
        'attendance_late_grace_minutes' => 15,
    ])->assertRedirect(route('dashboard.admin.page', 'settings'));
    $this->withSession($session)->put(route('schools.notifications.update', $school), [
        'email_enabled' => '1', 'notify_entry' => '1', 'notify_early_departure' => '1', 'send_to_father' => '1',
    ])->assertRedirect(route('dashboard.admin.page', 'settings'));

    expect($school->fresh()->attendance_entry_time->format('H:i'))->toBe('07:30')
        ->and($school->fresh()->attendance_late_grace_minutes)->toBe(15)
        ->and($school->notificationSetting->email_enabled)->toBeTrue()
        ->and($school->notificationSetting->notify_exit)->toBeFalse()
        ->and($school->notificationSetting->send_to_mother)->toBeFalse();
});

test('smtp password is encrypted and never rendered back into the settings page', function () {
    config()->set('attendance.email_notifications_enabled', true);
    $school = School::query()->create(['code' => 'MAIL', 'name' => 'Centro Correo']);
    $admin = User::factory()->create(['role' => 'admin', 'school_id' => $school->id]);
    $session = schoolAdminSession($admin);

    $this->withSession($session)->put(route('schools.mail.update', $school), [
        'smtp_host' => 'smtp.example.test', 'smtp_port' => 587, 'smtp_security' => 'starttls',
        'smtp_username' => 'mailer@example.test', 'smtp_password' => 'super-secret-password',
        'from_address' => 'asistencia@example.test', 'from_name' => 'Asistencia Escolar',
        'notification_message' => '{estudiante} llegó a las {hora}.',
        'device_alerts_enabled' => '1', 'device_alert_recipients' => ['superflober516@gmail.com', 'honattanreyes58@gmail.com'],
        'developer_branding_enabled' => '1', 'developer_name' => 'Master BI',
        'developer_message' => 'Tecnología para la educación.', 'developer_phone' => '809-555-0101',
        'developer_email' => 'contacto@masterbi.test', 'developer_website' => 'https://masterbi.test',
    ])->assertRedirect(route('dashboard.admin.page', 'settings'));

    $rawPassword = DB::table('school_notification_settings')->where('school_id', $school->id)->value('smtp_password');
    expect($rawPassword)->not->toBe('super-secret-password')->and($school->notificationSetting->smtp_password)->toBe('super-secret-password');
    expect($school->notificationSetting->developer_branding_enabled)->toBeTrue()
        ->and($school->notificationSetting->device_alerts_enabled)->toBeTrue()
        ->and($school->notificationSetting->device_alert_email)->toBe('superflober516@gmail.com, honattanreyes58@gmail.com')
        ->and($school->notificationSetting->notification_message)->toBe('{estudiante} llegó a las {hora}.')
        ->and($school->notificationSetting->developer_name)->toBe('Master BI')
        ->and($school->notificationSetting->developer_website)->toBe('https://masterbi.test');
    $this->withSession($session)->get(route('dashboard.admin.page', 'settings'))->assertOk()->assertDontSee('super-secret-password');
});

test('administrator can preview the real attendance notification', function () {
    config()->set('attendance.email_notifications_enabled', true);
    $school = School::query()->create(['code' => 'PREVIEW', 'name' => 'Centro Vista Previa']);
    $school->notificationSetting()->create([
        'notification_message' => '{estudiante} registró {evento} a las {hora}.',
        'developer_branding_enabled' => true,
        'developer_name' => 'Master BI',
        'developer_message' => 'Tecnología para la educación.',
    ]);
    $admin = User::factory()->create(['role' => 'admin', 'school_id' => $school->id]);

    $this->withSession(schoolAdminSession($admin))
        ->get(route('schools.mail.preview', $school))
        ->assertOk()
        ->assertSee('Estudiante de Prueba registró entrada')
        ->assertSee('Tecnología para la educación.');
});

test('administrator cannot update configuration belonging to another school', function () {
    config()->set('attendance.email_notifications_enabled', true);
    $school = School::query()->create(['code' => 'OWN', 'name' => 'Centro Propio']);
    $otherSchool = School::query()->create(['code' => 'OTHER', 'name' => 'Centro Ajeno']);
    $admin = User::factory()->create(['role' => 'admin', 'school_id' => $school->id]);

    $this->withSession(schoolAdminSession($admin))->put(route('schools.notifications.update', $otherSchool), ['email_enabled' => '1'])->assertForbidden();
    expect($otherSchool->notificationSetting)->toBeNull();
});

test('schedule validation rejects invalid time ranges', function () {
    $school = School::query()->create(['code' => 'VALID', 'name' => 'Centro Validación']);
    $admin = User::factory()->create(['role' => 'admin', 'school_id' => $school->id]);
    $this->withSession(schoolAdminSession($admin))->put(route('schools.settings.update', $school), [
        'attendance_entry_time' => '14:00', 'attendance_exit_time' => '07:00',
        'attendance_late_grace_minutes' => 15,
    ])->assertSessionHasErrors('attendance_exit_time');
});

test('administrator can manage days without classes for their school', function () {
    $this->travelTo('2026-12-01 09:00:00');
    $school = School::query()->create(['code' => 'CALENDAR', 'name' => 'Centro Calendario']);
    $admin = User::factory()->create(['role' => 'admin', 'school_id' => $school->id]);
    $session = schoolAdminSession($admin);

    $this->withSession($session)->post(route('schools.schedule-exceptions.store', $school), [
        'date' => '2026-12-25',
        'is_non_school_day' => '1',
        'reason' => 'Navidad',
    ])->assertRedirect()->assertSessionHas('success', 'El día sin clases fue guardado correctamente.');

    $nonSchoolDay = $school->scheduleExceptions()->firstOrFail();

    expect($nonSchoolDay->is_non_school_day)->toBeTrue()
        ->and($nonSchoolDay->exit_time)->toBeNull()
        ->and($nonSchoolDay->reason)->toBe('Navidad');

    $this->withSession($session)->get(route('dashboard.admin.page', 'settings'))
        ->assertOk()
        ->assertSee('Días sin clases')
        ->assertSee('Navidad');

    $this->withSession($session)->delete(route('schools.schedule-exceptions.destroy', [$school, $nonSchoolDay]))
        ->assertRedirect();

    $this->assertModelMissing($nonSchoolDay);
});

test('special exit still requires an exit time', function () {
    $school = School::query()->create(['code' => 'SPECIAL', 'name' => 'Centro Especial']);
    $admin = User::factory()->create(['role' => 'admin', 'school_id' => $school->id]);

    $this->withSession(schoolAdminSession($admin))->post(route('schools.schedule-exceptions.store', $school), [
        'date' => '2026-12-18',
        'is_non_school_day' => '0',
        'reason' => 'Actividad',
    ])->assertSessionHasErrors('exit_time');
});
