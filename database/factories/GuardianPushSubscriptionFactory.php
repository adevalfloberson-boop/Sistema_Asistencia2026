<?php

namespace Database\Factories;

use App\Models\Guardian;
use App\Models\GuardianPushSubscription;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<GuardianPushSubscription>
 */
class GuardianPushSubscriptionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $endpoint = 'https://push.example.test/'.Str::random(48);

        return [
            'guardian_id' => Guardian::factory(),
            'endpoint_hash' => hash('sha256', $endpoint),
            'endpoint' => $endpoint,
            'public_key' => Str::random(87),
            'auth_token' => Str::random(22),
            'content_encoding' => 'aes128gcm',
            'user_agent' => 'Navegador de prueba',
            'last_used_at' => now(),
        ];
    }
}
