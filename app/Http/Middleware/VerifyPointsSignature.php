<?php

namespace App\Http\Middleware;

use App\Services\Points\IngestSignature;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The signature and permission check for every server-to-server points endpoint (see IngestSignature for the scheme).
 *
 * The calling platform is the one whose secret signed the request, never a field in it. It must also hold the
 * capability the route names (`award`, `spend`, `read`, `pull`; config `points.ingest.capabilities`), so a platform
 * that may only award can never spend or read anyone's history. The platform is handed on as the request attribute
 * `points_platform`.
 */
class VerifyPointsSignature
{
    public const PLATFORM_ATTRIBUTE = 'points_platform';

    public function handle(Request $request, Closure $next, string $capability = 'read'): Response
    {
        foreach ((array) config('points.ingest.secrets') as $platform => $secret) {
            if (IngestSignature::valid($request, (string) $secret, (string) $platform)) {
                if (! in_array($capability, (array) config('points.ingest.capabilities.'.$platform, []), true)) {
                    return response()->json(['code' => 'forbidden_capability', 'message' => 'This platform may not do this.'], 403);
                }

                $request->attributes->set(self::PLATFORM_ATTRIBUTE, (string) $platform);

                return $next($request);
            }
        }

        return response()->json(['code' => 'invalid_signature', 'message' => 'Invalid signature.'], 401);
    }
}
