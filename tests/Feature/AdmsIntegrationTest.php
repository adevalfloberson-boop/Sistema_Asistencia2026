<?php

use App\Models\AdmsEvent;
use App\Models\Attendance;
use App\Models\BiometricDevice;
use App\Models\BiometricEnrollment;
use App\Models\DeviceCommand;
use App\Models\EarlyDepartureAuthorization;
use App\Models\School;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function admsDevice(): array
{
    $school = School::query()->create([
        'code' => 'ADMS001',
        'name' => 'Escuela ADMS',
    ]);

    $device = BiometricDevice::query()->create([
        'school_id' => $school->id,
        'key' => 'entrada-adms',
        'name' => 'Entrada ADMS',
        'serial_number' => 'M2F123456',
        'model' => 'M2F PRO-LR',
        'connection_mode' => 'adms',
        'network' => null,
    ]);

    return [$school, $device];
}

test('registered adms reader can initialize and reports online', function () {
    [, $device] = admsDevice();

    $response = $this->get('/iclock/cdata?SN=M2F123456&options=all');

    $response->assertOk()->assertSeeText('GET OPTION FROM: M2F123456');
    expect($device->fresh()->status)->toBe('connected')
        ->and($device->fresh()->last_seen_at)->not->toBeNull();
});

test('adms reader inventory updates counts from its registration payload', function () {
    [, $device] = admsDevice();
    $payload = 'DeviceName=M2F PRO-LR,FWVersion=1.2.3,Platform=ZMM220,MACAddress=00-17-61-11-18-E3,UserCount=31,FPCount=34,AttLogCount=150,MaxUserCount=3000,MaxFingerCount=6000';

    $this->call('POST', '/iclock/registry?SN=M2F123456', [], [], [], [], $payload)
        ->assertOk();

    expect($device->fresh()->model)->toBe('M2F PRO-LR')
        ->and($device->fresh()->firmware_version)->toBe('1.2.3')
        ->and($device->fresh()->platform)->toBe('ZMM220')
        ->and($device->fresh()->mac_address)->toBe('00:17:61:11:18:e3')
        ->and($device->fresh()->user_count)->toBe(31)
        ->and($device->fresh()->fingerprint_count)->toBe(34)
        ->and($device->fresh()->attendance_count)->toBe(150)
        ->and($device->fresh()->capacity)->toMatchArray(['users' => 3000, 'fingerprints' => 6000]);
});

test('a new adms serial is discovered and waits for school assignment', function () {
    $this->get('/iclock/cdata?SN=UNKNOWN&options=all')
        ->assertOk()
        ->assertSeeText('GET OPTION FROM: UNKNOWN');

    $device = BiometricDevice::query()->where('serial_number', 'UNKNOWN')->firstOrFail();

    expect($device->school_id)->toBeNull()
        ->and($device->is_active)->toBeFalse()
        ->and($device->status)->toBe('pending_assignment')
        ->and($device->last_seen_at)->not->toBeNull();
});

test('adms attendance creates one deduplicated attendance using existing rules', function () {
    [$school, $device] = admsDevice();
    Student::query()->create([
        'school_id' => $school->id,
        'matricula' => 'MAT-001',
        'nombre' => 'Ana',
        'apellido' => 'Pérez',
        'curso' => '1º A',
        'id_lector' => '1001',
    ]);
    $payload = "1001\t2026-08-29 07:30:00\t0\t1\t0\t0\t0\n";

    $this->call('POST', '/iclock/cdata?SN=M2F123456&table=ATTLOG', [], [], [], [], $payload)
        ->assertOk()
        ->assertSeeText('OK: 1');
    $this->call('POST', '/iclock/cdata?SN=M2F123456&table=ATTLOG', [], [], [], [], $payload)
        ->assertOk();

    expect(Attendance::query()->count())->toBe(1)
        ->and(AdmsEvent::query()->count())->toBe(1)
        ->and(Attendance::query()->first()->sync_source)->toBe('adms')
        ->and(Attendance::query()->first()->fecha_hora->format('Y-m-d H:i:s'))->toBe('2026-08-29 07:30:00')
        ->and(Attendance::query()->first()->biometric_device_id)->toBe($device->id);
});

