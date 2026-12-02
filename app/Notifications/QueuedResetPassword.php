<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * The password-reset mail, queued (EA-8, EM-03): the forgot-password form answers at once whatever the mail server is
 * doing, the queue retries a transient failure, and a send that keeps failing is kept in failed_jobs (the reset token
 * is never logged; the job holds it only until it is sent).
 */
class QueuedResetPassword extends ResetPassword implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300];
    }
}
