<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

/**
 * The old InfoDot launch door (`/auth/ecosystem`), retired in EA-5 (F-01). It redeemed a Sanctum handoff token from
 * this app's own token table, which nothing ever writes to (Dopemine has its own database and issues no tokens), so it
 * could never sign anyone in; it was dead attack surface. Sign-in from InfoDot is now the shared OIDC package
 * (packages/dot-sso-client, `/sso/login`). Any request here, GET or POST, is sent to the sign-in page, which goes to
 * InfoDot once DOTSSO_ENABLED is on. Nothing in the request is read: a token in it is neither used nor echoed.
 */
class EcosystemAuthController extends Controller
{
    public function legacy(): RedirectResponse
    {
        return redirect()->to('/login', 303);
    }

    public function handle(): RedirectResponse
    {
        return $this->legacy();
    }
}