test('adms registers the second punch as exit after the configured minimum time', function () {
    [$school] = admsDevice();
    $student = Student::query()->create([
        'school_id' => $school->id,
        'matricula' => 'MAT-002',
        'nombre' => 'Luis',
        'apellido' => 'Gómez',
        'curso' => '6to B DAAI 2026-2027',
        'numero_lista' => 1,
        'id_lector' => '1002',
    ]);

    $this->travelTo('2026-09-02 07:30:00');
    $this->call('POST', '/iclock/cdata?SN=M2F123456&table=ATTLOG', [], [], [], [], "1002\t2026-09-02 07:30:00\t0\t1\t0\t0\t0\n")
        ->assertOk();
    EarlyDepartureAuthorization::query()->create([
        'school_id' => $school->id,
        'student_id' => $student->id,
        'authorized_for' => today(),
        'authorized_by_name' => 'Dirección',
    ]);
    $this->travel(10)->minutes();
    $this->call('POST', '/iclock/cdata?SN=M2F123456&table=ATTLOG', [], [], [], [], "1002\t2026-09-02 07:40:00\t0\t1\t0\t0\t0\n")
        ->assertOk();
    $this->travelBack();

    expect(Attendance::query()->orderBy('fecha_hora')->pluck('tipo')->all())
        ->toBe(['Entrada', 'Salida'])
        ->and(Attendance::query()->where('is_ignored', true)->count())->toBe(0);
});

test('unknown biometric user remains available for a later retry', function () {
    admsDevice();
    $payload = "9999\t2026-08-29 07:35:00\t0\t1\t0\t0\t0\n";

    $this->call('POST', '/iclock/cdata?SN=M2F123456&table=ATTLOG', [], [], [], [], $payload)
        ->assertOk();

    expect(Attendance::query()->count())->toBe(0)
        ->and(AdmsEvent::query()->first()->processing_status)->toBe('unmatched');
});

test('adms operation log is recorded without exposing a fingerprint template', function () {
    admsDevice();
    $payload = "FP PIN=1001\tFID=2\tTMP=BASE64-SENSITIVE-TEMPLATE\n";

    $this->call('POST', '/iclock/cdata?SN=M2F123456&table=OPERLOG', [], [], [], [], $payload)
        ->assertOk()
        ->assertSeeText('OK: 1');

    $event = AdmsEvent::query()->firstOrFail();

    expect($event->table_name)->toBe('OPERLOG')
        ->and($event->user_id)->toBe('1001')
        ->and($event->raw_payload)->toContain('[BIOMETRIA-OCULTA]')
        ->and($event->raw_payload)->not->toContain('BASE64-SENSITIVE-TEMPLATE');
});

test('adms reader can poll and complete a supported command', function () {
    [, $device] = admsDevice();
    $command = DeviceCommand::query()->create([
        'biometric_device_id' => $device->id,
        'type' => 'sync_time',
        'status' => 'pending',
    ]);

    $this->get('/iclock/getrequest?SN=M2F123456')
        ->assertOk()
        ->assertSeeText("C:{$command->id}:SET OPTIONS DateTime=");

    $this->call('POST', '/iclock/devicecmd?SN=M2F123456', [], [], [], [], "ID={$command->id}&Return=0&CMD=SET OPTIONS")
        ->assertOk();

    expect($command->fresh()->status)->toBe('completed');
});

