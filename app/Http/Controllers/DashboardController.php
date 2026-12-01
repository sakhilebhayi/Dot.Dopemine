<?php

namespace App\Http\Controllers;

use App\Enums\MechanicStatus;
use App\Models\Contribution;
use App\Models\Mechanic;
use App\Models\MechanicDeployment;
use App\Models\ProhibitedMetricPattern;
use App\Models\Redemption;
use App\Services\Points\AbuseSignals;
use App\Services\Points\LedgerReconciler;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;

/**
 * The control room (EA-7, UX-04): what needs a person now, said in words first, then the readouts. Points figures are
 * for Dot Points administrators only; everyone sees their team's mechanics.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $mechanics = [
            'certified' => Mechanic::where('status', MechanicStatus::Certified->value)->count(),
            'proposed' => Mechanic::where('status', MechanicStatus::Proposed->value)->count(),
            'decertified' => Mechanic::where('status', MechanicStatus::Decertified->value)->count(),
            // MechanicDeployment's team scope already limits this to the signed-in person's current team.
            'active_here' => MechanicDeployment::where('status', 'active')->count(),
        ];

        $points = null;
        if (Gate::allows('manage-points')) {
            $ledger = Cache::get(LedgerReconciler::CACHE_KEY);
            $points = [
                'pending_redemptions' => Redemption::where('status', 'pending')->count(),
                'pending_approvals' => Contribution::where('status', 'pending_approval')->count(),
                'ledger_ok' => is_array($ledger) ? (bool) $ledger['ok'] : null,
                'ledger_checked_at' => is_array($ledger) ? Carbon::parse($ledger['checked_at']) : null,
                'refusals' => array_sum(app(AbuseSignals::class)->refusals()),
            ];
        }

        return view('dashboard', [
            'mechanics' => $mechanics,
            'points' => $points,
            'needs' => $this->needs($mechanics, $points),
            'prohibitedPatterns' => ProhibitedMetricPattern::orderBy('pattern')->get(),
        ]);
    }

    /**
     * The state bar: each thing waiting for someone, as a sentence with where to go. Empty means nothing needs you.
     *
     * @param  array<string, int>  $mechanics
     * @param  array<string, mixed>|null  $points
     * @return list<array{text: string, href: string, tone: string}>
     */
    private function needs(array $mechanics, ?array $points): array
    {
        $needs = [];

        if ($points !== null) {
            if ($points['ledger_ok'] === false) {
                $needs[] = ['text' => 'The points ledger failed its last reconciliation.', 'href' => route('admin.points.ledger'), 'tone' => 'danger'];
            }
            if ($points['pending_redemptions'] > 0) {
                $needs[] = ['text' => trans_choice('{1} 1 redemption is waiting to be delivered.|[2,*] :count redemptions are waiting to be delivered.', $points['pending_redemptions']), 'href' => route('admin.points.redemptions'), 'tone' => 'signal'];
            }
            if ($points['pending_approvals'] > 0) {
                $needs[] = ['text' => trans_choice('{1} 1 contribution is waiting for approval.|[2,*] :count contributions are waiting for approval.', $points['pending_approvals']), 'href' => route('admin.points.approvals'), 'tone' => 'signal'];
            }
        }

        if ($mechanics['proposed'] > 0) {
            $needs[] = ['text' => trans_choice('{1} 1 proposed mechanic is waiting at the ethics gate.|[2,*] :count proposed mechanics are waiting at the ethics gate.', $mechanics['proposed']), 'href' => route('mechanics.index'), 'tone' => 'signal'];
        }

        return $needs;
    }
}
