<?php

use App\Models\Guardian;
use App\Models\GuardianPushSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guardian registers a push subscription for the current device', function () {
    $guardian = Guardian::factory()->create();
    $session = ['guardian' => ['id' => $guardian->id, 'name' => $guardian->name, 'email' => $guardian->email]];
    $endpoint = 'https://updates.push.services.mozilla.com/wpush/v2/example-device';

    $this->withSession($session)
        ->postJson(route('families.push-subscriptions.store'), [
            'endpoint' => $endpoint,
            'keys' => [
                'p256dh' => str_repeat('A', 87),
                'auth' => str_repeat('B', 22),
            ],
            'contentEncoding' => 'aes128gcm',
        ])
        ->assertOk()
        ->assertJson(['subscribed' => true]);

    $subscription = GuardianPushSubscription::query()->firstOrFail();

    expect($subscription->guardian_id)->toBe($guardian->id)
        ->and($subscription->endpoint_hash)->toBe(hash('sha256', $endpoint))
        ->and($subscription->endpoint)->toBe($endpoint)
        ->and($subscription->content_encoding)->toBe('aes128gcm');
});

test('push subscription routes require a guardian session', function () {
    $this->postJson(route('families.push-subscriptions.store'), [
        'endpoint' => 'https://push.example.test/device',
        'keys' => ['p256dh' => 'key', 'auth' => 'auth'],
    ])->assertRedirect(route('families.login'));
});

test('family dashboard exposes push activation when vapid is configured', function () {
    config()->set('services.web_push.public_key', 'public-vapid-key');
    $guardian = Guardian::factory()->create();
    $session = ['guardian' => ['id' => $guardian->id, 'name' => $guardian->name, 'email' => $guardian->email]];

    $this->withSession($session)
        ->get(route('families.dashboard'))
        ->assertOk()
        ->assertSee('Activar avisos')
        ->assertSee('public-vapid-key')
        ->assertSee(asset('families-push.js'));
});

test('family service worker handles background push events', function () {
    $serviceWorker = file_get_contents(public_path('families-sw.js'));

    expect($serviceWorker)->toContain("addEventListener('push'")
        ->and($serviceWorker)->toContain('showNotification')
        ->and($serviceWorker)->toContain("addEventListener('notificationclick'");
});
