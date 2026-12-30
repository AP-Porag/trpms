<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyIntakeSecret
{
    /**
     * Only let in requests that carry the shared secret.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('services.intake.secret');
        $given = (string) $request->header('X-Intake-Secret');

        // An empty secret in .env must block everyone, not let everyone in
        if ($secret === '' || ! hash_equals($secret, $given)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized.'], 401);
        }

        return $next($request);
    }
}
