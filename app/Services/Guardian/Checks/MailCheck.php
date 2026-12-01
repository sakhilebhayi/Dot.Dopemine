<?php

namespace App\Services\Guardian\Checks;

use App\Services\Guardian\CheckResult;
use App\Services\Guardian\Contracts\GuardianCheck;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whether mail can leave this app at all (EA-8, EM-02): a `log` or `array` mailer in production means password resets,
 * invitations and sign-in claim codes reach nobody. Also reports queued mail that failed (failed_jobs) and how much
 * is waiting, so a stuck worker shows. Counts and the mailer's name only; never an address or a payload.
 */
class MailCheck implements GuardianCheck
{
    public function key(): string
    {
        return 'mail';
    }

    public function run(): CheckResult
    {
        $mailer = (string) config('mail.default');
        $metrics = [
            'mailer' => $mailer,
            'queued_jobs' => Schema::hasTable('jobs') ? DB::table('jobs')->count() : null,
            'failed_jobs' => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : null,
        ];

        if (in_array($mailer, ['log', 'array'], true)) {
            return CheckResult::warning("The mailer is '{$mailer}': no email leaves this app.", $metrics);
        }

        if (($metrics['failed_jobs'] ?? 0) > 0) {
            return CheckResult::warning('Some queued jobs failed; see failed_jobs.', $metrics);
        }

        return CheckResult::healthy('Mail is configured.', $metrics);
    }
}