test('adms reader can receive a clear data command', function () {
    [, $device] = admsDevice();
    $command = DeviceCommand::query()->create([
        'biometric_device_id' => $device->id,
        'type' => 'clear_data',
        'status' => 'pending',
    ]);

    $this->get('/iclock/getrequest?SN=M2F123456')
        ->assertOk()
        ->assertSeeText("C:{$command->id}:CLEAR DATA");

    $this->call('POST', '/iclock/devicecmd?SN=M2F123456', [], [], [], [], "ID={$command->id}&Return=0&CMD=CLEAR DATA")
        ->assertOk();

    expect($command->fresh()->status)->toBe('completed');
});

test('adms reader can receive a command to upload all attendance logs', function () {
    [, $device] = admsDevice();
    $command = DeviceCommand::query()->create([
        'biometric_device_id' => $device->id,
        'type' => 'query_attendance_logs',
        'payload' => [
            'start_time' => '2000-01-01 00:00:00',
            'end_time' => '2026-11-25 14:30:00',
        ],
        'status' => 'pending',
    ]);

    $this->get('/iclock/getrequest?SN=M2F123456')
        ->assertOk()
        ->assertSeeText("C:{$command->id}:DATA QUERY ATTLOG");

    $this->call('POST', '/iclock/devicecmd?SN=M2F123456', [], [], [], [], "ID={$command->id}&Return=0&CMD=DATA")
        ->assertOk();

    expect($command->fresh()->status)->toBe('completed');
});

test('adms reader is automatically asked for attendance logs once per recovery interval', function () {
    [, $device] = admsDevice();
    config(['attendance.adms_recovery_interval_seconds' => 60]);

    $this->get('/iclock/getrequest?SN=M2F123456')
        ->assertOk()
        ->assertSeeText('DATA QUERY ATTLOG');

    $firstCommand = DeviceCommand::query()
        ->where('biometric_device_id', $device->id)
        ->where('type', 'query_attendance_logs')
        ->sole();

    expect($firstCommand->requested_by)->toBe('automatic-recovery');

    $this->call('POST', '/iclock/devicecmd?SN=M2F123456', [], [], [], [], "ID={$firstCommand->id}&Return=0&CMD=DATA")
        ->assertOk();

    $this->get('/iclock/getrequest?SN=M2F123456')
        ->assertOk()
        ->assertSeeText('OK');

    expect(DeviceCommand::query()->where('type', 'query_attendance_logs')->count())->toBe(1);

    $this->travel(61)->seconds();

    $this->get('/iclock/getrequest?SN=M2F123456')
        ->assertOk()
        ->assertSeeText('DATA QUERY ATTLOG');

    expect(DeviceCommand::query()->where('type', 'query_attendance_logs')->count())->toBe(2);

    $this->travelBack();
});

test('adms reader can return its user list for a query command', function () {
    [, $device] = admsDevice();
    $command = DeviceCommand::query()->create([
        'biometric_device_id' => $device->id,
        'type' => 'query_users',
        'status' => 'pending',
    ]);

    $this->get('/iclock/getrequest?SN=M2F123456')
        ->assertOk()
        ->assertSeeText("C:{$command->id}:DATA QUERY USERINFO");

    $this->call('POST', '/iclock/devicecmd?SN=M2F123456', [], [], [], [], "ID={$command->id}&Return=0&CMD=DATA")
        ->assertOk();

    expect($command->fresh()->status)->toBe('processing');

    $payload = "USER PIN=1\tName=Ana Pérez\tPri=0\nUSER PIN=2\tName=Luis Gómez\tPri=0\n";
    $this->call('POST', '/iclock/cdata?SN=M2F123456&table=OPERLOG', [], [], [], [], $payload)
        ->assertOk()
        ->assertSeeText('OK: 2');

    expect($command->fresh()->status)->toBe('completed')
        ->and($command->fresh()->result)->toMatchArray([
            'table' => 'OPERLOG',
            'payload' => $payload,
            'user_ids' => ['1', '2'],
        ])
        ->and($device->fresh()->user_count)->toBe(2);

    $secondPayload = "USER PIN=3\tName=María López\tPri=0\n";
    $this->call('POST', '/iclock/cdata?SN=M2F123456&table=OPERLOG', [], [], [], [], $secondPayload)
        ->assertOk()
        ->assertSeeText('OK: 1');

    expect($command->fresh()->result)->toMatchArray([
        'table' => 'OPERLOG',
        'payload' => $payload.$secondPayload,
        'user_ids' => ['1', '2', '3'],
    ])->and($device->fresh()->user_count)->toBe(3);

    $this->call('POST', '/iclock/devicecmd?SN=M2F123456', [], [], [], [], "ID={$command->id}&Return=0&CMD=DATA")
        ->assertOk();

    expect($command->fresh()->result)->toMatchArray([
        'table' => 'OPERLOG',
        'payload' => $payload.$secondPayload,
        'user_ids' => ['1', '2', '3'],
    ]);
});

