<?php

namespace Database\Factories;

use App\Models\Guardian;
use App\Models\GuardianDeviceToken;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<GuardianDeviceToken>
 */
class GuardianDeviceTokenFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'guardian_id' => Guardian::factory(),
            'token_hash' => hash('sha256', Str::random(64)),
            'device_name' => 'Navegador de prueba',
            'last_used_at' => now(),
            'expires_at' => now()->addYear(),
        ];
    }
}
