<?php

namespace App\Console\Commands;

use App\Models\SchoolAnnouncement;
use App\Services\GuardianPushNotificationService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

#[Signature('attendance:send-school-announcements')]
#[Description('Sends pending school announcements to subscribed family devices.')]
class SendSchoolAnnouncements extends Command
{
    public function handle(GuardianPushNotificationService $push): int
    {
        $pending = fn (Builder $query) => $query->where(function (Builder $query): void {
            $query->where('push_status', 'pending')
                ->orWhere(fn (Builder $stale) => $stale->where('push_status', 'processing')->where('processing_started_at', '<', now()->subMinutes(15)));
        });
        $announcements = $pending(SchoolAnnouncement::query())->oldest()->limit(10)->get();
        foreach ($announcements as $announcement) {
            $claimed = $pending(SchoolAnnouncement::query()->whereKey($announcement->id))
                ->update(['push_status' => 'processing', 'processing_started_at' => now()]);
            if ($claimed !== 1) {
                continue;
            }

            try {
                $result = $push->sendSchoolAnnouncement($announcement);
                $announcement->update([
                    'push_status' => $result['status'],
                    'push_sent' => $result['sent'],
                    'push_failed' => $result['failed'],
                    'processed_at' => now(),
                ]);
            } catch (Throwable $exception) {
                report($exception);
                $announcement->update(['push_status' => 'failed', 'processed_at' => now()]);
            }
        }

        return self::SUCCESS;
    }
}
