<?php

namespace App\Http\Controllers;

use App\Models\AdmsEvent;
use App\Models\BiometricDevice;
use App\Models\BiometricEnrollment;
use App\Models\DeviceCommand;
use App\Services\AdmsAttendanceProcessor;
use App\Services\AdmsPayloadParser;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class AdmsController extends Controller
{
    public function cdata(
        Request $request,
        AdmsPayloadParser $parser,
        AdmsAttendanceProcessor $processor,
    ): Response {
        $device = $this->device($request);
        $this->markOnline($device, $request);
        $this->captureDeviceInfo($device, $request);

        if ($request->isMethod('get')) {
            $processor->retryUnmatched($device);

            return $this->plain(implode("\n", [
                "GET OPTION FROM: {$device->serial_number}",
                'ATTLOGStamp=0',
                'OPERLOGStamp=0',
                'ATTPHOTOStamp=0',
                'ErrorDelay=60',
                'Delay=30',
                'TransTimes=00:00',
                'TransInterval=1',
                'TransFlag=1111000000',
                'Realtime=1',
                'Encrypt=0',
            ]));
        }

        $table = strtoupper((string) $request->query('table', 'ATTLOG'));
        $payload = $request->getContent();
        $processed = 0;

        if ($table === 'ATTLOG') {
            foreach ($parser->attendanceLines($payload) as $event) {
                $processor->process($device, $event);
                $processed++;
            }
        } elseif ($table === 'OPERLOG') {
            foreach ($parser->operationLines($payload) as $event) {
                AdmsEvent::query()->firstOrCreate(
                    ['device_event_key' => hash('sha256', "operlog|{$device->id}|{$event['raw_payload']}")],
                    [
                        'biometric_device_id' => $device->id,
                        'table_name' => 'OPERLOG',
                        'user_id' => $event['user_id'],
                        'processing_status' => 'received',
                        'raw_payload' => $event['safe_payload'],
                    ],
                );
                $processed++;
            }

            $commandType = match (true) {
                str_starts_with(ltrim($payload), 'USER ') => 'query_users',
                str_starts_with(ltrim($payload), 'FP ') => 'query_fingerprints',
                str_starts_with(strtolower(ltrim($payload)), 'biophoto ') => 'query_face_photo',
                default => 'query_fingerprints',
            };

            $commandQuery = $device->commands()->where('type', $commandType);

            if ($commandType === 'query_users') {
                $commandQuery->where(function ($query): void {
                    $query->where('status', 'processing')
                        ->orWhere(function ($query): void {
                            $query->where('status', 'completed')
                                ->where('completed_at', '>=', now()->subMinutes(5));
                        });
                });
            } else {
                $commandQuery->where('status', 'processing');
            }

            $command = $commandQuery->latest('id')->first();

            if ($command !== null) {
                if ($command->type === 'query_fingerprints' && data_get($command->payload, 'transfer_target_device_id') !== null) {
                    try {
                        $transferredTemplates = $this->queueFingerprintTransfer($command, $payload);
                        $command->update([
                            'status' => 'completed',
                            'result' => [
                                'table' => $table,
                                'transferred_templates' => $transferredTemplates,
                                'target_device_id' => (int) data_get($command->payload, 'transfer_target_device_id'),
                            ],
                            'completed_at' => now(),
                        ]);
                    } catch (RuntimeException $exception) {
                        $command->update([
                            'status' => 'failed',
                            'result' => ['table' => $table],
                            'error' => $exception->getMessage(),
                            'completed_at' => now(),
                        ]);
                    }
                } elseif ($command->type === 'query_users') {
                    preg_match_all('/^USER\s+PIN=(\d+)/mi', $payload, $matches);
                    $userIds = array_values(array_unique([
                        ...data_get($command->result, 'user_ids', []),
                        ...($matches[1] ?? []),
                    ]));
                    $previousPayload = data_get($command->result, 'user_ids') === null
                        ? ''
                        : (string) data_get($command->result, 'payload', '');

                    $command->update([
                        'status' => 'completed',
                        'result' => [
                            'table' => $table,
                            'payload' => $previousPayload.$payload,
                            'user_ids' => $userIds,
                        ],
                        'completed_at' => now(),
                    ]);

                    $device->update(['user_count' => count($userIds)]);
                } else {
                    $command->update([
                        'status' => 'completed',
                        'result' => $command->type === 'query_face_photo'
                            ? [
                                'table' => $table,
                                'content_type' => $request->header('Content-Type'),
                                'payload_base64' => base64_encode($payload),
                            ]
                            : [
                                'table' => $table,
                                'payload' => $payload,
                            ],
                        'completed_at' => now(),
                    ]);
                }

                $processed = count(array_filter(preg_split('/\r\n|\r|\n/', trim($payload)) ?: []));
            }
        } elseif ($table !== 'OPTIONS') {
            $command = $device->commands()
                ->where('type', 'query_face_photo')
                ->where('status', 'processing')
                ->latest('id')
                ->first();

            if ($command !== null && $payload !== '') {
                $command->update([
                    'status' => 'completed',
                    'result' => [
                        'table' => $table,
                        'content_type' => $request->header('Content-Type'),
                        'payload_base64' => base64_encode($payload),
                    ],
                    'completed_at' => now(),
                ]);

                $processed = 1;
            }
        }

        return $this->plain("OK: {$processed}");
    }

    public function registry(Request $request): Response
    {
        $device = $this->device($request);
        $this->markOnline($device, $request);
        $this->captureDeviceInfo($device, $request);

        return $this->plain('OK');
    }

    public function getRequest(Request $request, AdmsAttendanceProcessor $processor): Response
    {
        $device = $this->device($request);
        $this->markOnline($device, $request);
        $processor->retryUnmatched($device);
        $this->queueAutomaticAttendanceRecovery($device);

        $command = DB::transaction(function () use ($device): ?DeviceCommand {
            $command = $device->commands()
                ->where('status', 'pending')
                ->oldest('id')
                ->lockForUpdate()
                ->first();

            $command?->update([
                'status' => 'processing',
                'started_at' => now(),
            ]);

            return $command;
        });

        if ($command === null) {
            return $this->plain('OK');
        }

        $instruction = match ($command->type) {
            'inspect' => 'INFO',
            'clear_data' => 'CLEAR DATA',
            'sync_time' => 'SET OPTIONS DateTime='.now()->format('Y-m-d H:i:s'),
            'enroll' => $this->fingerprintEnrollmentInstruction($command),
            'enroll_face' => $this->faceEnrollmentInstruction($command),
            'sync_face' => $this->facePhotoInstruction($command),
            'sync_fingerprint' => $this->fingerprintSyncInstruction($command),
            'sync_user' => $this->userSyncInstruction($command),
            'delete_user' => $this->userDeleteInstruction($command),
            'query_users' => 'DATA QUERY USERINFO',
            'query_fingerprints' => $this->fingerprintQueryInstruction($command),
            'query_attendance_logs' => $this->attendanceLogQueryInstruction($command),
            'query_face_photo' => $this->facePhotoQueryInstruction($command),
            default => null,
        };

        if ($instruction === null) {
            $command->update([
                'status' => 'failed',
                'error' => "La orden {$command->type} todavía requiere el agente SDK.",
                'completed_at' => now(),
            ]);

            return $this->plain('OK');
        }

        return $this->plain("C:{$command->id}:{$instruction}");
    }

    public function deviceCommand(Request $request): Response
    {
        $device = $this->device($request);
        $this->markOnline($device, $request);
        $payload = $request->getContent();
        parse_str($payload, $result);
        $this->captureDeviceInfo($device, $request, $result);

        $commandId = $result['ID'] ?? $request->input('ID');
        $returnCode = (int) ($result['Return'] ?? $request->input('Return', -1));
        $command = $device->commands()->find($commandId);

        if ($command !== null) {
            $awaitsDataPayload = in_array($command->type, ['query_users', 'query_fingerprints', 'query_face_photo'], true)
                && $returnCode === 0;

            $hasReceivedDataPayload = $awaitsDataPayload
                && data_get($command->result, 'table') !== null;

            if (! $hasReceivedDataPayload) {
                $command->update([
                    'status' => $awaitsDataPayload ? 'processing' : ($returnCode === 0 ? 'completed' : 'failed'),
                    'result' => ['return_code' => $returnCode, 'payload' => $payload],
                    'error' => $returnCode === 0 ? null : "El lector devolvió el código {$returnCode}.",
                    'completed_at' => $awaitsDataPayload ? null : now(),
                ]);
            }

            if ($command->type === 'enroll') {
                BiometricEnrollment::query()
                    ->where('device_command_id', $command->id)
                    ->update([
                        'status' => $returnCode === 0 ? 'enrolled' : 'failed',
                        'enrolled_at' => $returnCode === 0 ? now() : null,
                        'error' => $returnCode === 0 ? null : "El lector devolvió el código {$returnCode} durante el enrolamiento.",
                    ]);
            }

            if ($command->type === 'sync_fingerprint') {
                BiometricEnrollment::query()
                    ->where('device_command_id', $command->id)
                    ->update([
                        'status' => $returnCode === 0 ? 'enrolled' : 'failed',
                        'enrolled_at' => $returnCode === 0 ? now() : null,
                        'error' => $returnCode === 0 ? null : "El lector devolvió el código {$returnCode} durante la copia de huella.",
                    ]);
            }

            if ($command->type === 'sync_face' && $command->student_id !== null) {
                $command->student()->update([
                    'face_sync_status' => $returnCode === 0 ? 'synced' : 'failed',
                    'face_synced_at' => $returnCode === 0 ? now() : null,
                ]);
            }

            if ($command->type === 'delete_user' && $returnCode === 0 && $command->wasChanged('status')) {
                BiometricDevice::query()
                    ->whereKey($device->id)
                    ->where('user_count', '>', 0)
                    ->decrement('user_count');

                if ($command->student_id !== null) {
                    BiometricEnrollment::query()
                        ->where('biometric_device_id', $device->id)
                        ->where('student_id', $command->student_id)
                        ->delete();
                }
            }

            if ($command->type === 'enroll_face' && $command->student_id !== null) {
                $command->student()->update([
                    'face_sync_status' => $returnCode === 0 ? 'synced' : 'failed',
                    'face_synced_at' => $returnCode === 0 ? now() : null,
                ]);
            }
        }

        return $this->plain('OK');
    }

    private function queueAutomaticAttendanceRecovery(BiometricDevice $device): void
    {
        if (! $device->is_active || ! in_array($device->connection_mode, ['adms', 'hybrid'], true)) {
            return;
        }

        $intervalSeconds = max(15, (int) config('attendance.adms_recovery_interval_seconds', 60));

        DB::transaction(function () use ($device, $intervalSeconds): void {
            BiometricDevice::query()->whereKey($device->id)->lockForUpdate()->firstOrFail();

            $hasOpenRecovery = $device->commands()
                ->where('type', 'query_attendance_logs')
                ->whereIn('status', ['pending', 'processing'])
                ->exists();

            $hasRecentRecovery = $device->commands()
                ->where('type', 'query_attendance_logs')
                ->where('created_at', '>=', now()->subSeconds($intervalSeconds))
                ->exists();

            if ($hasOpenRecovery || $hasRecentRecovery) {
                return;
            }

            $device->commands()->create([
                'type' => 'query_attendance_logs',
                'payload' => [
                    'start_time' => now()->subSeconds($intervalSeconds)->format('Y-m-d H:i:s'),
                    'end_time' => now()->format('Y-m-d H:i:s'),
                ],
                'status' => 'pending',
                'requested_by' => 'automatic-recovery',
            ]);
        });
    }

    private function fingerprintEnrollmentInstruction(DeviceCommand $command): ?string
    {
        $userId = trim((string) data_get($command->payload, 'user_id'));
        $fingerIndex = filter_var(
            data_get($command->payload, 'finger_index'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0, 'max_range' => 9]],
        );

        if ($userId === '' || $fingerIndex === false || preg_match('/[\s\t\r\n]/', $userId) === 1) {
            return null;
        }

        return "ENROLL_FP PIN={$userId}\tFID={$fingerIndex}\tRETRY=3\tOVERWRITE=1";
    }

    private function faceEnrollmentInstruction(DeviceCommand $command): ?string
    {
        $userId = trim((string) data_get($command->payload, 'user_id'));

        if ($userId === '' || preg_match('/[\s\t\r\n]/', $userId) === 1) {
            return null;
        }

        return "ENROLL_BIO TYPE=9\tNO=0\tPIN={$userId}\tRETRY=3\tOVERWRITE=1\tMODE=1";
    }

    private function attendanceLogQueryInstruction(DeviceCommand $command): string
    {
        return 'DATA QUERY ATTLOG';
    }

    private function fingerprintQueryInstruction(DeviceCommand $command): ?string
    {
        $userId = trim((string) data_get($command->payload, 'user_id'));
        $fingerIndex = data_get($command->payload, 'finger_index');

        if ($userId === '' || data_get($command->payload, 'query_all') === true) {
            return 'DATA QUERY FINGERTMP';
        }

        if (preg_match('/[\s\t\r\n]/', $userId) === 1) {
            return null;
        }

        if ($fingerIndex === null) {
            return "DATA QUERY FINGERTMP PIN={$userId}";
        }

        $fingerIndex = filter_var(
            $fingerIndex,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0, 'max_range' => 9]],
        );

        return $fingerIndex === false
            ? null
            : "DATA QUERY FINGERTMP PIN={$userId}\tFID={$fingerIndex}";
    }

    private function fingerprintSyncInstruction(DeviceCommand $command): ?string
    {
        $userId = trim((string) data_get($command->payload, 'user_id'));
        $fingerIndex = filter_var(
            data_get($command->payload, 'finger_index'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0, 'max_range' => 9]],
        );
        $size = filter_var(
            data_get($command->payload, 'size'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 50000]],
        );
        $valid = filter_var(
            data_get($command->payload, 'valid'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0, 'max_range' => 1]],
        );
        $ciphertext = data_get($command->payload, 'template_ciphertext');

        if (
            $userId === ''
            || preg_match('/[\s\t\r\n]/', $userId) === 1
            || $fingerIndex === false
            || $size === false
            || $valid === false
            || ! is_string($ciphertext)
        ) {
            return null;
        }

        try {
            $template = Crypt::decryptString($ciphertext);
        } catch (\Throwable) {
            return null;
        }

        if (base64_decode($template, true) === false) {
            return null;
        }

        return "DATA UPDATE FINGERTMP PIN={$userId}\tFID={$fingerIndex}\tSize={$size}\tValid={$valid}\tTMP={$template}";
    }

    private function queueFingerprintTransfer(DeviceCommand $sourceCommand, string $payload): int
    {
        $sourceCommand->loadMissing(['device', 'student']);
        $student = $sourceCommand->student;
        $sourceDevice = $sourceCommand->device;
        $targetDevice = BiometricDevice::query()->find((int) data_get($sourceCommand->payload, 'transfer_target_device_id'));
        $userId = trim((string) data_get($sourceCommand->payload, 'user_id'));

        if ($student === null || $sourceDevice === null || $targetDevice === null) {
            throw new RuntimeException('No se pudo identificar el estudiante o uno de los lectores de la transferencia.');
        }

        if ($sourceDevice->id === $targetDevice->id || $sourceDevice->school_id !== $targetDevice->school_id || $student->school_id !== $targetDevice->school_id) {
            throw new RuntimeException('Los lectores y el estudiante deben pertenecer a la misma escuela.');
        }

        if (! $targetDevice->is_active || ! in_array($targetDevice->connection_mode, ['adms', 'hybrid'], true)) {
            throw new RuntimeException('El lector destino debe estar activo y conectado mediante ADMS.');
        }

        $templates = collect(preg_split('/\r\n|\r|\n/', trim($payload)) ?: [])
            ->filter()
            ->map(function (string $line) use ($userId): ?array {
                if (! str_starts_with(trim($line), 'FP ')) {
                    return null;
                }

                $fields = collect(explode("\t", substr(trim($line), 3)))
                    ->mapWithKeys(function (string $field): array {
                        [$key, $value] = array_pad(explode('=', $field, 2), 2, null);

                        return $value === null ? [] : [strtoupper(trim($key)) => trim($value)];
                    });

                $fingerIndex = filter_var($fields->get('FID'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 9]]);
                $size = filter_var($fields->get('SIZE'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 50000]]);
                $valid = filter_var($fields->get('VALID', 1), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1]]);
                $template = $fields->get('TMP');

                if (
                    (string) $fields->get('PIN') !== $userId
                    || $fingerIndex === false
                    || $size === false
                    || $valid === false
                    || ! is_string($template)
                    || base64_decode($template, true) === false
                ) {
                    return null;
                }

                return [
                    'finger_index' => $fingerIndex,
                    'size' => $size,
                    'valid' => $valid,
                    'template_ciphertext' => Crypt::encryptString($template),
                ];
            })
            ->filter()
            ->unique('finger_index')
            ->values();

        if ($templates->isEmpty()) {
            throw new RuntimeException("El lector origen no devolvió huellas válidas para el ID {$userId}.");
        }

        DB::transaction(function () use ($sourceCommand, $student, $targetDevice, $templates, $userId): void {
            $targetDevice->commands()->create([
                'student_id' => $student->id,
                'type' => 'sync_user',
                'payload' => [
                    'uid' => $student->id,
                    'user_id' => $userId,
                    'name' => trim("{$student->nombre} {$student->apellido}"),
                    'privilege' => 0,
                ],
                'status' => 'pending',
                'requested_by' => $sourceCommand->requested_by ?: 'biometric-transfer',
            ]);

            foreach ($templates as $template) {
                $command = $targetDevice->commands()->create([
                    'student_id' => $student->id,
                    'type' => 'sync_fingerprint',
                    'payload' => [
                        'user_id' => $userId,
                        ...$template,
                    ],
                    'status' => 'pending',
                    'requested_by' => $sourceCommand->requested_by ?: 'biometric-transfer',
                ]);

                BiometricEnrollment::query()->updateOrCreate(
                    [
                        'biometric_device_id' => $targetDevice->id,
                        'student_id' => $student->id,
                        'finger_index' => $template['finger_index'],
                    ],
                    [
                        'device_command_id' => $command->id,
                        'user_id' => $userId,
                        'status' => 'pending',
                        'enrolled_at' => null,
                        'error' => null,
                    ],
                );
            }
        });

        return $templates->count();
    }

    private function userSyncInstruction(DeviceCommand $command): ?string
    {
        $fields = [
            'PIN' => data_get($command->payload, 'user_id'),
            'Name' => data_get($command->payload, 'name', ''),
            'Pri' => data_get($command->payload, 'privilege', 0),
            'Passwd' => data_get($command->payload, 'password', ''),
            'Card' => data_get($command->payload, 'card', ''),
            'Grp' => data_get($command->payload, 'group', 1),
            'TZ' => data_get($command->payload, 'timezone', '0000000000000000'),
            'Verify' => data_get($command->payload, 'verify', 0),
            'ViceCard' => data_get($command->payload, 'vice_card', ''),
            'StartDatetime' => data_get($command->payload, 'starts_at', 0),
            'EndDatetime' => data_get($command->payload, 'ends_at', 0),
        ];

        foreach ($fields as $field => $value) {
            if (! is_scalar($value) || preg_match('/[\t\r\n]/', (string) $value) === 1) {
                return null;
            }

            if ($field === 'PIN' && (trim((string) $value) === '' || preg_match('/\s/', (string) $value) === 1)) {
                return null;
            }
        }

        $record = collect($fields)
            ->map(fn (mixed $value, string $field): string => "{$field}={$value}")
            ->implode("\t");

        return "DATA UPDATE USERINFO {$record}";
    }

    private function userDeleteInstruction(DeviceCommand $command): ?string
    {
        $userId = trim((string) data_get($command->payload, 'user_id'));

        if ($userId === '' || preg_match('/^\d{1,14}$/', $userId) !== 1 || $userId === '0') {
            return null;
        }

        return "DATA DELETE USERINFO PIN={$userId}";
    }

    private function facePhotoQueryInstruction(DeviceCommand $command): ?string
    {
        $userId = trim((string) data_get($command->payload, 'user_id'));

        if ($userId === '' || preg_match('/[\s\t\r\n]/', $userId) === 1) {
            return null;
        }

        return "DATA QUERY USERPIC PIN={$userId}";
    }

    private function facePhotoInstruction(DeviceCommand $command): ?string
    {
        $userId = trim((string) data_get($command->payload, 'user_id'));
        $photoPath = data_get($command->payload, 'photo_path');

        if (
            $userId === ''
            || preg_match('/[\s\t\r\n]/', $userId) === 1
            || ! is_string($photoPath)
            || ! Storage::disk('local')->exists($photoPath)
        ) {
            return null;
        }

        $content = base64_encode(Storage::disk('local')->get($photoPath));

        return "DATA UPDATE biophoto PIN={$userId}\tType=9\tSize=".strlen($content)."\tContent={$content}\tFormat=0\tPostBackTmpFlag=1";
    }

    private function device(Request $request): BiometricDevice
    {
        $serialNumber = trim((string) $request->query('SN'));

        abort_if($serialNumber === '', 422, 'Falta el número de serie SN.');

        return BiometricDevice::query()->firstOrCreate(
            ['serial_number' => $serialNumber],
            [
                'key' => 'adms-'.Str::limit(Str::slug($serialNumber), 48, '').'-'.substr(sha1($serialNumber), 0, 8),
                'name' => "Nuevo lector {$serialNumber}",
                'connection_mode' => 'adms',
                'port' => 8000,
                'status' => 'pending_assignment',
                'is_active' => false,
            ],
        );
    }

    private function markOnline(BiometricDevice $device, Request $request): void
    {
        $wasConnected = $device->status === 'connected';
        $device->update([
            'status' => $device->is_active ? 'connected' : 'pending_assignment',
            'ip_address' => $request->ip(),
            'last_seen_at' => now(),
            'last_connected_at' => $wasConnected ? ($device->last_connected_at ?? now()) : now(),
            'disconnect_alert_sent_at' => null,
            'last_error' => null,
        ]);
    }

    /**
     * Stores the inventory values pushed by the reader after an INFO command
     * or during its ADMS registration handshake.
     *
     * @param  array<string, mixed>  $extra
     */
    private function captureDeviceInfo(BiometricDevice $device, Request $request, array $extra = []): void
    {
        $info = $this->deviceInfoFromPayload($request->getContent());

        foreach ([$request->query(), $extra] as $values) {
            foreach ($values as $key => $value) {
                if (is_scalar($value)) {
                    $info[strtolower(ltrim((string) $key, '~'))] = trim((string) $value);
                }
            }
        }

        $updates = [];
        $textFields = [
            'devicename' => 'model',
            'model' => 'model',
            'fwversion' => 'firmware_version',
            'firmver' => 'firmware_version',
            'firmwareversion' => 'firmware_version',
            'platform' => 'platform',
        ];

        foreach ($textFields as $source => $destination) {
            if (($info[$source] ?? '') !== '') {
                $updates[$destination] = $info[$source];
            }
        }

        $macAddress = $this->normaliseMac($info['macaddress'] ?? $info['mac'] ?? null);
        if ($macAddress !== null && ($device->mac_address === null || $device->mac_address === $macAddress)) {
            $updates['mac_address'] = $macAddress;
        }

        foreach ([
            'usercount' => 'user_count',
            'fpcount' => 'fingerprint_count',
            'attlogcount' => 'attendance_count',
            'transactioncount' => 'attendance_count',
        ] as $source => $destination) {
            if (isset($info[$source]) && ctype_digit($info[$source])) {
                $updates[$destination] = (int) $info[$source];
            }
        }

        $capacity = is_array($device->capacity) ? $device->capacity : [];
        foreach ([
            'maxusercount' => 'users',
            'maxfingercount' => 'fingerprints',
            'maxattlogcount' => 'attendance_logs',
            'maxfacecount' => 'faces',
        ] as $source => $destination) {
            if (isset($info[$source]) && ctype_digit($info[$source])) {
                $capacity[$destination] = (int) $info[$source];
            }
        }
        if ($capacity !== []) {
            $updates['capacity'] = $capacity;
        }

        if ($updates !== []) {
            $device->update($updates);
        }
    }

    /**
     * @return array<string, string>
     */
    private function deviceInfoFromPayload(string $payload): array
    {
        $info = [];

        foreach (preg_split('/[,\r\n&]+/', $payload) ?: [] as $entry) {
            [$key, $value] = array_pad(explode('=', $entry, 2), 2, null);
            $key = strtolower(ltrim(trim($key), '~'));

            if ($key !== '' && $value !== null) {
                $info[$key] = trim($value);
            }
        }

        return $info;
    }

    private function normaliseMac(?string $value): ?string
    {
        $characters = preg_replace('/[^0-9a-f]/i', '', (string) $value);

        if ($characters === null || strlen($characters) !== 12) {
            return null;
        }

        return strtolower(implode(':', str_split($characters, 2)));
    }

    private function plain(string $content, int $status = 200): Response
    {
        return response($content."\n", $status)->header('Content-Type', 'text/plain; charset=utf-8');
    }
}
