<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\GuardianPushSubscription;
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

        if ($subscriptions->isEmpty()) {
            return;
        }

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
            $payload = $this->payload($attendance);

            foreach ($subscriptions as $subscription) {
                $webPush->queueNotification($this->subscription($subscription), $payload, [
                    'topic' => 'attendance-'.$attendance->id,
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
                    $subscription->forceFill(['last_used_at' => now()])->save();

                    continue;
                }

                Log::warning('No se pudo entregar una notificación push familiar.', [
                    'attendance_id' => $attendance->id,
                    'subscription_id' => $subscription->id,
                    'reason' => Str::limit($report->getReason(), 300),
                ]);
            }
        } catch (Throwable $exception) {
            Log::error('Falló el envío de notificaciones push familiares.', [
                'attendance_id' => $attendance->id,
                'exception' => $exception::class,
            ]);
        }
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
