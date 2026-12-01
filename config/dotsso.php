<?php

use App\Sso\DopemineProvisioner;

/*
 * Dot.Dopemine's choices for the shared InfoDot sign-in package (packages/dot-sso-client, EA-5). Everything else,
 * including DOTSSO_ENABLED (default false: nothing changes until the host .env turns it on), comes from the package's
 * defaults and the host .env.
 */
return [
    'provisioner' => DopemineProvisioner::class,

    // Dopemine's accounts are the back-office and registration is closed: InfoDot sign-in links existing accounts only.
    'auto_provision' => false,

    // Signed-in routes use `auth:sanctum`, which switches the default guard to `sanctum`; name the session guard.
    'guard' => 'web',

    'landing' => '/dashboard',

    'deep_link' => [
        'allow' => ['#^/#'],
        'deny' => ['#^/(sso|login|register|logout|forgot-password|reset-password|auth|oauth|two-factor-challenge|user/confirm|api|broadcasting|livewire|csp-report|up|guardian)(/|\?|$)#i'],
    ],

    'allow_paths' => [],
];
