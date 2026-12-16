<?php

use App\Models\BiometricDevice;
use App\Models\BiometricEnrollment;
use App\Models\DeviceCommand;
use App\Models\School;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function administratorSession(): array
{
    return [
        'user' => [
            'id' => 1,
            'username' => 'admin',
            'role' => 'superadmin',
            'institution_code' => 'INST001',
        ],
    ];
}

test('administrator can add a biometric device using its name and mac address', function () {
    $school = School::query()->create([
        'code' => 'INST001',
        'name' => 'Escuela Primaria Central',
    ]);

    $response = $this->withSession(administratorSession())->post(route('devices.store'), [
        'school_id' => $school->id,
        'name' => 'Entrada principal',
        'mac_address' => '00:17:61:11:18:e3',
        'model' => 'UA760',
        'location' => 'Recepción',
        'connection_mode' => 'sdk',
        'network' => '192.168.100',
        'ip_address' => '',
        'port' => 4370,
    ]);

    $response->assertRedirect(route('dashboard.admin.page', 'devices'));
    $this->assertDatabaseHas('biometric_devices', [
        'school_id' => $school->id,
        'name' => 'Entrada principal',
        'mac_address' => '00:17:61:11:18:e3',
        'model' => 'UA760',
    ]);
    $this->assertDatabaseHas('device_commands', [
        'type' => 'inspect',
        'status' => 'pending',
    ]);
});

test('administrator can add an adms device using its serial number without local network data', function () {
    $school = School::query()->create([
        'code' => 'INST001',
        'name' => 'Escuela Primaria Central',
    ]);

    $response = $this->withSession(administratorSession())->post(route('devices.store'), [
        'school_id' => $school->id,
        'name' => 'Entrada ADMS',
        'serial_number' => 'M2F123456',
        'model' => 'M2F PRO-LR',
        'location' => 'Recepción',
        'connection_mode' => 'adms',
        'port' => 4370,
    ]);

    $response->assertRedirect(route('dashboard.admin.page', 'devices'));
    $this->assertDatabaseHas('biometric_devices', [
        'school_id' => $school->id,
        'serial_number' => 'M2F123456',
        'connection_mode' => 'adms',
        'mac_address' => null,
    ]);
});

test('administrator can request all attendance logs from an adms device', function () {
    $school = School::query()->create(['code' => 'PULL001', 'name' => 'Escuela Historial']);
    $device = BiometricDevice::query()->create([
        'school_id' => $school->id,
        'key' => 'lector-historial',
        'name' => 'Lector Historial',
        'serial_number' => 'PULL-001',
        'connection_mode' => 'adms',
    ]);

    $this->withSession(administratorSession())
        ->post(route('devices.pull-attendance-logs', $device))
        ->assertRedirect();

    $this->assertDatabaseHas('device_commands', [
        'biometric_device_id' => $device->id,
        'type' => 'query_attendance_logs',
        'status' => 'pending',
    ]);
});

test('administrator can queue a confirmed batch of user deletions for an online adms device', function () {
    $school = School::query()->create(['code' => 'BULK001', 'name' => 'Escuela de traslado']);
    $device = BiometricDevice::query()->create([
        'school_id' => $school->id,
        'key' => 'lector-origen',
        'name' => 'Lector origen',
        'serial_number' => 'BULK-DELETE-001',
        'connection_mode' => 'adms',
        'is_active' => true,
        'last_seen_at' => now(),
    ]);
    $student = Student::query()->create([
        'school_id' => $school->id,
        'matricula' => 'BULK-STUDENT-124',
        'nombre' => 'Estudiante',
        'apellido' => 'Trasladado',
        'curso' => '6to A CPA',
        'id_lector' => '124',
    ]);

    $this->withSession(administratorSession())
        ->post(route('devices.delete-users', $device), [
            'user_ids' => '124-125, 144-145',
            'confirmation' => 'ELIMINAR 4',
        ])
        ->assertRedirect()
        ->assertSessionHas('success', 'Se enviaron 4 eliminaciones a Lector origen. El inventario se actualizará al terminar.');

    $commands = DeviceCommand::query()->orderBy('id')->get();
    expect($commands)->toHaveCount(6)
        ->and($commands->take(4)->pluck('type')->all())->toBe(['delete_user', 'delete_user', 'delete_user', 'delete_user'])
        ->and($commands->take(4)->pluck('payload')->pluck('user_id')->all())->toBe(['124', '125', '144', '145'])
        ->and($commands[0]->student_id)->toBe($student->id)
        ->and($commands[4]->type)->toBe('inspect')
        ->and($commands[5]->type)->toBe('query_users');
});