test('adms reader can return its fingerprint templates for a query command', function () {
    [, $device] = admsDevice();
    $command = DeviceCommand::query()->create([
        'biometric_device_id' => $device->id,
        'type' => 'query_fingerprints',
        'payload' => ['user_id' => '2', 'finger_index' => 0],
        'status' => 'pending',
    ]);

    $this->get('/iclock/getrequest?SN=M2F123456')
        ->assertOk()
        ->assertSeeText("C:{$command->id}:DATA QUERY FINGERTMP PIN=2\tFID=0");

    $this->call('POST', '/iclock/devicecmd?SN=M2F123456', [], [], [], [], "ID={$command->id}&Return=0&CMD=DATA")
        ->assertOk();

    $payload = "FP PIN=1\tFID=0\tSize=8\tValid=1\tTMP=AQIDBA==\n";
    $this->call('POST', '/iclock/cdata?SN=M2F123456&table=OPERLOG', [], [], [], [], $payload)
        ->assertOk()
        ->assertSeeText('OK: 1');

    expect($command->fresh()->status)->toBe('completed')
        ->and($command->fresh()->result)->toMatchArray([
            'table' => 'OPERLOG',
            'payload' => $payload,
        ]);
});

test('adms reader can receive one user record for synchronization', function () {
    [, $device] = admsDevice();
    $command = DeviceCommand::query()->create([
        'biometric_device_id' => $device->id,
        'type' => 'sync_user',
        'payload' => [
            'user_id' => '2',
            'name' => 'Usuario Prueba',
            'privilege' => 0,
        ],
        'status' => 'pending',
    ]);

    $this->get('/iclock/getrequest?SN=M2F123456')
        ->assertOk()
        ->assertSeeText("C:{$command->id}:DATA UPDATE USERINFO PIN=2\tName=Usuario Prueba\tPri=0");

    $this->call('POST', '/iclock/devicecmd?SN=M2F123456', [], [], [], [], "ID={$command->id}&Return=0&CMD=DATA")
        ->assertOk();

    expect($command->fresh()->status)->toBe('completed');
});

test('adms reader can delete one user and clear its local enrollment record', function () {
    [$school, $device] = admsDevice();
    $student = Student::query()->create([
        'school_id' => $school->id,
        'matricula' => 'DELETE-USER-124',
        'nombre' => 'Usuario',
        'apellido' => 'Trasladado',
        'curso' => '6to A CPA',
        'id_lector' => '124',
    ]);
    $command = DeviceCommand::query()->create([
        'biometric_device_id' => $device->id,
        'student_id' => $student->id,
        'type' => 'delete_user',
        'payload' => ['user_id' => '124'],
        'status' => 'pending',
    ]);
    $device->update(['user_count' => 31]);
    BiometricEnrollment::query()->create([
        'biometric_device_id' => $device->id,
        'student_id' => $student->id,
        'device_command_id' => $command->id,
        'user_id' => '124',
        'finger_index' => 0,
        'status' => 'enrolled',
    ]);

    $this->get('/iclock/getrequest?SN=M2F123456')
        ->assertOk()
        ->assertSeeText("C:{$command->id}:DATA DELETE USERINFO PIN=124");

    $this->call('POST', '/iclock/devicecmd?SN=M2F123456', [], [], [], [], "ID={$command->id}&Return=0&CMD=DATA")
        ->assertOk();

    expect($command->fresh()->status)->toBe('completed')
        ->and($device->fresh()->user_count)->toBe(30)
        ->and(BiometricEnrollment::query()->where('student_id', $student->id)->exists())->toBeFalse();

    $this->call('POST', '/iclock/devicecmd?SN=M2F123456', [], [], [], [], "ID={$command->id}&Return=0&CMD=DATA")
        ->assertOk();

    expect($device->fresh()->user_count)->toBe(30);
});

