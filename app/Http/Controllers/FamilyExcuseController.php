<?php

namespace App\Http\Controllers;

use App\Models\Guardian;
use App\Models\GuardianExcuse;
use App\Services\GuardianStudentSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

class FamilyExcuseController extends Controller
{
    public function index(Request $request, GuardianStudentSyncService $sync): View
    {
        $guardian = $this->guardian($request);
        $sync->sync($guardian);
        $students = $guardian->students()->where('students.is_active', true)->whereHas('school', fn ($query) => $query->where('is_active', true))->get();
        $excuses = GuardianExcuse::query()->with('student')->where('guardian_id', $guardian->id)->whereIn('student_id', $students->modelKeys())->latest()->paginate(20);

        return view('families.excuses', compact('students', 'excuses'));
    }

    public function store(Request $request): RedirectResponse
    {
        $guardian = $this->guardian($request);
        $validated = $request->validate([
            'student_id' => ['required', 'integer'],
            'type' => ['required', 'in:ordinary,medical'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'message' => ['required', 'string', 'max:2000'],
            'certificate' => ['exclude_unless:type,medical', 'required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'voice_note' => ['required', 'file', 'min:1', 'max:2048', 'mimetypes:audio/webm,video/webm,audio/mp4,video/mp4,application/mp4,audio/mpeg,audio/x-mpeg,audio/ogg,application/ogg,audio/opus,audio/wav,audio/x-wav,audio/vnd.wave,audio/aac,audio/x-aac,audio/x-m4a,audio/3gpp,audio/flac,audio/x-flac'],
        ], [
            'voice_note.required' => 'Adjunta o graba una nota de voz.',
            'voice_note.uploaded' => 'No se pudo subir el audio. Comprueba que no supere 2 MB.',
            'voice_note.min' => 'La nota de voz está vacía o es demasiado corta.',
            'voice_note.max' => 'La nota de voz debe pesar hasta 2 MB.',
            'voice_note.mimetypes' => 'Formato de audio no admitido. Utiliza WAV, MP3, M4A, OGG, WebM, AAC o FLAC.',
        ]);
        $student = $guardian->students()->whereKey($validated['student_id'])->where('students.is_active', true)->whereHas('school', fn ($query) => $query->where('is_active', true))->firstOrFail();
        $voice = $request->file('voice_note');
        $path = $voice->store('guardian-excuses', 'local');
        abort_unless($path, 500);

        $certificatePath = null;
        try {
            $certificate = $validated['certificate'] ?? null;
            if ($certificate !== null) {
                $certificatePath = $certificate->store('guardian-excuses/certificates', 'local');
                abort_unless($certificatePath, 500);
            }
            GuardianExcuse::query()->create([
                'school_id' => $student->school_id,
                'student_id' => $student->id,
                'guardian_id' => $guardian->id,
                'type' => $validated['type'],
                'starts_on' => $validated['starts_on'],
                'message' => $validated['message'],
                'voice_path' => $path,
                'voice_mime' => $voice->getMimeType(),
                'certificate_path' => $certificatePath,
                'certificate_mime' => $certificate?->getMimeType(),
                'status' => 'pending',
            ]);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            if ($certificatePath) {
                Storage::disk('local')->delete($certificatePath);
            }
            throw $exception;
        }

        return redirect()->route('families.excuses.index')->with('success', 'Excusa enviada. Está pendiente de revisión.');
    }

    private function guardian(Request $request): Guardian
    {
        $guardian = $request->attributes->get('guardian');
        abort_unless($guardian instanceof Guardian, 401);

        return $guardian;
    }
}
