<?php

namespace App\Http\Middleware;

use App\Services\GuardianSessionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateGuardian
{
    public function __construct(private readonly GuardianSessionService $guardianSession) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $guardian = $this->guardianSession->guardian($request);

        if ($guardian === null) {
            return redirect()->guest(route('families.login'));
        }

        $request->attributes->set('guardian', $guardian);

        return $next($request);
    }
}
