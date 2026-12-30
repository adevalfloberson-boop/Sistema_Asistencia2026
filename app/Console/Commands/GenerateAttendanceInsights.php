<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\AttendanceInsightService;
use Carbon\Carbon;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('attendance:generate-insights {--date= : Date to evaluate in Y-m-d format} {--school= : School ID}')]
#[Description('Generates automatic attendance risk reports and family alerts.')]
class GenerateAttendanceInsights extends Command
{
    public function handle(AttendanceInsightService $service): int
    {
        $closedDate = AttendanceInsightService::closedDate();
        $date = $this->option('date') ? Carbon::parse($this->option('date'))->startOfDay() : $closedDate;
        if ($date->gt($closedDate)) {
            $this->error('The selected school day has not ended.');

            return self::FAILURE;
        }

        $total = 0;
        School::query()->where('is_active', true)
            ->when($this->option('school'), fn ($query, $id) => $query->whereKey($id))
            ->each(function (School $school) use ($service, $date, $closedDate, &$total): void {
                $total += $service->generate($school, $date, $date->eq($closedDate));
            });

        $this->info("Attendance insights generated for {$total} students, {$date->toDateString()}.");

        return self::SUCCESS;
    }
}
