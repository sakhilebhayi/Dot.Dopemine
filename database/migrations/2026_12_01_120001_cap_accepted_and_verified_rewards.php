<?php

use App\Models\RewardRule;
use Illuminate\Database\Migrations\Migration;

/**
 * EA-3 (G-01): accepted answers and verified solutions had no daily cap, so one person could be paid without limit
 * through a second account. Publishes a new version of each rule with a daily cap of 30 points (three a day), through
 * the same versioning the back-office uses: earlier awards keep pointing at the version that produced them. A rule
 * the owner has already capped is left alone. PROPOSAL value: the owner tunes it in /admin/points/rules.
 */
return new class extends Migration
{
    private const CAPS = [
        'infodot.answer.accepted' => 30,
        'infodot.solution.verified' => 30,
    ];

    public function up(): void
    {
        foreach (self::CAPS as $key => $cap) {
            $latest = RewardRule::latestVersion($key);

            if ($latest !== null && $latest->daily_cap_points === null) {
                RewardRule::revise($key, ['daily_cap_points' => $cap], 'EA-3 migration', 'Daily cap so one account cannot pay another without limit (EA-3, G-01). Proposed value; tune here.');
            }
        }
    }

    public function down(): void {}
};
