<?php

namespace App\Http\Controllers;

use App\Models\EarlyDepartureAuthorization;
use App\Models\GuardianExcuse;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Services\GuardianExcuseService;
use App\Services\GuardianPushNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PublicEarlyDepartureController extends Controller
{
    public function show(Request $request, string $token): View
    {
        $school = $this->schoolFromToken($token);
        $responsibleName = $this->responsibleName($request, $school);
        $search = trim($request->string('search')->toString());
        $tab = $request->input('tab') === 'excusas' ? 'excusas' : 'salidas';
        $pendingExcuses = GuardianExcuse::query()->where('school_id', $school->id)->where('status', 'pending')->count();
        $students = null;
        $authorizations = collect();
        $excuses = null;

        if ($tab === 'salidas') {
            $students = Student::query()
                ->with('course')
                ->where('school_id', $school->id)
                ->where('is_active', true)
                ->when($search !== '', function ($query) use ($search): void {
                    $query->where(function ($studentQuery) use ($search): void {
                        $studentQuery->where('nombre', 'like', "%{$search}%")
                            ->orWhere('apellido', 'like', "%{$search}%")
                            ->orWhere('matricula', 'like', "%{$search}%")
                            ->orWhere('id_lector', 'like', "%{$search}%");
                    });
                })
                ->orderBy('nombre')
                ->orderBy('apellido')
                ->paginate(40)
                ->withQueryString();
            $authorizations = EarlyDepartureAuthorization::query()
                ->with('student')
                ->where('school_id', $school->id)
                ->whereDate('authorized_for', today())
                ->get()
                ->keyBy('student_id');
        } else {
            $excuses = GuardianExcuse::query()->with(['student', 'guardian'])->where('school_id', $school->id)
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->latest()->paginate(15, ['*'], 'excuses_page')->withQueryString();
        }

        return view('public.early-departures', compact('school', 'students', 'authorizations', 'token', 'search', 'excuses', 'tab', 'pendingExcuses', 'responsibleName'));
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $school = $this->schoolFromToken($token);
        $validated = $request->validate([
            'student_ids' => ['required', 'array', 'min:1', 'max:100'],
            'student_ids.*' => ['required', 'integer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $studentIds = Student::query()
            ->where('school_id', $school->id)
            ->where('is_active', true)
            ->whereIn('id', array_unique($validated['student_ids']))
            ->pluck('id');
        abort_unless($studentIds->count() === count(array_unique($validated['student_ids'])), 422);

        $responsibleName = $this->responsibleName($request, $school);
        DB::transaction(function () use ($school, $studentIds, $validated, $responsibleName): void {
            foreach ($studentIds as $studentId) {
                if (EarlyDepartureAuthorization::query()->where('school_id', $school->id)->where('student_id', $studentId)->whereDate('authorized_for', today())->whereNotNull('used_at')->exists()) {
                    continue;
                }
                EarlyDepartureAuthorization::query()->updateOrCreate(
                    ['school_id' => $school->id, 'student_id' => $studentId, 'authorized_for' => today()],
                    [
                        'authorized_by_name' => $responsibleName,
                        'reason' => $validated['reason'] ?? null,
                        'attendance_id' => null,
                        'used_at' => null,
                    ],
                );
            }
        });

        return back()->with('success', $studentIds->count().' estudiante(s) autorizado(s) para salida anticipada.');
    }

    public function destroy(string $token, EarlyDepartureAuthorization $authorization): RedirectResponse
    {
        $school = $this->schoolFromToken($token);
        abort_unless($authorization->school_id === $school->id && $authorization->authorized_for->isToday(), 404);
        abort_if($authorization->used_at !== null, 422, 'La autorización ya fue utilizada.');
        $authorization->delete();

        return back()->with('success', 'Autorización retirada.');
    }

    public function reviewExcuse(Request $request, string $token, GuardianExcuse $excuse, GuardianExcuseService $service): RedirectResponse
    {
        $school = $this->schoolFromToken($token);
        abort_unless($excuse->school_id === $school->id, 404);
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'review_note' => ['nullable', 'string', 'max:1000'],
            'license_days' => [$excuse->type === 'medical' && $request->input('decision') === 'approved' ? 'required' : 'nullable', 'integer', 'min:1', 'max:365'],
        ]);
        $data['reviewer_name'] = $this->responsibleName($request, $school);
        $reviewed = $service->review($excuse, $data);
        app(GuardianPushNotificationService::class)->sendExcuseDecision($reviewed);

        return redirect()->route('public.early-departures.show', ['token' => $token, 'tab' => 'excusas'])->with('success', 'Excusa revisada correctamente.');
    }

    public function excuseAudio(string $token, GuardianExcuse $excuse): BinaryFileResponse
    {
        $school = $this->schoolFromToken($token);
        abort_unless($excuse->school_id === $school->id && Storage::disk('local')->exists($excuse->voice_path), 404);

        $mime = match ($excuse->voice_mime) {
            'audio/x-wav', 'audio/vnd.wave' => 'audio/wav',
            'audio/x-m4a', 'application/mp4' => 'audio/mp4',
            'audio/x-mpeg' => 'audio/mpeg',
            'audio/x-flac' => 'audio/flac',
            default => $excuse->voice_mime,
        };

        return response()->file(Storage::disk('local')->path($excuse->voice_path), [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function excuseCertificate(string $token, GuardianExcuse $excuse): BinaryFileResponse
    {
        $school = $this->schoolFromToken($token);
        abort_unless($excuse->school_id === $school->id && $excuse->certificate_path && Storage::disk('local')->exists($excuse->certificate_path), 404);

        return response()->file(Storage::disk('local')->path($excuse->certificate_path), [
            'Content-Type' => $excuse->certificate_mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function printExcuse(string $token, GuardianExcuse $excuse): View
    {
        $school = $this->schoolFromToken($token);
        abort_unless($excuse->school_id === $school->id, 404);
        $excuse->load('student.course');
        $printSheets = collect([[$excuse, $excuse]]);

        return view('public.excuse-print', compact('school', 'printSheets', 'token'));
    }

    public function printExcuses(Request $request, string $token): View
    {
        $school = $this->schoolFromToken($token);
        $validated = $request->validate([
            'excuse_ids' => ['required', 'array', 'min:1', 'max:100'],
            'excuse_ids.*' => ['required', 'integer', 'distinct'],
        ]);

        $excuses = GuardianExcuse::query()->with('student.course')
            ->where('school_id', $school->id)
            ->whereIn('id', $validated['excuse_ids'])
            ->get()->keyBy('id');
        abort_unless($excuses->count() === count($validated['excuse_ids']), 404);

        $selected = collect($validated['excuse_ids'])->map(fn ($id) => $excuses->get($id));
        if ($selected->count() === 1) {
            $selected->push($selected->first());
        }
        $printSheets = $selected->chunk(2);

        return view('public.excuse-print', compact('school', 'printSheets', 'token'));
    }

    private function schoolFromToken(string $token): School
    {
        return School::query()->where('early_departure_token', $token)->where('is_active', true)->firstOrFail();
    }

    private function responsibleName(Request $request, School $school): string
    {
        $user = User::query()->where('is_active', true)->find($request->session()->get('user.id'));

        if ($user && ($user->role === 'superadmin' || ($user->role === 'admin' && (int) $user->school_id === (int) $school->id))) {
            return $user->name;
        }

        return 'Encargado de autorizaciones (enlace compartido)';
    }
}