test('adms reader can return a face photo without storing binary data directly in json', function () {
    [, $device] = admsDevice();
    $command = DeviceCommand::query()->create([
        'biometric_device_id' => $device->id,
        'type' => 'query_face_photo',
        'payload' => ['user_id' => '2'],
        'status' => 'pending',
    ]);

    $this->get('/iclock/getrequest?SN=M2F123456')
        ->assertOk()
        ->assertSeeText("C:{$command->id}:DATA QUERY USERPIC PIN=2");

    $this->call('POST', '/iclock/devicecmd?SN=M2F123456', [], [], [], [], "ID={$command->id}&Return=0&CMD=DATA")
        ->assertOk();

    $payload = "BIOPHOTO PIN=2\tType=9\tSize=4\tContent=/9j/\n";
    $this->call('POST', '/iclock/cdata?SN=M2F123456&table=OPERLOG', [], [], [], ['CONTENT_TYPE' => 'text/plain'], $payload)
        ->assertOk()
        ->assertSeeText('OK: 1');

    expect($command->fresh()->status)->toBe('completed')
        ->and($command->fresh()->result)->toMatchArray([
            'table' => 'OPERLOG',
            'content_type' => 'text/plain',
            'payload_base64' => base64_encode($payload),
        ]);
});

test('adms reader can receive and complete a remote fingerprint enrollment', function () {
    [$school, $device] = admsDevice();
    $student = Student::query()->create([
        'school_id' => $school->id,
        'matricula' => 'MAT-ENROLL-001',
        'nombre' => 'María',
        'apellido' => 'Santos',
        'curso' => '2º A',
        'id_lector' => '2001',
    ]);
    $command = DeviceCommand::query()->create([
        'biometric_device_id' => $device->id,
        'student_id' => $student->id,
        'type' => 'enroll',
        'payload' => [
            'user_id' => '2001',
            'finger_index' => 2,
        ],
        'status' => 'pending',
    ]);
    $enrollment = BiometricEnrollment::query()->create([
        'biometric_device_id' => $device->id,
        'student_id' => $student->id,
        'device_command_id' => $command->id,
        'user_id' => '2001',
        'finger_index' => 2,
        'status' => 'pending',
    ]);

    $this->get('/iclock/getrequest?SN=M2F123456')
        ->assertOk()
        ->assertSeeText("C:{$command->id}:ENROLL_FP PIN=2001\tFID=2\tRETRY=3\tOVERWRITE=1");

    $this->call('POST', '/iclock/devicecmd?SN=M2F123456', [], [], [], [], "ID={$command->id}&Return=0&CMD=ENROLL_FP")
        ->assertOk();

    expect($command->fresh()->status)->toBe('completed')
        ->and($enrollment->fresh()->status)->toBe('enrolled')
        ->and($enrollment->fresh()->enrolled_at)->not->toBeNull();
});

