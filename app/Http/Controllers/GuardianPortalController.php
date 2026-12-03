<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

class GuardianPortalController extends Controller
{
    public function show(Request $request, Student $student): View
    {
        $this->ensurePortalAccess($student, $request->string('version')->toString());

        return view('dashboards.guardian-portal', [
            'student' => $student->loadMissing(['school', 'course']),
            'portal' => $this->portalData($student),
            'activityUrl' => $this->signedPortalUrl('guardian.activity', $student),
            'manifestUrl' => $this->signedPortalUrl('guardian.manifest', $student),
        ]);
    }

    public function activity(Request $request, Student $student): JsonResponse
    {
        $this->ensurePortalAccess($student, $request->string('version')->toString());

        return response()->json([
            ...$this->portalData($student),
            'generated_at' => now()->toIso8601String(),
        ]);
    }

    public function manifest(Request $request, Student $student): JsonResponse
    {
        $this->ensurePortalAccess($student, $request->string('version')->toString());
        $student->loadMissing('school');
        $schoolName = $student->school->short_name ?: $student->school->name;

        return response()->json([
            'id' => $this->signedPortalUrl('guardian.show', $student),
            'name' => "Familias · {$schoolName}",
            'short_name' => 'Familias',
            'description' => 'Asistencia escolar privada para padres y tutores.',
            'start_url' => $this->signedPortalUrl('guardian.show', $student),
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
        $this->rotatePortalVersion($student);

        return back()->with('success', "Enlace familiar renovado para {$student->nombre} {$student->apellido}.");
    }

    public function revoke(Student $student): RedirectResponse
    {
        $this->rotatePortalVersion($student);

        return back()->with('success', "El enlace familiar anterior de {$student->nombre} {$student->apellido} fue invalidado.");
    }

    public static function portalUrl(Student $student): string
    {
        return URL::signedRoute('guardian.show', [
            'student' => $student,
            'version' => self::portalVersion($student),
        ]);
    }

    private function ensurePortalAccess(Student $student, string $version): void
    {
        $student->loadMissing('school');

        abort_unless(
            $student->is_active
            && $student->school?->is_active
            && hash_equals(self::portalVersion($student), $version),
            404,
        );
    }

    private function rotatePortalVersion(Student $student): void
    {
        $nextVersionAt = ($student->updated_at ?? now())->copy()->addSecond();

        $student->forceFill(['updated_at' => $nextVersionAt])->saveQuietly();
    }

    private function signedPortalUrl(string $route, Student $student): string
    {
        return URL::signedRoute($route, [
            'student' => $student,
            'version' => self::portalVersion($student),
        ]);
    }

    private static function portalVersion(Student $student): string
    {
        return hash('sha256', $student->updated_at?->format('U.u') ?? (string) $student->getKey());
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
            $latest === null => ['label' => 'Sin registro hoy', 'tone' => 'pending', 'detail' => 'Todavía no se ha recibido una marcación.'],
            $latest->tipo === 'Salida' => ['label' => 'Salida registrada', 'tone' => 'departed', 'detail' => 'Última marcación a las '.$latest->fecha_hora->format('H:i').'.'],
            $latest->is_late => ['label' => 'Presente con tardanza', 'tone' => 'late', 'detail' => 'Entrada registrada a las '.$latest->fecha_hora->format('H:i').'.'],
            default => ['label' => 'Presente', 'tone' => 'present', 'detail' => 'Entrada registrada a las '.$latest->fecha_hora->format('H:i').'.'],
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
