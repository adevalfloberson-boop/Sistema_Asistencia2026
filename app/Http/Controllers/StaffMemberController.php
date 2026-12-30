<?php

namespace App\Http\Controllers;

use App\Models\BiometricDevice;
use App\Models\StaffMember;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StaffMemberController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedSupport($request);
        StaffMember::query()->create([
            ...$data,
            'pin_assigned_at' => $data['id_lector'] ? now() : null,
        ]);

        return to_route('dashboard.admin.page', 'teachers')->with('success', 'Personal de apoyo registrado.');
    }

    public function update(Request $request, StaffMember $staffMember): RedirectResponse
    {
        abort_unless($staffMember->teacher_id === null, 404);
        $data = $this->validatedSupport($request, $staffMember);
        $this->updateMember($staffMember, $data);

        return to_route('dashboard.admin.page', 'teachers')->with('success', 'Personal de apoyo actualizado.');
    }

    public function destroy(StaffMember $staffMember): RedirectResponse
    {
        abort_unless($staffMember->teacher_id === null, 404);
        $staffMember->update(['is_active' => false]);

        return to_route('dashboard.admin.page', 'teachers')->with('success', 'Personal de apoyo desactivado.');
    }

    public function bindTeacher(Request $request, User $teacher): RedirectResponse
    {
        abort_unless($teacher->role === 'teacher' && $teacher->school_id !== null, 404);
        $member = $teacher->staffMember;
        $data = $request->validate(['id_lector' => $this->pinRules($teacher->school_id, $member)]);
        $attributes = ['school_id' => $teacher->school_id, 'teacher_id' => $teacher->id, 'name' => $teacher->name, 'id_lector' => $data['id_lector'] ?? null];

        if ($member === null) {
            $teacher->staffMember()->create([...$attributes, 'pin_assigned_at' => $attributes['id_lector'] ? now() : null]);
        } else {
            $this->updateMember($member, $attributes);
        }

        return to_route('dashboard.admin.page', 'teachers')->with('success', 'Identificador del docente guardado.');
    }

    public function enroll(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'staff_member_id' => ['required', 'integer', 'exists:staff_members,id'],
            'biometric_device_id' => ['required', 'integer', 'exists:biometric_devices,id'],
            'biometric_type' => ['required', 'in:fingerprint,face'],
            'finger_index' => ['required_if:biometric_type,fingerprint', 'nullable', 'integer', 'between:0,9'],
            'biometric_consent' => ['accepted'],
        ]);
        $member = StaffMember::query()->with('teacher')->findOrFail($data['staff_member_id']);
        $device = BiometricDevice::query()->findOrFail($data['biometric_device_id']);

        abort_unless(session('user.role') === 'superadmin' || (int) session('user.school_id') === $member->school_id, 403);
        if ($member->school_id !== $device->school_id || ! $device->is_active || ! in_array($device->connection_mode, ['adms', 'hybrid'], true)) {
            return back()->withErrors(['staff_enrollment' => 'Selecciona un lector ADMS activo de la misma institución.']);
        }
        if (! $member->is_active || ($member->teacher_id !== null && (! $member->teacher?->is_active || $member->teacher->role !== 'teacher' || $member->teacher->school_id !== $member->school_id)) || ! $member->id_lector) {
            return back()->withErrors(['staff_enrollment' => 'La persona debe estar activa y tener un ID biométrico asignado.']);
        }
        if ($member->id_lector === '1' || Student::query()->where('school_id', $member->school_id)->where('id_lector', $member->id_lector)->exists()) {
            return back()->withErrors(['staff_enrollment' => 'El ID biométrico está reservado o corresponde a un estudiante.']);
        }

        DB::transaction(function () use ($device, $member, $data): void {
            $name = Str::squish($member->teacher?->name ?? $member->name);
            $identity = ['staff_member_id' => $member->id, 'user_id' => $member->id_lector, 'name' => $name];
            $device->commands()->create([
                'type' => 'sync_user', 'status' => 'pending', 'requested_by' => session('user.username'),
                'payload' => [...$identity, 'privilege' => 0],
            ]);
            $device->commands()->create([
                'type' => $data['biometric_type'] === 'fingerprint' ? 'enroll' : 'enroll_face',
                'status' => 'pending', 'requested_by' => session('user.username'),
                'payload' => [...$identity, ...($data['biometric_type'] === 'fingerprint'
                    ? ['finger_index' => (int) $data['finger_index']]
                    : ['biometric_type' => 9, 'instance' => 0])],
            ]);
        });

        return to_route('dashboard.admin.page', 'enrollment')->with('success', 'Solicitud de captura del personal enviada al lector.');
    }

    private function validatedSupport(Request $request, ?StaffMember $member = null): array
    {
        $schoolId = $member?->school_id ?? $request->integer('school_id');
        $request->merge(['school_id' => $schoolId]);
        $data = $request->validate([
            'school_id' => ['required', 'integer', 'exists:schools,id'],
            'name' => ['required', 'string', 'max:255'],
            'job_title' => ['required', 'string', 'max:255'],
            'id_lector' => $this->pinRules($schoolId, $member),
        ]);

        return [...$data, 'id_lector' => $data['id_lector'] ?? null];
    }

    private function pinRules(int $schoolId, ?StaffMember $member): array
    {
        return [
            'nullable', 'string', 'regex:/^[1-9][0-9]{0,13}$/', 'not_in:1',
            Rule::unique('students', 'id_lector')->where('school_id', $schoolId),
            Rule::unique('staff_members', 'id_lector')->where('school_id', $schoolId)->ignore($member),
        ];
    }

    private function updateMember(StaffMember $member, array $data): void
    {
        if ($member->id_lector !== $data['id_lector']) {
            $data['pin_assigned_at'] = $data['id_lector'] ? now() : null;
        }

        $member->update($data);
    }
}
