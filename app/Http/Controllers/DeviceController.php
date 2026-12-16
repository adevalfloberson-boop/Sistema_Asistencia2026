<?php

namespace App\Http\Controllers;

use App\Models\BiometricDevice;
use App\Models\BiometricEnrollment;
use App\Models\DeviceCommand;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DeviceController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $this->ensureAdministrator();

        $validated = $request->validate([
            'school_id' => ['required', 'integer', 'exists:schools,id'],
            'name' => ['required', 'string', 'max:255'],
            'mac_address' => [Rule::requiredIf(fn (): bool => in_array($request->input('connection_mode'), ['sdk', 'hybrid'], true)), 'nullable', 'mac_address', 'unique:biometric_devices,mac_address'],
            'serial_number' => [Rule::requiredIf(fn (): bool => in_array($request->input('connection_mode'), ['adms', 'hybrid'], true)), 'nullable', 'string', 'max:100', 'unique:biometric_devices,serial_number'],
            'model' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:255'],
            'connection_mode' => ['required', 'in:sdk,adms,hybrid'],
            'network' => [Rule::requiredIf(fn (): bool => in_array($request->input('connection_mode'), ['sdk', 'hybrid'], true)), 'nullable', 'regex:/^\d{1,3}\.\d{1,3}\.\d{1,3}$/'],
            'ip_address' => ['nullable', 'ip'],
            'port' => ['nullable', 'integer', 'between:1,65535'],
            'device_password' => ['nullable', 'string', 'max:50'],
        ]);

        $validated['key'] = $this->uniqueKey($validated['name']);
        $validated['mac_address'] = isset($validated['mac_address']) ? strtolower($validated['mac_address']) : null;
        $validated['serial_number'] = isset($validated['serial_number']) ? trim($validated['serial_number']) : null;
        $validated['port'] ??= 4370;
        $validated['device_password'] ??= '0';

        $device = BiometricDevice::query()->create($validated);
        $this->queueCommand($device, 'inspect');

        return redirect()
            ->route('dashboard.admin.page', 'devices')
            ->with('success', $device->connection_mode === 'adms'
                ? "Lector {$device->name} añadido. Configura este servidor ADMS en el equipo."
                : "Lector {$device->name} añadido. El agente intentará conectarlo automáticamente.");
    }

    public function update(Request $request, BiometricDevice $device): RedirectResponse
    {
        $this->ensureAdministrator();

        $validated = $request->validate([
            'school_id' => ['required', 'integer', 'exists:schools,id'],
            'name' => ['required', 'string', 'max:255'],
            'mac_address' => [Rule::requiredIf(fn (): bool => in_array($request->input('connection_mode'), ['sdk', 'hybrid'], true)), 'nullable', 'mac_address', 'unique:biometric_devices,mac_address,'.$device->id],
            'serial_number' => [Rule::requiredIf(fn (): bool => in_array($request->input('connection_mode'), ['adms', 'hybrid'], true)), 'nullable', 'string', 'max:100', 'unique:biometric_devices,serial_number,'.$device->id],
            'model' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:255'],
            'connection_mode' => ['required', 'in:sdk,adms,hybrid'],
            'network' => [Rule::requiredIf(fn (): bool => in_array($request->input('connection_mode'), ['sdk', 'hybrid'], true)), 'nullable', 'regex:/^\d{1,3}\.\d{1,3}\.\d{1,3}$/'],
            'ip_address' => ['nullable', 'ip'],
            'port' => ['nullable', 'integer', 'between:1,65535'],
            'device_password' => ['nullable', 'string', 'max:50'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['mac_address'] = isset($validated['mac_address']) ? strtolower($validated['mac_address']) : null;
        $validated['serial_number'] = isset($validated['serial_number']) ? trim($validated['serial_number']) : null;
        $validated['port'] ??= 4370;
        $validated['is_active'] = $request->boolean('is_active');
        if (($validated['device_password'] ?? '') === '') {
            unset($validated['device_password']);
        }

        $device->update($validated);

        return redirect()
            ->route('dashboard.admin.page', 'devices')
            ->with('success', "Configuración de {$device->name} actualizada.");
    }

    public function destroy(BiometricDevice $device): RedirectResponse
    {
        $this->ensureAdministrator();

        $deviceName = $device->name;
        $device->delete();

        return redirect()
            ->route('dashboard.admin.page', 'devices')
            ->with('success', "Lector {$deviceName} eliminado.");
    }

    public function inspect(BiometricDevice $device): RedirectResponse
    {
        $this->ensureAdministrator();
        $this->queueCommand($device, 'inspect');

        if (in_array($device->connection_mode, ['adms', 'hybrid'], true)) {
            $this->queueCommand($device, 'query_users');
        }

        return back()->with('success', "Consulta de inventario enviada a {$device->name}. Se actualizará al responder.");
    }

    public function synchronizeTime(BiometricDevice $device): RedirectResponse
    {
        $this->ensureAdministrator();
        $this->queueCommand($device, 'sync_time');

        return back()->with('success', "Sincronización de hora enviada a {$device->name}.");
    }

    public function pullAttendanceLogs(BiometricDevice $device): RedirectResponse
    {
        $this->ensureAdministrator();
        $this->queueCommand($device, 'query_attendance_logs', payload: [
            'start_time' => '2000-01-01 00:00:00',
            'end_time' => now()->format('Y-m-d H:i:s'),
        ]);

        return back()->with('success', "Solicitud de historial enviada a {$device->name}.");
    }

    public function deleteUsers(Request $request, BiometricDevice $device): RedirectResponse
    {
        $this->ensureAdministrator();

        if (session('user.role') === 'admin') {
            abort_unless((int) $device->school_id === (int) session('user.school_id'), 403);
        }

        $validated = $request->validate([
            'user_ids' => ['required', 'string', 'max:2000'],
            'confirmation' => ['required', 'string', 'max:50'],
        ]);
        $userIds = $this->parseUserIds($validated['user_ids']);

        if ($userIds === null || $userIds === []) {
            throw ValidationException::withMessages([
                'user_ids' => 'Escribe entre 1 y 100 PIN válidos. Puedes usar rangos como 124-142 y separarlos con comas.',
            ]);
        }

        $expectedConfirmation = 'ELIMINAR '.count($userIds);
        if (trim($validated['confirmation']) !== $expectedConfirmation) {
            throw ValidationException::withMessages([
                'confirmation' => "Para confirmar escribe exactamente: {$expectedConfirmation}",
            ]);
        }

        if (! $device->is_active || ! in_array($device->connection_mode, ['adms', 'hybrid'], true)) {
            throw ValidationException::withMessages([
                'user_ids' => 'El lector debe estar activo y conectado mediante ADMS.',
            ]);
        }

        if ($device->connectionStatus() !== 'online') {
            throw ValidationException::withMessages([
                'user_ids' => 'El lector debe aparecer En línea para evitar que la eliminación se ejecute más tarde por sorpresa.',
            ]);
        }

        $studentsByUserId = Student::query()
            ->where('school_id', $device->school_id)
            ->whereIn('id_lector', $userIds)
            ->get()
            ->keyBy(fn (Student $student): string => (string) $student->id_lector);
        $queued = 0;

        DB::transaction(function () use ($device, $studentsByUserId, $userIds, &$queued): void {
            $alreadyQueued = $device->commands()
                ->where('type', 'delete_user')
                ->whereIn('status', ['pending', 'processing'])
                ->get(['payload'])
                ->map(fn ($command): string => (string) data_get($command->payload, 'user_id'))
                ->filter()
                ->all();

            foreach ($userIds as $userId) {
                if (in_array($userId, $alreadyQueued, true)) {
                    continue;
                }

                $this->queueCommand(
                    $device,
                    'delete_user',
                    $studentsByUserId->get($userId),
                    ['user_id' => $userId],
                );
                $queued++;
            }

            if ($queued > 0) {
                $this->queueCommand($device, 'inspect');
                $this->queueCommand($device, 'query_users');
            }
        });

        if ($queued === 0) {
            return back()->with('success', 'Esos PIN ya tienen órdenes de eliminación pendientes en el lector.');
        }

        return back()->with('success', "Se enviaron {$queued} eliminaciones a {$device->name}. El inventario se actualizará al terminar.");
    }

    public function transferFingerprint(Request $request): RedirectResponse
    {
        $this->ensureAdministrator();

        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'source_device_id' => ['required', 'integer', 'exists:biometric_devices,id', 'different:target_device_id'],
            'target_device_id' => ['required', 'integer', 'exists:biometric_devices,id'],
            'biometric_consent' => ['accepted'],
        ]);

        $student = Student::query()->findOrFail($validated['student_id']);
        $sourceDevice = BiometricDevice::query()->findOrFail($validated['source_device_id']);
        $targetDevice = BiometricDevice::query()->findOrFail($validated['target_device_id']);

        if ($student->school_id !== $sourceDevice->school_id || $student->school_id !== $targetDevice->school_id) {
            return back()->withErrors(['biometric_transfer' => 'El estudiante y ambos lectores deben pertenecer a la misma escuela.']);
        }

        if ($student->id_lector === null || $student->id_lector === '') {
            return back()->withErrors(['biometric_transfer' => 'El estudiante necesita un ID biométrico para copiar su huella.']);
        }

        foreach ([$sourceDevice, $targetDevice] as $device) {
            if (! $device->is_active || ! in_array($device->connection_mode, ['adms', 'hybrid'], true)) {
                return back()->withErrors(['biometric_transfer' => 'Ambos lectores deben estar activos y conectados mediante ADMS.']);
            }
        }

        DB::transaction(function () use ($sourceDevice, $targetDevice, $student): void {
            $sourceDevice->commands()
                ->where('type', 'query_fingerprints')
                ->whereIn('status', ['pending', 'processing'])
                ->update([
                    'status' => 'failed',
                    'error' => 'Orden reemplazada por una consulta completa compatible con este firmware.',
                    'completed_at' => now(),
                ]);

            $this->queueCommand($sourceDevice, 'query_fingerprints', $student, [
                'user_id' => $student->id_lector,
                'query_all' => true,
                'transfer_target_device_id' => $targetDevice->id,
            ]);
        });

        return to_route('dashboard.admin.page', 'enrollment')
            ->with('success', "Prueba iniciada: se copiará la huella de {$student->nombre} desde {$sourceDevice->name} hacia {$targetDevice->name}.");
    }

    public function enroll(Request $request): RedirectResponse
    {
        $this->ensureAdministrator();

        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'biometric_device_id' => ['required', 'integer', 'exists:biometric_devices,id'],
            'finger_index' => ['required', 'integer', 'between:0,9'],
        ]);

        $student = Student::query()->findOrFail($validated['student_id']);
        $device = BiometricDevice::query()->findOrFail($validated['biometric_device_id']);

        if ($student->school_id !== $device->school_id) {
            return back()->withErrors(['enrollment' => 'El estudiante y el lector deben pertenecer a la misma escuela.']);
        }

        if ($student->id_lector === null || $student->id_lector === '') {
            return back()->withErrors(['enrollment' => 'El estudiante necesita un ID biométrico antes de registrar la huella.']);
        }

        DB::transaction(function () use ($device, $student, $validated): void {
            $name = trim("{$student->nombre} {$student->apellido}");

            $this->queueCommand($device, 'sync_user', $student, [
                'uid' => $student->id,
                'user_id' => $student->id_lector,
                'name' => $name,
                'privilege' => 0,
            ]);

            $command = $this->queueCommand($device, 'enroll', $student, [
                'uid' => $student->id,
                'user_id' => $student->id_lector,
                'name' => $name,
                'finger_index' => (int) $validated['finger_index'],
            ]);

            BiometricEnrollment::query()->updateOrCreate(
                [
                    'biometric_device_id' => $device->id,
                    'student_id' => $student->id,
                    'finger_index' => $validated['finger_index'],
                ],
                [
                    'device_command_id' => $command->id,
                    'user_id' => $student->id_lector,
                    'status' => 'pending',
                    'enrolled_at' => null,
                    'error' => null,
                ],
            );
        });

        return redirect()
            ->route('dashboard.admin.page', 'enrollment')
            ->with('success', "Solicitud enviada. {$student->nombre} debe colocar el dedo en {$device->name}.");
    }

    public function verifyEnrollment(BiometricEnrollment $enrollment): RedirectResponse
    {
        $this->ensureAdministrator();
        $enrollment->loadMissing(['device', 'student']);

        $command = $this->queueCommand($enrollment->device, 'verify_enrollment', $enrollment->student, [
            'uid' => $enrollment->student_id,
            'user_id' => $enrollment->user_id,
            'finger_index' => $enrollment->finger_index,
        ]);

        $enrollment->update([
            'device_command_id' => $command->id,
            'status' => 'pending',
            'error' => null,
        ]);

        return back()->with('success', 'Verificación de plantilla enviada al lector.');
    }

    public function captureFace(Request $request): RedirectResponse
    {
        $this->ensureAdministrator();

        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'biometric_device_id' => ['required', 'integer', 'exists:biometric_devices,id'],
            'biometric_consent' => ['accepted'],
        ]);

        $student = Student::query()->findOrFail($validated['student_id']);
        $device = BiometricDevice::query()->findOrFail($validated['biometric_device_id']);

        if ($student->school_id !== $device->school_id) {
            return back()->withErrors(['face_capture' => 'El estudiante y el lector deben pertenecer a la misma escuela.']);
        }

        if (! $device->is_active || ! in_array($device->connection_mode, ['adms', 'hybrid'], true)) {
            return back()->withErrors(['face_capture' => 'El lector debe estar activo y usar ADMS para capturar el rostro.']);
        }

        if ($student->id_lector === null || $student->id_lector === '') {
            return back()->withErrors(['face_capture' => 'El estudiante necesita un ID biométrico para registrar el rostro.']);
        }

        DB::transaction(function () use ($device, $student): void {
            $name = trim("{$student->nombre} {$student->apellido}");

            $this->queueCommand($device, 'sync_user', $student, [
                'uid' => $student->id,
                'user_id' => $student->id_lector,
                'name' => $name,
                'privilege' => 0,
            ]);

            $this->queueCommand($device, 'enroll_face', $student, [
                'uid' => $student->id,
                'user_id' => $student->id_lector,
                'biometric_type' => 9,
                'instance' => 0,
            ]);

            $student->update([
                'face_sync_status' => 'pending',
                'face_consent_at' => now(),
                'face_synced_at' => null,
            ]);
        });

        return to_route('dashboard.admin.page', 'enrollment')
            ->with('success', "Solicitud enviada. {$student->nombre} debe mirar la cámara de {$device->name}.");
    }

    public function enrollFace(Request $request): RedirectResponse
    {
        $this->ensureAdministrator();

        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'biometric_device_id' => ['required', 'integer', 'exists:biometric_devices,id'],
            'face_photo' => ['required', 'image', 'mimes:jpg,jpeg', 'max:300'],
            'biometric_consent' => ['accepted'],
        ]);

        $student = Student::query()->findOrFail($validated['student_id']);
        $device = BiometricDevice::query()->findOrFail($validated['biometric_device_id']);

        if ($student->school_id !== $device->school_id) {
            return back()->withErrors(['face_photo' => 'El estudiante y el lector deben pertenecer a la misma escuela.']);
        }

        if (! $device->is_active || ! in_array($device->connection_mode, ['adms', 'hybrid'], true)) {
            return back()->withErrors(['face_photo' => 'El lector debe estar activo y usar ADMS para sincronizar el rostro.']);
        }

        if ($student->id_lector === null || $student->id_lector === '') {
            return back()->withErrors(['face_photo' => 'El estudiante necesita un ID biométrico para registrar el rostro.']);
        }

        $path = $request->file('face_photo')->storeAs(
            "biometrics/faces/{$student->school_id}",
            Str::uuid().'.jpg',
            'local',
        );

        if ($path === false) {
            return back()->withErrors(['face_photo' => 'No se pudo guardar la fotografía facial.']);
        }

        $previousPath = $student->face_photo_path;
        $student->update([
            'face_photo_path' => $path,
            'face_sync_status' => 'pending',
            'face_consent_at' => now(),
            'face_synced_at' => null,
        ]);

        $this->queueCommand($device, 'sync_face', $student, [
            'user_id' => $student->id_lector,
            'photo_path' => $path,
        ]);

        if (is_string($previousPath) && $previousPath !== $path) {
            Storage::disk('local')->delete($previousPath);
        }

        return to_route('dashboard.admin.page', 'enrollment')
            ->with('success', "Fotografía facial de {$student->nombre} guardada y enviada al lector.");
    }

    public function commandStatus(DeviceCommand $command): JsonResponse
    {
        $this->ensureAdministrator();

        return response()->json([
            'id' => $command->id,
            'status' => $command->status,
            'result' => $command->result,
            'error' => $command->error,
            'completed_at' => $command->completed_at?->toIso8601String(),
        ]);
    }

    public function statuses(): JsonResponse
    {
        $this->ensureAdministrator();

        $devices = BiometricDevice::query()
            ->select(['id', 'name', 'last_seen_at', 'is_active', 'user_count', 'fingerprint_count'])
            ->when(session('user.role') === 'admin', fn ($query) => $query->where('school_id', session('user.school_id')))
            ->orderBy('name')
            ->get();

        $statusMeta = [
            'online' => ['En línea', 'bg-emerald-100 text-emerald-700 dark:bg-emerald-400/15 dark:text-emerald-300', 'bg-emerald-500'],
            'delayed' => ['Con retraso', 'bg-amber-100 text-amber-700 dark:bg-amber-400/15 dark:text-amber-300', 'bg-amber-500'],
            'offline' => ['Sin comunicación', 'bg-rose-100 text-rose-700 dark:bg-rose-400/15 dark:text-rose-300', 'bg-rose-500'],
            'never_connected' => ['Sin conectar', 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300', 'bg-slate-400'],
            'pending_assignment' => ['Pendiente de asignar', 'bg-sky-100 text-sky-700 dark:bg-sky-400/15 dark:text-sky-300', 'bg-sky-500'],
            'inactive' => ['Inactivo', 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400', 'bg-slate-400'],
        ];

        $statusCounts = $devices->map(fn (BiometricDevice $device): string => $device->connectionStatus())->countBy();

        return response()->json([
            'summary' => [
                'total' => $devices->count(),
                'online' => $statusCounts->get('online', 0),
                'alerts' => $statusCounts->get('delayed', 0)
                    + $statusCounts->get('offline', 0)
                    + $statusCounts->get('never_connected', 0)
                    + $statusCounts->get('pending_assignment', 0),
            ],
            'devices' => $devices->map(function (BiometricDevice $device) use ($statusMeta): array {
                $status = $device->connectionStatus();

                return [
                    'id' => $device->id,
                    'status' => $status,
                    'label' => $statusMeta[$status][0],
                    'badge_class' => $statusMeta[$status][1],
                    'dot_class' => $statusMeta[$status][2],
                    'last_seen_at' => $device->last_seen_at?->toIso8601String(),
                    'user_count' => $device->user_count,
                    'fingerprint_count' => $device->fingerprint_count,
                ];
            }),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function queueCommand(
        BiometricDevice $device,
        string $type,
        ?Student $student = null,
        array $payload = [],
    ): DeviceCommand {
        return $device->commands()->create([
            'student_id' => $student?->id,
            'type' => $type,
            'payload' => $payload,
            'status' => 'pending',
            'requested_by' => session('user.username'),
        ]);
    }

    /**
     * @return list<string>|null
     */
    private function parseUserIds(string $input): ?array
    {
        $tokens = preg_split('/[\s,;]+/u', trim(str_replace(['–', '—'], '-', $input)), -1, PREG_SPLIT_NO_EMPTY);
        if ($tokens === false || $tokens === []) {
            return null;
        }

        $userIds = [];
        foreach ($tokens as $token) {
            if (preg_match('/^\d{1,14}$/', $token) === 1) {
                if ($token === '0') {
                    return null;
                }

                $userIds[$token] = $token;
            } elseif (preg_match('/^(\d{1,14})-(\d{1,14})$/', $token, $matches) === 1) {
                $start = (int) $matches[1];
                $end = (int) $matches[2];

                if ($start < 1 || $end < $start || ($end - $start) >= 100) {
                    return null;
                }

                for ($userId = $start; $userId <= $end; $userId++) {
                    $userIds[(string) $userId] = (string) $userId;
                }
            } else {
                return null;
            }

            if (count($userIds) > 100) {
                return null;
            }
        }

        $userIds = array_values($userIds);
        usort($userIds, fn (string $left, string $right): int => (int) $left <=> (int) $right);

        return $userIds;
    }

    private function uniqueKey(string $name): string
    {
        $base = Str::slug($name) ?: 'lector';
        $key = $base;
        $suffix = 2;

        while (BiometricDevice::query()->where('key', $key)->exists()) {
            $key = "{$base}-{$suffix}";
            $suffix++;
        }

        return $key;
    }

    private function ensureAdministrator(): void
    {
        abort_unless(in_array(session('user.role'), ['superadmin', 'admin'], true), 403);
    }
}
