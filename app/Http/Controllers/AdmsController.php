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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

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

            $command = $device->commands()
                ->where('type', $commandType)
                ->where('status', 'processing')
                ->latest('id')
                ->first();

            if ($command !== null) {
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
            'sync_user' => $this->userSyncInstruction($command),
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

            if ($command->type === 'sync_face' && $command->student_id !== null) {
                $command->student()->update([
                    'face_sync_status' => $returnCode === 0 ? 'synced' : 'failed',
                    'face_synced_at' => $returnCode === 0 ? now() : null,
                ]);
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

        if ($userId === '') {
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
