<?php

namespace App\Http\Controllers\Admin\Points;

use App\Http\Controllers\Controller;
use App\Services\Points\AbuseSignals;
use Illuminate\Contracts\View\View;

/** Signs of points being farmed (EA-3, G-02): read-only, for an administrator to look into. Nothing here acts on its own. */
class AbuseController extends Controller
{
    public function index(AbuseSignals $signals): View
    {
        return view('admin.points.abuse', [
            'days' => AbuseSignals::WINDOW_DAYS,
            'earners' => $signals->topEarners(),
            'actors' => $signals->topActors(),
            'pairs' => $signals->oneWayPairs(),
            'rings' => $signals->rings(),
            'refusals' => $signals->refusals(),
        ]);
    }
}