test('adms reader reports a failed remote fingerprint enrollment', function () {
    [$school, $device] = admsDevice();
    $student = Student::query()->create([
        'school_id' => $school->id,
        'matricula' => 'MAT-ENROLL-002',
        'nombre' => 'José',
        'apellido' => 'López',
        'curso' => '2º B',
        'id_lector' => '2002',
    ]);
    $command = DeviceCommand::query()->create([
        'biometric_device_id' => $device->id,
        'student_id' => $student->id,
        'type' => 'enroll',
        'payload' => ['user_id' => '2002', 'finger_index' => 1],
        'status' => 'processing',
    ]);
    $enrollment = BiometricEnrollment::query()->create([
        'biometric_device_id' => $device->id,
        'student_id' => $student->id,
        'device_command_id' => $command->id,
        'user_id' => '2002',
        'finger_index' => 1,
        'status' => 'pending',
    ]);

    $this->call('POST', '/iclock/devicecmd?SN=M2F123456', [], [], [], [], "ID={$command->id}&Return=-1&CMD=ENROLL_FP")
        ->assertOk();

    expect($command->fresh()->status)->toBe('failed')
        ->and($enrollment->fresh()->status)->toBe('failed')
        ->and($enrollment->fresh()->error)->toContain('código -1');
});

test('adms reader can activate its camera and complete remote face enrollment', function () {
    [$school, $device] = admsDevice();
    $student = Student::query()->create([
        'school_id' => $school->id,
        'matricula' => 'MAT-FACE-CAPTURE-001',
        'nombre' => 'Mario',
        'apellido' => 'Reyes',
        'curso' => '3º A',
        'id_lector' => '603',
        'face_sync_status' => 'pending',
        'face_consent_at' => now(),
    ]);
    $command = DeviceCommand::query()->create([
        'biometric_device_id' => $device->id,
        'student_id' => $student->id,
        'type' => 'enroll_face',
        'payload' => ['user_id' => '603', 'biometric_type' => 9, 'instance' => 0],
        'status' => 'pending',
    ]);

    $this->get('/iclock/getrequest?SN=M2F123456')
        ->assertOk()
        ->assertSeeText("C:{$command->id}:ENROLL_BIO TYPE=9\tNO=0\tPIN=603\tRETRY=3\tOVERWRITE=1\tMODE=1");

    $this->call('POST', '/iclock/devicecmd?SN=M2F123456', [], [], [], [], "ID={$command->id}&Return=0&CMD=ENROLL_BIO")
        ->assertOk();

    expect($command->fresh()->status)->toBe('completed')
        ->and($student->fresh()->face_sync_status)->toBe('synced')
        ->and($student->fresh()->face_synced_at)->not->toBeNull();
});

test('adms reader receives a visible face comparison photo and confirms synchronization', function () {
    Storage::fake('local');
    [$school, $device] = admsDevice();
    Storage::disk('local')->put('biometrics/faces/test.jpg', 'jpeg-content');
    $student = Student::query()->create([
        'school_id' => $school->id,
        'matricula' => 'MAT-FACE-001',
        'nombre' => 'Luz',
        'apellido' => 'Díaz',
        'curso' => '3º A',
        'id_lector' => '44',
        'face_photo_path' => 'biometrics/faces/test.jpg',
        'face_sync_status' => 'pending',
        'face_consent_at' => now(),
    ]);
    $command = DeviceCommand::query()->create([
        'biometric_device_id' => $device->id,
        'student_id' => $student->id,
        'type' => 'sync_face',
        'payload' => ['user_id' => '44', 'photo_path' => 'biometrics/faces/test.jpg'],
        'status' => 'pending',
    ]);
    $encoded = base64_encode('jpeg-content');

    $this->get('/iclock/getrequest?SN=M2F123456')
        ->assertOk()
        ->assertSeeText("C:{$command->id}:DATA UPDATE biophoto PIN=44\tType=9\tSize=".strlen($encoded)."\tContent={$encoded}\tFormat=0\tPostBackTmpFlag=1");
    $this->call('POST', '/iclock/devicecmd?SN=M2F123456', [], [], [], [], "ID={$command->id}&Return=0&CMD=DATA")
        ->assertOk();

    expect($student->fresh()->face_sync_status)->toBe('synced')
        ->and($student->fresh()->face_synced_at)->not->toBeNull();
});
