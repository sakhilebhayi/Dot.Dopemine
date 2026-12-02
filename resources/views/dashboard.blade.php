@php
    /** A tabular readout: the leading zeros are dimmed and hidden from screen readers, the real value is read out. */
    $readout = function (int $value, int $width = 3): string {
        $digits = (string) $value;
        $pad = str_repeat('0', max(0, $width - strlen($digits)));

        return '<span class="cr-pad" aria-hidden="true">'.$pad.'</span><span aria-hidden="true">'.e($digits).'</span><span class="sr-only">'.e($digits).'</span>';
    };
@endphp
<x-app-layout>
    <x-slot name="header">Control room</x-slot>

    <div class="cr-page">
        <section class="cr-state" aria-labelledby="state-h">
            <h1 id="state-h" class="sr-only">What needs you</h1>
            @if ($needs === [])
                <p class="cr-state-calm"><span class="cr-lamp" aria-hidden="true"></span>Nothing needs you right now.</p>
            @else
                <ul>
                    @foreach ($needs as $need)
                        <li><a href="{{ $need['href'] }}"><span class="cr-lamp" data-tone="{{ $need['tone'] }}" aria-hidden="true"></span>{{ $need['text'] }}</a></li>
                    @endforeach
                </ul>
            @endif
        </section>

        <div class="cr-grid" style="grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));">
            <section class="cr-panel" aria-labelledby="mech-h">
                <h2 id="mech-h">Mechanics</h2>
                <ul class="cr-readouts">
                    <li><span>Certified</span><span class="cr-figure">{!! $readout($mechanics['certified']) !!}</span></li>
                    <li><span>Waiting at the ethics gate</span><span class="cr-figure">{!! $readout($mechanics['proposed']) !!}</span></li>
                    <li><span>Decertified</span><span class="cr-figure">{!! $readout($mechanics['decertified']) !!}</span></li>
                    <li><span>Active in {{ auth()->user()->currentTeam->name ?? 'your team' }}</span><span class="cr-figure">{!! $readout($mechanics['active_here']) !!}</span></li>
                </ul>
                <p style="margin:14px 0 0;"><a href="{{ route('mechanics.index') }}">Open the catalogue</a></p>
            </section>

            @if ($points !== null)
                <section class="cr-panel" aria-labelledby="points-h">
                    <h2 id="points-h">Dot Points</h2>
                    <ul class="cr-readouts">
                        <li><a href="{{ route('admin.points.redemptions') }}">Redemptions to deliver</a><span class="cr-figure">{!! $readout($points['pending_redemptions']) !!}</span></li>
                        <li><a href="{{ route('admin.points.approvals') }}">Contributions to approve</a><span class="cr-figure">{!! $readout($points['pending_approvals']) !!}</span></li>
                        <li><a href="{{ route('admin.points.abuse') }}">Awards refused by safeguards, 30 days</a><span class="cr-figure">{!! $readout($points['refusals']) !!}</span></li>
                        <li>
                            <span>Ledger</span>
                            @if ($points['ledger_ok'] === null)
                                <span class="dot-badge">Not checked yet</span>
                            @elseif ($points['ledger_ok'])
                                <span class="dot-badge dot-badge-ok">Reconciled <x-points-time :at="$points['ledger_checked_at']" /></span>
                            @else
                                <span class="dot-badge dot-badge-danger">Failed reconciliation</span>
                            @endif
                        </li>
                    </ul>
                </section>
            @endif

            <section class="cr-panel" aria-labelledby="refuse-h" style="grid-column: 1 / -1;">
                <h2 id="refuse-h">What we will not build</h2>
                <p class="cr-muted" style="margin:0 0 10px;">These metrics can never become a mechanic: the catalogue's categories are a fixed list, so none of them can even be entered.</p>
                <ul style="margin:0; padding-left:18px; list-style:disc; color:var(--text-2);">
                    @forelse ($prohibitedPatterns as $pattern)
                        <li style="margin-bottom:6px;"><strong style="color:var(--text);">{{ $pattern->pattern }}</strong>: {{ $pattern->reason }}</li>
                    @empty
                        <li>No prohibited patterns are recorded yet.</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>
</x-app-layout>
