<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Services\AttendanceInsightService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AttendanceInsightSettingsController extends Controller
{
    public function __invoke(Request $request, School $school, AttendanceInsightService $service): RedirectResponse
    {
        $settings = $request->validate([
            'weekly_absences' => ['required', 'integer', 'min:0', 'max:5'],
            'monthly_absences' => ['required', 'integer', 'min:0', 'max:31'],
            'yearly_absences' => ['required', 'integer', 'min:0', 'max:365'],
            'consecutive_days' => ['required', 'integer', 'min:2', 'max:30'],
            'risk_percentage' => ['required', 'integer', 'min:1', 'max:100'],
            'decline_points' => ['required', 'integer', 'min:1', 'max:100'],
            'school_year_start_month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);
        $school->update(['attendance_insight_settings' => array_map('intval', $settings)]);
        $service->generate($school, AttendanceInsightService::closedDate());

        return back()->with('success', 'Indicadores automaticos actualizados.');
    }
}
