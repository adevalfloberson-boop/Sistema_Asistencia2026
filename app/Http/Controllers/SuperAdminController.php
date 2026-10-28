<?php

namespace App\Http\Controllers;

use App\Models\AdmsEvent;
use App\Models\BiometricDevice;
use App\Models\School;
use App\Models\SystemAuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SuperAdminController extends Controller
{
    public function index(Request $request): View
    {
        $section = $request->string('section')->toString();
        $section = in_array($section, ['overview', 'organizations', 'users', 'readers', 'audit', 'operations'], true)
            ? $section
            : 'overview';

        $schoolOptions = School::query()->orderBy('name')->get(['id', 'name', 'code', 'short_name']);
        $schoolsQuery = School::query()
            ->withCount(['users', 'students', 'devices'])
            ->with(['users' => fn ($query) => $query->where('role', 'admin')->where('is_active', true)->orderBy('name')])
            ->when($request->filled('organization_search'), function ($query) use ($request): void {
                $search = $request->string('organization_search')->toString();
                $query->where(function ($schoolQuery) use ($search): void {
                    $schoolQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('tax_id', 'like', "%{$search}%");
                });
            })
            ->when($request->string('organization_status')->toString() === 'active', fn ($query) => $query->where('is_active', true))
            ->when($request->string('organization_status')->toString() === 'suspended', fn ($query) => $query->where('is_active', false))
            ->orderBy('name');

        $schools = $schoolsQuery->paginate(12, ['*'], 'organizations_page')->withQueryString();

        $users = User::query()
            ->with('school:id,name,code')
            ->when($request->filled('user_search'), function ($query) use ($request): void {
                $search = $request->string('user_search')->toString();
                $query->where(function ($userQuery) use ($search): void {
                    $userQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($request->integer('user_school_id'), fn ($query, int $schoolId) => $query->where('school_id', $schoolId))
            ->when($request->filled('user_role'), fn ($query) => $query->where('role', $request->string('user_role')->toString()))
            ->when($request->string('user_status')->toString() === 'active', fn ($query) => $query->where('is_active', true))
            ->when($request->string('user_status')->toString() === 'inactive', fn ($query) => $query->where('is_active', false))
            ->latest()
            ->paginate(15, ['*'], 'users_page')
            ->withQueryString();

        $logs = SystemAuditLog::query()
            ->with(['actor:id,name,username', 'school:id,name,code'])
            ->latest()
            ->paginate(20, ['*'], 'audit_page')
            ->withQueryString();

        $readers = BiometricDevice::query()
            ->with('school:id,name,code')
            ->withCount([
                'admsEvents as attendance_events_count' => fn ($query) => $query->where('table_name', 'ATTLOG'),
                'admsEvents as operation_events_count' => fn ($query) => $query->where('table_name', 'OPERLOG'),
            ])
            ->orderByRaw('school_id is not null')
            ->latest('last_seen_at')
            ->get();

        $recentAdmsEvents = AdmsEvent::query()
            ->with('device:id,name,serial_number')
            ->latest()
            ->take(20)
            ->get();

        $allSchools = School::query()->get(['id', 'is_active']);
        $allUsers = User::query()->get(['id', 'role', 'is_active']);
        $pendingReaders = $readers->whereNull('school_id')->count();
        $readerAlerts = $readers->filter(fn (BiometricDevice $device): bool => in_array(
            $device->connectionStatus(),
            ['offline', 'delayed', 'never_connected'],
            true,
        ))->count();

        $services = [
            [
                'name' => 'Base de datos',
                'healthy' => $this->databaseIsAvailable(),
                'detail' => 'Conexión principal de la plataforma',
            ],
            [
                'name' => 'Almacenamiento',
                'healthy' => is_writable(storage_path('app')),
                'detail' => 'Respaldos, fotografías y archivos privados',
            ],
            [
                'name' => 'Receptor ADMS',
                'healthy' => Route::has('adms.cdata'),
                'detail' => 'Recepción HTTP de lectores biométricos',
            ],
        ];

        return view('dashboards.superadmin', [
            'section' => $section,
            'schools' => $schools,
            'schoolOptions' => $schoolOptions,
            'users' => $users,
            'logs' => $logs,
            'readers' => $readers,
            'recentAdmsEvents' => $recentAdmsEvents,
            'admsBaseUrl' => $request->getSchemeAndHttpHost().'/iclock',
            'summary' => [
                'schools' => $allSchools->count(),
                'activeSchools' => $allSchools->where('is_active', true)->count(),
                'suspendedSchools' => $allSchools->where('is_active', false)->count(),
                'users' => $allUsers->count(),
                'activeUsers' => $allUsers->where('is_active', true)->count(),
                'administrators' => $allUsers->where('role', 'admin')->count(),
                'readers' => $readers->count(),
                'pendingReaders' => $pendingReaders,
                'readerAlerts' => $readerAlerts,
            ],
            'alerts' => [
                ['label' => 'Instituciones suspendidas', 'count' => $allSchools->where('is_active', false)->count(), 'section' => 'organizations'],
                ['label' => 'Lectores sin asignar', 'count' => $pendingReaders, 'section' => 'readers'],
                ['label' => 'Lectores con comunicación pendiente', 'count' => $readerAlerts, 'section' => 'readers'],
                ['label' => 'Usuarios inactivos', 'count' => $allUsers->where('is_active', false)->count(), 'section' => 'users'],
            ],
            'services' => $services,
        ]);
    }

    public function changeUserStatus(Request $request, User $user): RedirectResponse
    {
        abort_if($user->id === $request->session()->get('user.id'), 422, 'No puedes desactivar tu propia cuenta.');

        $validated = $request->validate(['is_active' => ['required', 'boolean']]);
        $user->update(['is_active' => $validated['is_active']]);
        $action = $user->is_active ? 'activada' : 'desactivada';
        $this->audit($request, 'user.status_changed', "Cuenta {$user->username} {$action}.", $user->school, [
            'user_id' => $user->id,
            'is_active' => $user->is_active,
        ]);

        return to_route('dashboard.superadmin', ['section' => 'users'])->with('success', "Cuenta {$action}.");
    }

    public function assignReader(Request $request, BiometricDevice $device): RedirectResponse
    {
        $validated = $request->validate([
            'school_id' => ['required', 'integer', 'exists:schools,id'],
            'name' => ['required', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
        ]);

        $device->update([
            ...$validated,
            'is_active' => true,
            'status' => 'connected',
            'connection_mode' => 'adms',
        ]);

        $device->commands()->create([
            'type' => 'inspect',
            'status' => 'pending',
            'requested_by' => $request->session()->get('user.username'),
        ]);

        $this->audit($request, 'reader.assigned', "Lector {$device->serial_number} asignado a una institución.", $device->school, [
            'biometric_device_id' => $device->id,
        ]);

        return to_route('dashboard.superadmin')->with('success', 'Lector asignado y consulta técnica puesta en cola.');
    }

    public function storeSchool(Request $request): RedirectResponse
    {
        $validated = $this->schoolValidated($request);
        $logoPath = $this->storeSchoolLogo($request);

        if ($logoPath !== null) {
            $validated['logo_path'] = $logoPath;
        }

        $school = School::query()->create($validated);
        $this->audit($request, 'school.created', "Institución {$school->name} creada.", $school, ['code' => $school->code]);

        return to_route('dashboard.superadmin')->with('success', 'Institución creada. Ahora crea su administrador maestro.');
    }

    public function updateSchool(Request $request, School $school): RedirectResponse
    {
        $validated = $this->schoolValidated($request, $school);
        $previousLogoPath = $school->logo_path;
        $logoPath = $this->storeSchoolLogo($request);

        if ($logoPath !== null) {
            $validated['logo_path'] = $logoPath;
        }

        $school->update($validated);

        if ($logoPath !== null && $previousLogoPath && ! str_contains($previousLogoPath, '://')) {
            Storage::disk('public')->delete($previousLogoPath);
        }

        $this->audit($request, 'school.updated', "Perfil de {$school->name} actualizado.", $school);

        return to_route('dashboard.superadmin')->with('success', 'Perfil institucional actualizado.');
    }

    public function changeSchoolStatus(Request $request, School $school): RedirectResponse
    {
        $validated = $request->validate(['is_active' => ['required', 'boolean']]);
        $school->update(['is_active' => $validated['is_active']]);
        $action = $school->is_active ? 'activada' : 'suspendida';
        $this->audit($request, 'school.status_changed', "Institución {$school->name} {$action}.", $school, ['is_active' => $school->is_active]);

        return to_route('dashboard.superadmin')->with('success', "Institución {$action}.");
    }

    public function storeAdministrator(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'school_id' => ['required', 'integer', 'exists:schools,id'],
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:100', Rule::unique('users')->where(fn ($query) => $query->where('school_id', $request->integer('school_id')))],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:10', 'confirmed'],
        ]);

        $administrator = User::query()->create([
            'school_id' => $validated['school_id'],
            'name' => $validated['name'],
            'username' => $validated['username'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->audit($request, 'administrator.created', "Administrador {$administrator->username} creado.", $administrator->school, ['administrator_id' => $administrator->id]);

        return to_route('dashboard.superadmin')->with('success', 'Administrador maestro creado.');
    }

    public function resetAdministratorPassword(Request $request, User $administrator): RedirectResponse
    {
        abort_unless($administrator->role === 'admin' && $administrator->school_id !== null, 422);
        $validated = $request->validate(['password' => ['required', 'string', 'min:10', 'confirmed']]);
        $administrator->update(['password' => $validated['password']]);
        $this->audit($request, 'administrator.password_reset', "Contraseña de {$administrator->username} restablecida.", $administrator->school, ['administrator_id' => $administrator->id]);

        return to_route('dashboard.superadmin')->with('success', 'Contraseña administrativa restablecida.');
    }

    public function downloadBackup(Request $request, School $school): Response
    {
        $payload = [
            'generated_at' => now()->toIso8601String(),
            'school' => $school->toArray(),
            'users' => $school->users()->get()->toArray(),
            'courses' => $school->courses()->get()->toArray(),
            'students' => $school->students()->get()->toArray(),
            'devices' => $school->devices()->get()->toArray(),
            'attendances' => $school->attendances()->get()->toArray(),
        ];
        $this->audit($request, 'backup.downloaded', "Respaldo cifrado descargado para {$school->name}.", $school);

        return response(Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)), 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="respaldo-cifrado-'.$school->code.'-'.now()->format('Ymd-His').'.backup"',
        ]);
    }

    /** @return array<string, mixed> */
    private function schoolValidated(Request $request, ?School $school = null): array
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('schools', 'code')->ignore($school)],
            'name' => ['required', 'string', 'max:255'],
            'short_name' => ['nullable', 'string', 'max:100'],
            'tax_id' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:255'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'active_modules' => ['nullable', 'array'],
            'active_modules.*' => ['in:attendance'],
        ]);

        $validated['code'] = strtoupper($validated['code']);
        $validated['active_modules'] = $validated['active_modules'] ?? [];

        return $validated;
    }

    private function storeSchoolLogo(Request $request): ?string
    {
        if (! $request->hasFile('logo')) {
            return null;
        }

        $path = $request->file('logo')->store('school-logos', 'public');
        abort_if($path === false, 500, 'No se pudo guardar el logotipo.');

        return $path;
    }

    /** @param array<string, mixed> $context */
    private function audit(Request $request, string $event, string $description, ?School $school = null, array $context = []): void
    {
        SystemAuditLog::query()->create([
            'actor_id' => $request->session()->get('user.id'),
            'school_id' => $school?->id,
            'event' => $event,
            'description' => $description,
            'ip_address' => $request->ip(),
            'context' => $context,
        ]);
    }

    private function databaseIsAvailable(): bool
    {
        try {
            DB::connection()->getPdo();

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
