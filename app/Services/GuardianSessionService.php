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

    private const REMEMBER_DAYS = 400;

    private const REMEMBER_MINUTES = self::REMEMBER_DAYS * 24 * 60;

    public function signIn(Request $request, Guardian $guardian): void
    {
        $request->session()->regenerate();
        [$deviceToken, $plainToken] = $this->createDeviceToken($request, $guardian);
        $this->storeGuardianSession($request, $guardian, $deviceToken);
        $this->queueRememberCookie($request, $plainToken);
        $guardian->update(['last_login_at' => now()]);
    }

    public function guardian(Request $request): ?Guardian
    {
        $guardianId = $request->session()->get('guardian.id');

        if (is_numeric($guardianId)) {
            $guardian = Guardian::query()->whereKey((int) $guardianId)->where('is_active', true)->first();

            if ($guardian !== null) {
                if (! $request->session()->has('guardian.remember_refreshed_at')) {
                    $this->refreshPersistentAccess($request, $guardian);
                }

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

        $deviceToken->update([
            'last_used_at' => now(),
            'expires_at' => now()->addDays(self::REMEMBER_DAYS),
        ]);
        $this->storeGuardianSession($request, $deviceToken->guardian, $deviceToken);
        $this->queueRememberCookie($request, $plainToken);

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

    private function refreshPersistentAccess(Request $request, Guardian $guardian): void
    {
        $plainToken = $request->cookie(self::COOKIE_NAME);
        $deviceToken = is_string($plainToken) && $plainToken !== ''
            ? GuardianDeviceToken::query()
                ->where('guardian_id', $guardian->id)
                ->where('token_hash', hash('sha256', $plainToken))
                ->where('expires_at', '>', now())
                ->first()
            : null;

        if ($deviceToken === null) {
            [$deviceToken, $plainToken] = $this->createDeviceToken($request, $guardian);
        } else {
            $deviceToken->update([
                'last_used_at' => now(),
                'expires_at' => now()->addDays(self::REMEMBER_DAYS),
            ]);
        }

        $this->storeGuardianSession($request, $guardian, $deviceToken);
        $this->queueRememberCookie($request, $plainToken);
    }

    /** @return array{0: GuardianDeviceToken, 1: string} */
    private function createDeviceToken(Request $request, Guardian $guardian): array
    {
        $plainToken = Str::random(80);
        $deviceToken = $guardian->deviceTokens()->create([
            'token_hash' => hash('sha256', $plainToken),
            'device_name' => $this->deviceName((string) $request->userAgent()),
            'user_agent' => Str::limit((string) $request->userAgent(), 1000),
            'last_used_at' => now(),
            'expires_at' => now()->addDays(self::REMEMBER_DAYS),
        ]);

        return [$deviceToken, $plainToken];
    }

    private function storeGuardianSession(Request $request, Guardian $guardian, GuardianDeviceToken $deviceToken): void
    {
        $request->session()->put('guardian', [
            'id' => $guardian->id,
            'name' => $guardian->name,
            'email' => $guardian->email,
            'device_token_id' => $deviceToken->id,
            'remember_refreshed_at' => now()->toIso8601String(),
        ]);
    }

    private function queueRememberCookie(Request $request, string $plainToken): void
    {
        Cookie::queue(cookie(
            self::COOKIE_NAME,
            $plainToken,
            self::REMEMBER_MINUTES,
            '/familias',
            null,
            $request->isSecure(),
            true,
            false,
            'lax',
        ));
    }
}