test('consulting an adms reader also queues an exact user inventory query', function () {
    $school = School::query()->create(['code' => 'INVENTORY001', 'name' => 'Escuela de inventario']);
    $device = BiometricDevice::query()->create([
        'school_id' => $school->id,
        'key' => 'lector-inventario',
        'name' => 'Lector inventario',
        'serial_number' => 'INVENTORY-001',
        'connection_mode' => 'adms',
    ]);

    $this->withSession(administratorSession())
        ->post(route('devices.inspect', $device))
        ->assertRedirect()
        ->assertSessionHas('success', 'Consulta de inventario enviada a Lector inventario. Se actualizará al responder.');

    expect($device->commands()->orderBy('id')->pluck('type')->all())
        ->toBe(['inspect', 'query_users']);
});

test('batch user deletion requires the exact calculated confirmation', function () {
    $school = School::query()->create(['code' => 'SAFE001', 'name' => 'Escuela protegida']);
    $device = BiometricDevice::query()->create([
        'school_id' => $school->id,
        'key' => 'lector-protegido',
        'name' => 'Lector protegido',
        'serial_number' => 'SAFE-DELETE-001',
        'connection_mode' => 'adms',
        'is_active' => true,
        'last_seen_at' => now(),
    ]);

    $this->withSession(administratorSession())
        ->from(route('dashboard.admin.page', 'devices'))
        ->post(route('devices.delete-users', $device), [
            'user_ids' => '124-142, 144-191',
            'confirmation' => 'ELIMINAR',
        ])
        ->assertRedirect(route('dashboard.admin.page', 'devices'))
        ->assertSessionHasErrors('confirmation');

    expect(DeviceCommand::query()->count())->toBe(0);
});

test('administrator can delete a biometric device', function () {
    $school = School::query()->create([
        'code' => 'DELETE001',
        'name' => 'Escuela de eliminación',
    ]);
    $device = BiometricDevice::query()->create([
        'school_id' => $school->id,
        'key' => 'lector-de-prueba',
        'name' => 'Lector de Prueba',
        'serial_number' => 'BETA-DEMO',
        'connection_mode' => 'adms',
    ]);

    $this->withSession(administratorSession())
        ->delete(route('devices.destroy', $device))
        ->assertRedirect(route('dashboard.admin.page', 'devices'));

    $this->assertModelMissing($device);
});

test('administrator can create the reader user before queuing fingerprint enrollment', function () {
    $school = School::query()->create([
        'code' => 'INST001',
        'name' => 'Escuela Primaria Central',
    ]);
    $device = BiometricDevice::query()->create([
        'school_id' => $school->id,
        'key' => 'entrada-principal',
        'name' => 'Entrada principal',
        'mac_address' => '00:17:61:11:18:e3',
        'network' => '192.168.100',
    ]);
    $student = Student::query()->create([
        'school_id' => $school->id,
        'matricula' => 'MAT-001',
        'nombre' => 'Ana',
        'apellido' => 'Pérez',
        'curso' => '1º A',
        'id_lector' => '1001',
    ]);

    $response = $this->withSession(administratorSession())->post(route('devices.enroll'), [
        'student_id' => $student->id,
        'biometric_device_id' => $device->id,
        'finger_index' => 1,
    ]);

    $response->assertRedirect(route('dashboard.admin.page', 'enrollment'));
    $commands = DeviceCommand::query()->orderBy('id')->get();

    expect($commands)->toHaveCount(2)
        ->and($commands[0]->type)->toBe('sync_user')
        ->and($commands[0]->payload)->toMatchArray([
            'user_id' => '1001',
            'name' => 'Ana Pérez',
            'privilege' => 0,
        ])
        ->and($commands[1]->type)->toBe('enroll')
        ->and($commands[1]->payload)->toMatchArray([
            'user_id' => '1001',
            'finger_index' => 1,
        ])
        ->and($commands[1]->status)->toBe('pending');
    expect(BiometricEnrollment::query()->where([
        'student_id' => $student->id,
        'biometric_device_id' => $device->id,
        'finger_index' => 1,
        'status' => 'pending',
    ])->exists())->toBeTrue();
});

