<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline browser protections on every response (fleet baseline, R-22 Priority 5.2; same shape as InfoDot's
 * middleware). A header the route already set is left alone.
 *
 * ENFORCED now: nosniff, X-Frame-Options SAMEORIGIN, a strict-origin-when-cross-origin referrer policy, a
 * Permissions-Policy that denies the powerful features this app never uses, and HSTS on secure requests only.
 * HSTS deliberately omits includeSubDomains and preload because sibling subdomains are not all on HTTPS-only.
 *
 * The Content-Security-Policy is ENFORCED (EA-7, S-07): once the signed-in layout moved from the Tailwind Play CDN
 * script to the Vite build, every script the pages load is this app's own, so no third-party script host is allowed
 * at all. Violations are still reported to /csp-report. 'unsafe-inline' and 'unsafe-eval' stay on script-src:
 * Livewire's bundled Alpine evaluates expressions with the Function constructor and Livewire writes an inline
 * bootstrap; a nonce-based policy is the next step once Livewire's CSP build is in use.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
            'Content-Security-Policy' => $this->policy(),
        ];

        $hsts = (int) config('security.hsts_seconds', 0);

        if ($request->isSecure() && $hsts > 0) {
            $headers['Strict-Transport-Security'] = 'max-age='.$hsts;
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }

    private function policy(): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval'",
            // fonts.googleapis.com: IBM Plex (signed-in shell), Newsreader, Work Sans, Space Mono (guest pages), Material Symbols.
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
            "font-src 'self' data: https://fonts.gstatic.com",
            // images.unsplash.com: the welcome and sign-in photo. ui-avatars.com: Jetstream's default profile picture
            // (profile_photo_url) in the navigation menu, team member list and profile form.
            "img-src 'self' data: blob: https://images.unsplash.com https://ui-avatars.com",
            "connect-src 'self'",
            // Sign-in forms post to this app only; /sso/login itself is a redirect, not a form.
            "form-action 'self'",
            "frame-ancestors 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            'report-uri /csp-report',
        ]);
    }
}
