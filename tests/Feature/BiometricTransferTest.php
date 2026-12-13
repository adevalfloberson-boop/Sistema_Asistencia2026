<?php

use App\Models\BiometricDevice;
use App\Models\BiometricEnrollment;
use App\Models\DeviceCommand;
use App\Models\School;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('administrator can queue a controlled fingerprint transfer', function () {
    $school = School::query()->create(['code' => 'TRANSFER', 'name' => 'Escuela Transferencia']);
    $source = BiometricDevice::query()->create([
        'school_id' => $school->id,
        'key' => 'source-reader',
        'name' => 'Lector origen',
        'serial_number' => 'SOURCE-001',
        'connection_mode' => 'adms',
        'is_active' => true,
    ]);
    $target = BiometricDevice::query()->create([
        'school_id' => $school->id,
        'key' => 'target-reader',
        'name' => 'Lector destino',
        'serial_number' => 'TARGET-001',
        'connection_mode' => 'adms',
        'is_active' => true,
    ]);
    $student = Student::query()->create([
        'school_id' => $school->id,
        'matricula' => 'TRANSFER-001',
        'nombre' => 'Ana',
        'apellido' => 'Pérez',
        'curso' => '6to A GAT',
        'id_lector' => '45',
    ]);

    $this->withSession([
        'user' => ['id' => 1, 'username' => 'admin', 'role' => 'superadmin'],
    ])->post(route('devices.transfer-fingerprint'), [
        'student_id' => $student->id,
        'source_device_id' => $source->id,
        'target_device_id' => $target->id,
        'biometric_consent' => '1',
    ])->assertRedirect(route('dashboard.admin.page', 'enrollment'));

    $command = DeviceCommand::query()->sole();
    expect($command->biometric_device_id)->toBe($source->id)
        ->and($command->type)->toBe('query_fingerprints')
        ->and($command->payload)->toMatchArray([
            'user_id' => '45',
            'query_all' => true,
            'transfer_target_device_id' => $target->id,
        ]);

    $this->get('/iclock/getrequest?SN=SOURCE-001')
        ->assertOk()
        ->assertSeeText("C:{$command->id}:DATA QUERY FINGERTMP");
});

test('source response queues an encrypted fingerprint template for the target reader', function () {
    $school = School::query()->create(['code' => 'TRANSFER', 'name' => 'Escuela Transferencia']);
    $source = BiometricDevice::query()->create([
        'school_id' => $school->id,
        'key' => 'source-reader',
        'name' => 'Lector origen',
        'serial_number' => 'SOURCE-001',
        'connection_mode' => 'adms',
        'is_active' => true,
    ]);
    $target = BiometricDevice::query()->create([
        'school_id' => $school->id,
        'key' => 'target-reader',
        'name' => 'Lector destino',
        'serial_number' => 'TARGET-001',
        'connection_mode' => 'adms',
        'is_active' => true,
    ]);
    $student = Student::query()->create([
        'school_id' => $school->id,
        'matricula' => 'TRANSFER-001',
        'nombre' => 'Ana',
        'apellido' => 'Pérez',
        'curso' => '6to A GAT',
        'id_lector' => '45',
    ]);
    $sourceCommand = DeviceCommand::query()->create([
        'biometric_device_id' => $source->id,
        'student_id' => $student->id,
        'type' => 'query_fingerprints',
        'payload' => ['user_id' => '45', 'transfer_target_device_id' => $target->id],
        'status' => 'processing',
        'requested_by' => 'admin',
    ]);

    $payload = "FP PIN=45\tFID=0\tSize=4\tValid=1\tTMP=AQIDBA==\n";
    $this->call('POST', '/iclock/cdata?SN=SOURCE-001&table=OPERLOG', [], [], [], [], $payload)
        ->assertOk()
        ->assertSeeText('OK: 1');

    $sourceCommand->refresh();
    expect($sourceCommand->status)->toBe('completed')
        ->and($sourceCommand->result)->toMatchArray(['transferred_templates' => 1])
        ->and(json_encode($sourceCommand->result))->not->toContain('AQIDBA==');

    $targetCommands = DeviceCommand::query()->where('biometric_device_id', $target->id)->orderBy('id')->get();
    expect($targetCommands)->toHaveCount(2)
        ->and($targetCommands[0]->type)->toBe('sync_user')
        ->and($targetCommands[1]->type)->toBe('sync_fingerprint')
        ->and($targetCommands[1]->payload['template_ciphertext'])->not->toBe('AQIDBA==');

    $this->get('/iclock/getrequest?SN=TARGET-001')
        ->assertOk()
        ->assertSeeText("C:{$targetCommands[0]->id}:DATA UPDATE USERINFO PIN=45\tName=Ana Pérez\tPri=0");
    $this->call('POST', '/iclock/devicecmd?SN=TARGET-001', [], [], [], [], "ID={$targetCommands[0]->id}&Return=0&CMD=DATA")
        ->assertOk();
    $this->get('/iclock/getrequest?SN=TARGET-001')
        ->assertOk()
        ->assertSeeText("C:{$targetCommands[1]->id}:DATA UPDATE FINGERTMP PIN=45\tFID=0\tSize=4\tValid=1\tTMP=AQIDBA==");
    $this->call('POST', '/iclock/devicecmd?SN=TARGET-001', [], [], [], [], "ID={$targetCommands[1]->id}&Return=0&CMD=DATA")
        ->assertOk();

    expect(BiometricEnrollment::query()->sole()->status)->toBe('enrolled');
});