test('administrator can privately store and queue a visible face photo', function () {
    Storage::fake('local');
    $school = School::query()->create(['code' => 'FACE001', 'name' => 'Escuela Facial']);
    $device = BiometricDevice::query()->create([
        'school_id' => $school->id,
        'key' => 'face-reader',
        'name' => 'Lector facial',
        'serial_number' => 'FACE-001',
        'connection_mode' => 'adms',
        'is_active' => true,
    ]);
    $student = Student::query()->create([
        'school_id' => $school->id,
        'matricula' => 'FACE-STUDENT-001',
        'nombre' => 'Rosa',
        'apellido' => 'Pérez',
        'curso' => '1º A',
        'id_lector' => '33',
    ]);

    $this->withSession(administratorSession())->post(route('devices.enroll-face'), [
        'student_id' => $student->id,
        'biometric_device_id' => $device->id,
        'face_photo' => UploadedFile::fake()->image('face.jpg', 480, 640),
        'biometric_consent' => '1',
    ])->assertRedirect(route('dashboard.admin.page', 'enrollment'));

    $student->refresh();
    expect($student->face_sync_status)->toBe('pending')
        ->and($student->face_consent_at)->not->toBeNull();
    Storage::disk('local')->assertExists($student->face_photo_path);
    $this->assertDatabaseHas('device_commands', [
        'biometric_device_id' => $device->id,
        'student_id' => $student->id,
        'type' => 'sync_face',
        'status' => 'pending',
    ]);
});

test('administrator can create the reader user before requesting face capture', function () {
    $school = School::query()->create(['code' => 'CAPTURE001', 'name' => 'Escuela Captura Facial']);
    $device = BiometricDevice::query()->create([
        'school_id' => $school->id,
        'key' => 'face-capture-reader',
        'name' => 'Lector facial',
        'serial_number' => 'FACE-CAPTURE-001',
        'connection_mode' => 'adms',
        'is_active' => true,
    ]);
    $student = Student::query()->create([
        'school_id' => $school->id,
        'matricula' => 'FACE-CAPTURE-STUDENT-001',
        'nombre' => 'Mario',
        'apellido' => 'Reyes',
        'curso' => '3º A',
        'id_lector' => '603',
    ]);

    $this->withSession(administratorSession())->post(route('devices.capture-face'), [
        'student_id' => $student->id,
        'biometric_device_id' => $device->id,
        'biometric_consent' => '1',
    ])->assertRedirect(route('dashboard.admin.page', 'enrollment'));

    $commands = DeviceCommand::query()->orderBy('id')->get();
    expect($commands)->toHaveCount(2)
        ->and($commands[0]->type)->toBe('sync_user')
        ->and($commands[0]->payload['user_id'])->toBe('603')
        ->and($commands[1]->type)->toBe('enroll_face')
        ->and($commands[1]->payload)->toMatchArray([
            'user_id' => '603',
            'biometric_type' => 9,
            'instance' => 0,
        ])
        ->and($student->fresh()->face_sync_status)->toBe('pending')
        ->and($student->fresh()->face_consent_at)->not->toBeNull();
});

test('non administrator cannot change biometric devices', function () {
    $school = School::query()->create([
        'code' => 'INST001',
        'name' => 'Escuela Primaria Central',
    ]);

    $this->withSession(['user' => ['id' => 2, 'username' => 'docente', 'role' => 'teacher']])
        ->post(route('devices.store'), [
            'school_id' => $school->id,
            'name' => 'Entrada principal',
            'mac_address' => '00:17:61:11:18:e3',
            'connection_mode' => 'sdk',
            'network' => '192.168.100',
            'port' => 4370,
        ])
        ->assertForbidden();
});

