<?php

namespace App\Http\Controllers;

use App\Models\Guardian;
use App\Models\GuardianPushSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FamilyPushSubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => ['required', 'url:http,https', 'max:2048'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'contentEncoding' => ['nullable', 'in:aesgcm,aes128gcm'],
        ]);
        $guardian = $this->guardian($request);
        $endpoint = $validated['endpoint'];

        GuardianPushSubscription::query()->updateOrCreate(
            ['endpoint_hash' => hash('sha256', $endpoint)],
            [
                'guardian_id' => $guardian->id,
                'endpoint' => $endpoint,
                'public_key' => $validated['keys']['p256dh'],
                'auth_token' => $validated['keys']['auth'],
                'content_encoding' => $validated['contentEncoding'] ?? 'aes128gcm',
                'user_agent' => $request->userAgent(),
                'last_used_at' => now(),
            ],
        );

        return response()->json(['subscribed' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => ['required', 'url:http,https', 'max:2048'],
        ]);
        $guardian = $this->guardian($request);

        $guardian->pushSubscriptions()
            ->where('endpoint_hash', hash('sha256', $validated['endpoint']))
            ->delete();

        return response()->json(['subscribed' => false]);
    }

    private function guardian(Request $request): Guardian
    {
        $guardian = $request->attributes->get('guardian');
        abort_unless($guardian instanceof Guardian, 401);

        return $guardian;
    }
}
