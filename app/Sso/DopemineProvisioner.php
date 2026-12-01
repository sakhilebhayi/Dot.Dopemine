<?php

namespace App\Sso;

use App\Mail\SsoClaimCodeMail;
use App\Models\User;
use Dot\SsoClient\Contracts\UserProvisioner;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Mail;

/**
 * Dopemine's side of the shared InfoDot sign-in package (packages/dot-sso-client, EA-5). Dopemine's own accounts are
 * the back-office: registration is closed, so InfoDot sign-in only ever LINKS an existing local account (by InfoDot
 * user id, by an email verified on both sides, or by the emailed claim code) and never creates one
 * (`dotsso.auto_provision` is false). It reads and writes the users table only: never a password, team, token or
 * two-factor setting.
 */
class DopemineProvisioner implements UserProvisioner
{
    public function findByUuid(string $uuid): ?Authenticatable
    {
        return User::query()->where('infodot_user_uuid', $uuid)->first();
    }

    public function findByEmail(string $email): ?Authenticatable
    {
        return User::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first();
    }

    public function uuidOf(Authenticatable $user): ?string
    {
        return $user instanceof User ? $user->infodot_user_uuid : null;
    }

    public function hasVerifiedEmail(Authenticatable $user): bool
    {
        return $user instanceof User && $user->email_verified_at !== null;
    }

    public function link(Authenticatable $user, string $uuid): void
    {
        $user->forceFill(['infodot_user_uuid' => $uuid])->save();
    }

    public function confirmEmail(Authenticatable $user): void
    {
        if ($user instanceof User && $user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }
    }

    /** Never called while `auto_provision` is false; refuses anyway, so a configuration slip cannot open registration. */
    public function create(array $claims): ?Authenticatable
    {
        return null;
    }

    public function afterSignIn(Authenticatable $user, array $claims): void {}

    public function sendClaimCode(Authenticatable $user, string $code, int $minutes): void
    {
        if ($user instanceof User) {
            Mail::to($user->email)->send(new SsoClaimCodeMail((string) $user->name, $code, $minutes));
        }
    }
}
