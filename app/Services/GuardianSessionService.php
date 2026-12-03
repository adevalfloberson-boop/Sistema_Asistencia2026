<?php

namespace App\Services;

use App\Models\Guardian;
use App\Models\GuardianDeviceToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

class GuardianSessionService
{
    public const COOKIE_NAME = 'guardian_remember';

    public function signIn(Request $request, Guardian $guardian): void
    {
        $request->session()->regenerate();
        $plainToken = Str::random(80);
        $deviceToken = $guardian->deviceTokens()->create([
            'token_hash' => hash('sha256', $plainToken),
            'device_name' => $this->deviceName((string) $request->userAgent()),
            'user_agent' => Str::limit((string) $request->userAgent(), 1000),
            'last_used_at' => now(),
            'expires_at' => now()->addYear(),
        ]);
        $request->session()->put('guardian', [
            'id' => $guardian->id,
            'name' => $guardian->name,
            'email' => $guardian->email,
            'device_token_id' => $deviceToken->id,
        ]);
        $guardian->update(['last_login_at' => now()]);

        Cookie::queue(cookie(
            self::COOKIE_NAME,
            $plainToken,
            525600,
            '/familias',
            null,
            $request->isSecure(),
            true,
            false,
            'lax',
        ));
    }

    public function guardian(Request $request): ?Guardian
    {
        $guardianId = $request->session()->get('guardian.id');

        if (is_numeric($guardianId)) {
            $guardian = Guardian::query()->whereKey((int) $guardianId)->where('is_active', true)->first();

            if ($guardian !== null) {
                return $guardian;
            }

            $request->session()->forget('guardian');
        }

        $plainToken = $request->cookie(self::COOKIE_NAME);

        if (! is_string($plainToken) || $plainToken === '') {
            return null;
        }

        $deviceToken = GuardianDeviceToken::query()
            ->with('guardian')
            ->where('token_hash', hash('sha256', $plainToken))
            ->where('expires_at', '>', now())
            ->first();

        if ($deviceToken?->guardian === null || ! $deviceToken->guardian->is_active) {
            Cookie::queue(Cookie::forget(self::COOKIE_NAME, '/familias'));

            return null;
        }

        $deviceToken->update(['last_used_at' => now()]);
        $request->session()->put('guardian', [
            'id' => $deviceToken->guardian->id,
            'name' => $deviceToken->guardian->name,
            'email' => $deviceToken->guardian->email,
            'device_token_id' => $deviceToken->id,
        ]);

        return $deviceToken->guardian;
    }

    public function signOut(Request $request): void
    {
        $deviceTokenId = $request->session()->get('guardian.device_token_id');
        $plainToken = $request->cookie(self::COOKIE_NAME);

        if (is_numeric($deviceTokenId)) {
            GuardianDeviceToken::query()->whereKey((int) $deviceTokenId)->delete();
        } elseif (is_string($plainToken) && $plainToken !== '') {
            GuardianDeviceToken::query()->where('token_hash', hash('sha256', $plainToken))->delete();
        }

        $request->session()->forget('guardian');
        $request->session()->regenerateToken();
        Cookie::queue(Cookie::forget(self::COOKIE_NAME, '/familias'));
    }

    private function deviceName(string $userAgent): string
    {
        return match (true) {
            str_contains($userAgent, 'iPhone'), str_contains($userAgent, 'iPad') => 'Dispositivo Apple',
            str_contains($userAgent, 'Android') => 'Dispositivo Android',
            str_contains($userAgent, 'Windows') => 'Computadora Windows',
            default => 'Navegador familiar',
        };
    }
}