test('administrator can read lightweight device connection statuses', function () {
    $school = School::query()->create([
        'code' => 'STATUS001',
        'name' => 'Escuela de estado',
    ]);
    $device = BiometricDevice::query()->create([
        'school_id' => $school->id,
        'key' => 'estado-adms',
        'name' => 'Lector ADMS',
        'serial_number' => 'STATUS-ADMS-001',
        'connection_mode' => 'adms',
        'last_seen_at' => now(),
    ]);

    $this->withSession(administratorSession())
        ->getJson(route('devices.statuses'))
        ->assertOk()
        ->assertJsonPath('summary.online', 1)
        ->assertJsonPath('devices.0.id', $device->id)
        ->assertJsonPath('devices.0.status', 'online');
});

test('device console renders monitoring controls without changing real statuses', function () {
    $school = School::query()->create([
        'code' => 'CONSOLE001',
        'name' => 'Colegio de Consola',
    ]);
    BiometricDevice::query()->create([
        'school_id' => $school->id,
        'key' => 'lector-sin-comunicacion',
        'name' => 'Entrada secundaria',
        'serial_number' => 'OFFLINE-001',
        'connection_mode' => 'adms',
        'last_seen_at' => now()->subHour(),
    ]);

    $this->withSession(administratorSession())
        ->get(route('dashboard.admin.page', 'devices'))
        ->assertOk()
        ->assertSee('Lectores')
        ->assertSee('Monitorea la conectividad')
        ->assertSee('Total de lectores')
        ->assertSee('PIN únicos')
        ->assertSee('data-device-search', escape: false)
        ->assertSee('add-device-dialog')
        ->assertSee('Eliminar usuarios')
        ->assertSee(route('devices.delete-users', BiometricDevice::query()->first()), escape: false)
        ->assertSee('Colegio de Consola')
        ->assertSee('Sin comunicación')
        ->assertDontSee('Red global de lectores');
});

test('school administrator device console does not offer an all schools filter', function () {
    $school = School::query()->create([
        'code' => 'SANPATRICIO',
        'name' => 'Colegio Bilingüe San Patricio',
        'short_name' => 'San Patricio',
    ]);

    $this->withSession(['user' => [
        'id' => 2,
        'username' => 'director',
        'role' => 'admin',
        'school_id' => $school->id,
        'institution_code' => $school->code,
    ]])->get(route('dashboard.admin.page', 'devices'))
        ->assertOk()
        ->assertSee('San Patricio')
        ->assertDontSee('Todas las escuelas');
});

test('device console distinguishes unique pins from physical reader copies', function () {
    $school = School::query()->create([
        'code' => 'INVENTORY001',
        'name' => 'Escuela de inventario',
    ]);
    $firstDevice = BiometricDevice::query()->create([
        'school_id' => $school->id,
        'key' => 'inventory-one',
        'name' => 'Lector uno',
        'serial_number' => 'INVENTORY-001',
        'connection_mode' => 'adms',
        'user_count' => 3,
    ]);
    $secondDevice = BiometricDevice::query()->create([
        'school_id' => $school->id,
        'key' => 'inventory-two',
        'name' => 'Lector dos',
        'serial_number' => 'INVENTORY-002',
        'connection_mode' => 'adms',
        'user_count' => 3,
    ]);

    $firstDevice->commands()->create([
        'type' => 'query_users',
        'status' => 'completed',
        'result' => ['user_ids' => ['1', '2', '3']],
    ]);
    $secondDevice->commands()->create([
        'type' => 'query_users',
        'status' => 'completed',
        'result' => ['user_ids' => ['1', '3', '4']],
    ]);

    $this->withSession(administratorSession())
        ->get(route('dashboard.admin.page', 'devices'))
        ->assertOk()
        ->assertSee('PIN únicos')
        ->assertSee('6 registros físicos · 2 copias repetidas');
});
