<?php

namespace App\Http\Controllers;

use App\Models\AttendanceInsightAlert;
use App\Models\Guardian;
use App\Models\Student;
use App\Services\GuardianAttendanceService;
use App\Services\GuardianStudentSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FamilyDashboardController extends Controller
{
    public function __construct(
        private readonly GuardianAttendanceService $attendanceService,
        private readonly GuardianStudentSyncService $studentSyncService,
    ) {}

    public function index(Request $request): View
    {
        $guardian = $this->guardian($request);
        $this->studentSyncService->sync($guardian);
        $students = $guardian->students()
            ->with(['school', 'course'])
            ->where('students.is_active', true)
            ->whereHas('school', fn ($query) => $query->where('is_active', true))
            ->orderBy('nombre')
            ->orderBy('apellido')
            ->get()
            ->map(function (Student $student): Student {
                $student->setAttribute('family_portal', $this->attendanceService->forStudent($student));

                return $student;
            });

        return view('families.dashboard', [
            'guardian' => $guardian,
            'students' => $students,
            'schoolAnnouncements' => $guardian->schoolAnnouncements()->with('school')->whereHas('school', fn ($query) => $query->where('is_active', true))->latest('school_announcements.created_at')->limit(2)->get(),
            'attendanceAlerts' => AttendanceInsightAlert::query()->with('student')
                ->whereIn('student_id', $students->modelKeys())
                ->where(fn ($query) => $query->whereNull('resolved_on')->orWhere('last_seen_on', '>=', today()->subDays(30)->toDateString()))
                ->latest('last_seen_on')->limit(20)->get(),
            'webPushPublicKey' => config('services.web_push.public_key'),
        ]);
    }

    public function show(Request $request, Student $student): View
    {
        $guardian = $this->guardian($request);
        $student = $this->linkedStudent($guardian, $student);

        return view('families.child', [
            'guardian' => $guardian,
            'student' => $student,
            'portal' => $this->attendanceService->forStudent($student),
            'webPushPublicKey' => config('services.web_push.public_key'),
        ]);
    }

    public function announcements(Request $request): View
    {
        $guardian = $this->guardian($request);
        $announcements = $guardian->schoolAnnouncements()->with('school')
            ->whereHas('school', fn ($query) => $query->where('is_active', true))
            ->latest('school_announcements.created_at')->paginate(20);

        return view('families.announcements', compact('announcements'));
    }

    public function activity(Request $request, Student $student): JsonResponse
    {
        $guardian = $this->guardian($request);
        $student = $this->linkedStudent($guardian, $student);

        return response()->json([
            ...$this->attendanceService->forStudent($student),
            'generated_at' => now()->toIso8601String(),
        ]);
    }

    public function manifest(): JsonResponse
    {
        return response()->json([
            'id' => route('families.home'),
            'name' => 'Asistencia · Familias',
            'short_name' => 'Familias',
            'description' => 'Asistencia escolar privada para padres y tutores.',
            'start_url' => route('families.dashboard'),
            'scope' => url('/familias/'),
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

    private function guardian(Request $request): Guardian
    {
        $guardian = $request->attributes->get('guardian');
        abort_unless($guardian instanceof Guardian, 401);

        return $guardian;
    }

    private function linkedStudent(Guardian $guardian, Student $student): Student
    {
        return $guardian->students()
            ->with(['school', 'course'])
            ->whereKey($student->id)
            ->where('students.is_active', true)
            ->firstOrFail();
    }
}
