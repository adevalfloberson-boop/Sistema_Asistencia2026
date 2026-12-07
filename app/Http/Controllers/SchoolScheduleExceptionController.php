<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSchoolScheduleExceptionRequest;
use App\Models\School;
use App\Models\SchoolScheduleException;
use Illuminate\Http\RedirectResponse;

class SchoolScheduleExceptionController extends Controller
{
    public function store(StoreSchoolScheduleExceptionRequest $request, School $school): RedirectResponse
    {
        $validated = $request->validated();

        if ($validated['is_non_school_day']) {
            $validated['exit_time'] = null;
        }

        $school->scheduleExceptions()->updateOrCreate(['date' => $validated['date']], $validated);

        $message = $validated['is_non_school_day']
            ? 'El día sin clases fue guardado correctamente.'
            : 'La salida especial fue guardada para la fecha indicada.';

        return back()->with('success', $message);
    }

    public function destroy(School $school, SchoolScheduleException $scheduleException): RedirectResponse
    {
        abort_unless($scheduleException->school_id === $school->id, 404);

        $scheduleException->delete();

        return back()->with('success', 'La excepción del calendario fue eliminada.');
    }
}
