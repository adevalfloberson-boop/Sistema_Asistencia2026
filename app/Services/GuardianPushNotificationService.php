<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceInsightAlert;
use App\Models\GuardianExcuse;
use App\Models\GuardianPushSubscription;
use App\Models\SchoolAnnouncement;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use JsonException;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

class GuardianPushNotificationService
{
    public function sendFor(Attendance $attendance): void
    {
        if (! $this->isConfigured()) {
            return;
        }

        $attendance->loadMissing('student.guardians.pushSubscriptions');
        $student = $attendance->student;

        if ($student === null) {
            return;
        }

        $subscriptions = $student->guardians
            ->flatMap(fn ($guardian) => $guardian->pushSubscriptions)
            ->unique('endpoint_hash')
            ->values();

        $this->deliver($subscriptions, $this->payload($attendance), 'attendance-'.$attendance->id);
    }

    public function sendExcuseDecision(GuardianExcuse $excuse): void
    {
        if (! $this->isConfigured() || ! $excuse->guardian->is_active) {
            return;
        }

        $payload = json_encode([
            'title' => $excuse->status === 'approved' ? 'Excusa aprobada' : 'Excusa rechazada',
            'body' => 'Consulta el estado de tu excusa en la app familiar.',
            'tag' => 'excuse-'.$excuse->id,
            'url' => route('families.excuses.index'),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $this->deliver($excuse->guardian->pushSubscriptions, $payload, 'excuse-'.$excuse->id);
    }

    public function sendInsightAlert(AttendanceInsightAlert $alert): void
    {
        if (! $this->isConfigured()) {
            return;
        }

        $student = $alert->student;
        $subscriptions = $student->guardians()->where('guardians.is_active', true)
            ->with('pushSubscriptions')->get()->flatMap->pushSubscriptions->unique('endpoint_hash')->values();
        $payload = json_encode([
            'title' => $alert->label(),
            'body' => trim($student->nombre.' '.$student->apellido).' · '.$alert->days.' días escolares consecutivos. Consulta el aviso en la aplicación.',
            'tag' => 'attendance-alert-'.$alert->id,
            'url' => route('families.dashboard').'#avisos-asistencia',
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $this->deliver($subscriptions, $payload, 'attendance-alert-'.$alert->id);
    }

    /** @return array{status: string, sent: int, failed: int} */
    public function sendSchoolAnnouncement(SchoolAnnouncement $announcement): array
    {
        $subscriptions = $announcement->recipients()->where('guardians.is_active', true)
            ->with('pushSubscriptions')->get()->flatMap->pushSubscriptions->unique('endpoint_hash')->values();
        if ($subscriptions->isEmpty()) {
            return ['status' => 'no_devices', 'sent' => 0, 'failed' => 0];
        }
        if (! $this->isConfigured()) {
            return ['status' => 'unavailable', 'sent' => 0, 'failed' => 0];
        }

        $payload = json_encode([
            'title' => $announcement->title,
            'body' => Str::limit($announcement->message, 220),
            'tag' => 'school-announcement-'.$announcement->id,
            'url' => route('families.announcements.index'),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $this->deliver($subscriptions, $payload, 'school-announcement-'.$announcement->id);
    }

    /** @return array{status: string, sent: int, failed: int} */
    private function deliver(Collection $subscriptions, string $payload, string $topic): array
    {
        if ($subscriptions->isEmpty()) {
            return ['status' => 'no_devices', 'sent' => 0, 'failed' => 0];
        }

        $sent = 0;
        try {
            $webPush = new WebPush([
                'VAPID' => [
                    'subject' => config('services.web_push.subject'),
                    'publicKey' => config('services.web_push.public_key'),
                    'privateKey' => config('services.web_push.private_key'),
                ],
            ], [
                'TTL' => 86400,
                'urgency' => 'high',
            ]);
            $webPush->setReuseVAPIDHeaders(true);

            foreach ($subscriptions as $subscription) {
                $webPush->queueNotification($this->subscription($subscription), $payload, [
                    'topic' => $topic,
                ]);
            }

            foreach ($webPush->flush() as $report) {
                $subscription = $subscriptions->firstWhere('endpoint_hash', hash('sha256', $report->getEndpoint()));

                if (! $subscription instanceof GuardianPushSubscription) {
                    continue;
                }

                if ($report->isSubscriptionExpired()) {
                    $subscription->delete();

                    continue;
                }

                if ($report->isSuccess()) {
                    $sent++;
                    $subscription->forceFill(['last_used_at' => now()])->save();

                    continue;
                }

                Log::warning('No se pudo entregar una notificación push familiar.', [
                    'topic' => $topic,
                    'subscription_id' => $subscription->id,
                    'reason' => Str::limit($report->getReason(), 300),
                ]);
            }
        } catch (Throwable $exception) {
            Log::error('Falló el envío de notificaciones push familiares.', [
                'topic' => $topic,
                'exception' => $exception::class,
            ]);
        }

        $failed = max(0, $subscriptions->count() - $sent);

        return [
            'status' => $failed === 0 ? 'sent' : ($sent > 0 ? 'partial' : 'failed'),
            'sent' => $sent,
            'failed' => $failed,
        ];
    }

    private function isConfigured(): bool
    {
        return filled(config('services.web_push.subject'))
            && filled(config('services.web_push.public_key'))
            && filled(config('services.web_push.private_key'));
    }

    /**
     * @throws JsonException
     */
    private function payload(Attendance $attendance): string
    {
        $student = $attendance->student;
        $type = $attendance->is_early_departure ? 'Salida anticipada' : $attendance->tipo;

        return json_encode([
            'title' => $type.' registrada',
            'body' => trim($student->nombre.' '.$student->apellido).' · '.$attendance->fecha_hora->format('h:i A'),
            'icon' => asset('pwa/guardian-icon.svg'),
            'badge' => asset('pwa/guardian-icon.svg'),
            'tag' => 'attendance-'.$attendance->id,
            'url' => route('families.children.show', $student),
            'attendanceId' => $attendance->id,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function subscription(GuardianPushSubscription $subscription): Subscription
    {
        return Subscription::create([
            'endpoint' => $subscription->endpoint,
            'publicKey' => $subscription->public_key,
            'authToken' => $subscription->auth_token,
            'contentEncoding' => $subscription->content_encoding,
        ]);
    }
}
