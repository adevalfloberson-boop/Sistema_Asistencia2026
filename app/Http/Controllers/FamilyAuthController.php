<?php

namespace App\Http\Controllers;

use App\Models\Guardian;
use App\Models\Student;
use App\Services\GuardianSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class FamilyAuthController extends Controller
{
    public function __construct(private readonly GuardianSessionService $guardianSession) {}

    public function landing(Request $request): View|RedirectResponse
    {
        if ($this->guardianSession->guardian($request) !== null) {
            return to_route('families.dashboard');
        }

        return view('families.welcome');
    }

    public function showRegistration(Request $request): View|RedirectResponse
    {
        if ($this->guardianSession->guardian($request) !== null) {
            return to_route('families.dashboard');
        }

        return view('families.register');
    }

    public function register(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'guardian_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'student_name' => ['required', 'string', 'max:255'],
        ]);
        $email = Str::lower(trim($validated['email']));

        if (Guardian::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages([
                'email' => 'Ya existe una cuenta familiar con este correo. Inicia sesión.',
            ]);
        }

        $student = Student::query()
            ->with('school')
            ->where('is_active', true)
            ->whereHas('school', fn ($query) => $query->where('is_active', true))
            ->where(function ($query) use ($email): void {
                $query->whereRaw('LOWER(father_email) = ?', [$email])
                    ->orWhereRaw('LOWER(mother_email) = ?', [$email]);
            })
            ->get()
            ->first(fn (Student $candidate): bool => $this->normalizeName($validated['student_name']) === $this->normalizeName("{$candidate->nombre} {$candidate->apellido}"));

        if ($student === null) {
            throw ValidationException::withMessages([
                'student_name' => 'El correo y el nombre del estudiante no coinciden con el registro de la escuela.',
            ]);
        }

        $relationship = Str::lower(trim((string) $student->father_email)) === $email ? 'father' : 'mother';
        $guardian = DB::transaction(function () use ($validated, $email, $student, $relationship): Guardian {
            $guardian = Guardian::query()->create([
                'name' => Str::squish($validated['guardian_name']),
                'email' => $email,
                'password' => $validated['password'],
                'is_active' => true,
            ]);
            $guardian->students()->attach($student->id, ['relationship' => $relationship]);

            return $guardian;
        });

        $this->guardianSession->signIn($request, $guardian);

        return to_route('families.dashboard')->with('success', 'Cuenta familiar creada correctamente.');
    }

    public function showLogin(Request $request): View|RedirectResponse
    {
        if ($this->guardianSession->guardian($request) !== null) {
            return to_route('families.dashboard');
        }

        return view('families.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);
        $guardian = Guardian::query()
            ->whereRaw('LOWER(email) = ?', [Str::lower(trim($validated['email']))])
            ->where('is_active', true)
            ->first();

        if ($guardian === null || ! Hash::check($validated['password'], $guardian->password)) {
            return back()->withErrors(['email' => 'Correo o contraseña incorrectos.'])->onlyInput('email');
        }

        $this->guardianSession->signIn($request, $guardian);

        return to_route('families.dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        $this->guardianSession->signOut($request);

        return to_route('families.login');
    }

    private function normalizeName(string $name): string
    {
        return Str::lower(Str::ascii(Str::squish($name)));
    }
}
