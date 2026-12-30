<?php

namespace App\Http\Controllers;

use App\Models\Guardian;
use App\Models\School;
use App\Models\SchoolAnnouncement;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SchoolAnnouncementController extends Controller
{
    public function store(Request $request, School $school): RedirectResponse
    {
        abort_unless($school->is_active, 404);
        $user = User::query()->where('is_active', true)->findOrFail((int) $request->session()->get('user.id'));
        abort_unless($user->role === 'superadmin' || ($user->role === 'admin' && (int) $user->school_id === (int) $school->id), 403);

        $data = $request->validate([
            'request_id' => ['required', 'uuid'],
            'title' => ['required', 'string', 'max:100'],
            'message' => ['required', 'string', 'max:1000'],
            'audience' => ['required', 'in:school,courses'],
            'course_ids' => ['exclude_unless:audience,courses', 'required', 'array', 'min:1', 'max:100'],
            'course_ids.*' => ['required', 'integer', 'distinct', Rule::exists('courses', 'id')->where('school_id', $school->id)->where('is_active', true)],
        ]);
        $courses = $school->courses()->whereIn('id', $data['course_ids'] ?? [])->orderBy('name')->get();
        if ($data['audience'] === 'courses' && $courses->count() !== count($data['course_ids'])) {
            throw ValidationException::withMessages(['course_ids' => 'Selecciona cursos activos del centro.']);
        }

        $announcement = DB::transaction(function () use ($school, $user, $data, $courses): SchoolAnnouncement {
            $announcement = SchoolAnnouncement::query()->firstOrCreate(
                ['school_id' => $school->id, 'request_id' => $data['request_id']],
                [
                    'created_by' => $user->id,
                    'created_by_name' => $user->name,
                    'title' => $data['title'],
                    'message' => $data['message'],
                    'course_ids' => $courses->modelKeys(),
                    'course_names' => $courses->pluck('name')->all(),
                ],
            );

            if ($announcement->wasRecentlyCreated) {
                $recipientIds = Guardian::query()->where('guardians.is_active', true)
                    ->whereHas('students', function ($query) use ($school, $courses): void {
                        $query->where('students.school_id', $school->id)->where('students.is_active', true);
                        if ($courses->isNotEmpty()) {
                            $query->where(function ($studentQuery) use ($courses): void {
                                $studentQuery->whereIn('students.course_id', $courses->modelKeys())
                                    ->orWhere(fn ($legacy) => $legacy->whereNull('students.course_id')->whereIn('students.curso', $courses->pluck('name')));
                            });
                        }
                    })->pluck('guardians.id');
                foreach ($recipientIds->chunk(500) as $ids) {
                    $announcement->recipients()->attach($ids->all());
                }
                $announcement->update([
                    'recipient_count' => $recipientIds->count(),
                    'push_status' => $recipientIds->isEmpty() ? 'no_recipients' : 'pending',
                    'processed_at' => $recipientIds->isEmpty() ? now() : null,
                ]);
            }

            return $announcement;
        });

        return redirect()->route('dashboard.admin.page', ['page' => 'announcements', 'school_id' => $school->id])
            ->with('success', 'Aviso publicado en la app para '.$announcement->recipient_count.' familia(s).');
    }
}
