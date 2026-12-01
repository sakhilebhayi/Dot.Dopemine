<x-points-admin section="abuse" title="Abuse signals"
    intro="Patterns that farming leaves in the ledger over the last {{ $days }} days. Nothing here acts on its own: look into a case, and if it is abuse, reverse the awards through the platform. People are shown by their InfoDot account id.">
    <div class="pa-card">
        <h2>Safeguards that refused an award</h2>
        @if ($refusals === [])
            <p class="pa-muted" style="margin:0;">No award was refused by a cap, pair decay or an approver limit in this period.</p>
        @else
            <ul>
                @foreach (['daily_cap' => 'Daily cap reached', 'pair_limited' => 'Two accounts rewarding each other', 'actor_limited' => 'Approver past their daily limit'] as $code => $label)
                    @isset($refusals[$code])<li>{{ $label }}: <strong>{{ $refusals[$code] }}</strong></li>@endisset
                @endforeach
            </ul>
        @endif
    </div>

    @foreach ([
        ['rings', 'Rings of three', 'Three accounts that each paid the next. Pair decay only sees two accounts at a time, so a ring is never reduced.', ['First', 'Second', 'Third']],
        ['pairs', 'One account repeatedly paying the same author', 'Three or more awards from the same person to the same author, never the other way. A real asker can look like this; so does a second account.', ['Paid by', 'Author', 'Awards', 'Points']],
        ['actors', 'Who caused the most awards', 'Accepting, verifying or approving. Back-office approvals are not included.', ['Account', 'Awards', 'Points', 'Different authors']],
        ['earners', 'Top earners', 'Points awarded in the period, before any spending.', ['Account', 'Points', 'Awards']],
    ] as [$var, $heading, $note, $columns])
        <div class="pa-card">
            <h2>{{ $heading }}</h2>
            <p class="pa-muted">{{ $note }}</p>
            @if (${$var}->isEmpty())
                <p class="pa-muted" style="margin:0;">Nothing in this period.</p>
            @else
                <div class="pa-scroll" role="region" aria-label="{{ $heading }}" tabindex="0">
                    <table class="pa-table">
                        <caption class="sr-only">{{ $heading }}</caption>
                        <thead><tr>@foreach ($columns as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead>
                        <tbody>
                        @foreach (${$var} as $row)
                            <tr>
                                @switch($var)
                                    @case('rings') @foreach ($row as $uuid)<td class="pa-mono">{{ $uuid }}</td>@endforeach @break
                                    @case('pairs') <td class="pa-mono">{{ $row['actor'] }}</td><td class="pa-mono">{{ $row['author'] }}</td><td>{{ $row['awards'] }}</td><td>{{ $row['points'] }}</td> @break
                                    @case('actors') <td class="pa-mono">{{ $row['actor'] }}</td><td>{{ $row['awards'] }}</td><td>{{ $row['points'] }}</td><td>{{ $row['authors'] }}</td> @break
                                    @default <td class="pa-mono"><a href="{{ route('admin.points.ledger', ['user' => $row->user_uuid]) }}">{{ $row->user_uuid }}</a></td><td>{{ $row->points }}</td><td>{{ $row->awards }}</td>
                                @endswitch
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endforeach
</x-points-admin>
