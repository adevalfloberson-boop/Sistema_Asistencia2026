<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

class GuardianPortalController extends Controller
{
    public function show(string $token): View
    {
        $student = $this->studentForToken($token);

        return view('dashboards.guardian-portal', [
            'student' => $student,
            'portal' => $this->portalData($student),
        ]);
    }

    public function activity(string $token): JsonResponse
    {
        $student = $this->studentForToken($token);

        return response()->json([
            ...$this->portalData($student),
            'generated_at' => now()->toIso8601String(),
        ]);
    }

    public function manifest(string $token): JsonResponse
    {
        $student = $this->studentForToken($token);
        $schoolName = $student->school->short_name ?: $student->school->name;

        return response()->json([
            'id' => route('guardian.show', $token),
            'name' => "Familias · {$schoolName}",
            'short_name' => 'Familias',
            'description' => 'Asistencia escolar privada para padres y tutores.',
            'start_url' => route('guardian.show', $token),
            'scope' => url('/familia/'),
            'display' => 'standalone',
            'background_color' => '#f8fafc',
            'theme_color' => '#0f766e',
            'lang' => 'es',
            'icons' => [[
                'src' => asset('pwa/guardian-icon.svg'),
                'sizes' => 'any',
                'type' => 'image/svg+xml',
                'purpose' => 'any maskable',
            ]],
        ])->header('Content-Type', 'application/manifest+json');
    }

    public function generate(Student $student): RedirectResponse
    {
        $student->update(['guardian_portal_token' => Str::random(64)]);

        return back()->with('success', "Portal familiar activado para {$student->nombre} {$student->apellido}.");
    }

    public function revoke(Student $student): RedirectResponse
    {
        $student->update(['guardian_portal_token' => null]);

        return back()->with('success', "Portal familiar desactivado para {$student->nombre} {$student->apellido}.");
    }

    private function studentForToken(string $token): Student
    {
        return Student::query()
            ->with(['school', 'course'])
            ->where('guardian_portal_token', $token)
            ->where('is_active', true)
            ->whereHas('school', fn ($query) => $query->where('is_active', true))
            ->firstOrFail();
    }

    /** @return array{status: array{label: string, tone: string, detail: string}, today: array<int, array<string, mixed>>, recent: array<int, array<string, mixed>>, last_record_id: int|null} */
    private function portalData(Student $student): array
    {
        $todayAttendances = Attendance::query()
            ->where('student_id', $student->id)
            ->where('school_id', $student->school_id)
            ->where('is_ignored', false)
            ->whereDate('fecha_hora', today())
            ->orderBy('fecha_hora')
            ->get();
        $recentAttendances = Attendance::query()
            ->where('student_id', $student->id)
            ->where('school_id', $student->school_id)
            ->where('is_ignored', false)
            ->latest('fecha_hora')
            ->limit(12)
            ->get();
        $latest = $todayAttendances->last();

        $status = match (true) {
            $latest === null => [
                'label' => 'Sin registro hoy',
                'tone' => 'pending',
                'detail' => 'Todavía no se ha recibido una marcación.',
            ],
            $latest->tipo === 'Salida' => [
                'label' => 'Salida registrada',
                'tone' => 'departed',
                'detail' => 'Última marcación a las '.$latest->fecha_hora->format('H:i').'.',
            ],
            $latest->is_late => [
                'label' => 'Presente con tardanza',
                'tone' => 'late',
                'detail' => 'Entrada registrada a las '.$latest->fecha_hora->format('H:i').'.',
            ],
            default => [
                'label' => 'Presente',
                'tone' => 'present',
                'detail' => 'Entrada registrada a las '.$latest->fecha_hora->format('H:i').'.',
            ],
        };

        return [
            'status' => $status,
            'today' => $todayAttendances->map(fn (Attendance $attendance): array => $this->attendanceData($attendance))->all(),
            'recent' => $recentAttendances->map(fn (Attendance $attendance): array => $this->attendanceData($attendance))->all(),
            'last_record_id' => $recentAttendances->first()?->id,
        ];
    }

    /** @return array{id: int, type: string, status: string|null, date: string, time: string, datetime: string, reader: string} */
    private function attendanceData(Attendance $attendance): array
    {
        return [
            'id' => $attendance->id,
            'type' => $attendance->tipo,
            'status' => $attendance->is_late ? 'Tardanza' : $attendance->estado,
            'date' => $attendance->fecha_hora->locale('es')->isoFormat('D MMM YYYY'),
            'time' => $attendance->fecha_hora->format('H:i'),
            'datetime' => $attendance->fecha_hora->toIso8601String(),
            'reader' => $attendance->reader_name ?: 'Lector escolar',
        ];
    }
}
