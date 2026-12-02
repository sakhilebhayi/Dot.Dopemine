<div class="dot-card">
    @if ($this->deployments->isEmpty())
        <p class="cr-panel" style="margin:0;">This team has not deployed a mechanic yet. Choose one in the <a href="{{ route('mechanics.index') }}">mechanic catalogue</a>.</p>
    @else
    <div class="cr-scroll" role="region" aria-labelledby="deployments-caption" tabindex="0">
        <table class="cr-table" style="min-width:44rem;" wire:loading.class="cr-loading">
            <caption id="deployments-caption" class="sr-only">Mechanics deployed to this team</caption>
            <thead>
                <tr>
                    <th scope="col">Mechanic</th>
                    <th scope="col">Category</th>
                    <th scope="col">Status</th>
                    <th scope="col">Started</th>
                    <th scope="col">Retired</th>
                    <th scope="col"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($this->deployments as $deployment)
                    <tr wire:key="deployment-{{ $deployment->id }}">
                        <td class="cr-strong">{{ $deployment->mechanic->name }}</td>
                        <td><span class="dot-badge dot-badge-accent">{{ $deployment->mechanic->category->label() }}</span></td>
                        <td>
                            <span class="dot-badge {{ $deployment->status->value === 'active' ? 'dot-badge-ok' : '' }}">{{ $deployment->status->label() }}</span>
                        </td>
                        <td><time datetime="{{ $deployment->started_at->toDateString() }}">{{ $deployment->started_at->format('j M Y') }}</time></td>
                        <td>@if ($deployment->retired_at)<time datetime="{{ $deployment->retired_at->toDateString() }}">{{ $deployment->retired_at->format('j M Y') }}</time>@else<span aria-label="Not retired">&mdash;</span>@endif</td>
                        <td style="text-align:right; white-space:nowrap;">
                            @if ($deployment->status->value === 'active')
                                <button type="button" wire:click="startRecordingOutcome({{ $deployment->id }})" class="dot-btn dot-btn-ghost">
                                    Record outcome<span class="sr-only"> for {{ $deployment->mechanic->name }}</span>
                                </button>
                                <button type="button" wire:click="retire({{ $deployment->id }})" wire:confirm="Retire {{ $deployment->mechanic->name }} for this team? Recorded outcomes are kept." wire:loading.attr="disabled" class="dot-btn dot-btn-danger">
                                    Retire<span class="sr-only"> {{ $deployment->mechanic->name }}</span>
                                </button>
                            @endif
                        </td>
                    </tr>
                    @if ($recordingOutcomeId === $deployment->id)
                        <tr>
                            <td colspan="6" style="background:var(--panel-sunken);">
                                <form wire:submit="saveOutcome" aria-label="Record an outcome for {{ $deployment->mechanic->name }}">
                                    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:12px;">
                                        @foreach ([
                                            ['outcomePeriodStart', 'Period start', 'date', null],
                                            ['outcomePeriodEnd', 'Period end', 'date', null],
                                            ['outcomeEngagementMovement', 'Engagement movement', 'text', 'e.g. 0.15'],
                                            ['outcomeOutcomeMovement', 'Outcome movement', 'text', 'e.g. -0.02'],
                                        ] as [$field, $label, $type, $placeholder])
                                            <div>
                                                <label for="outcome-{{ $field }}" class="cr-label">{{ $label }}</label>
                                                <input id="outcome-{{ $field }}" type="{{ $type }}" wire:model="{{ $field }}" @if ($placeholder) placeholder="{{ $placeholder }}" inputmode="decimal" @endif class="dot-input"
                                                    @error($field) aria-invalid="true" aria-describedby="outcome-{{ $field }}-error" @enderror>
                                                @error($field) <div id="outcome-{{ $field }}-error" class="cr-error" role="alert">{{ $message }}</div> @enderror
                                            </div>
                                        @endforeach
                                    </div>
                                    <label for="outcome-notes" class="cr-label" style="margin-top:12px;">Notes (optional)</label>
                                    <textarea id="outcome-notes" wire:model="outcomeNotes" class="dot-input" rows="2"></textarea>
                                    <div style="display:flex; gap:8px; margin-top:12px;">
                                        <button type="submit" class="dot-btn dot-btn-primary" wire:loading.attr="disabled" wire:target="saveOutcome">
                                            <span wire:loading.remove wire:target="saveOutcome">Save outcome</span>
                                            <span wire:loading wire:target="saveOutcome">Saving…</span>
                                        </button>
                                        <button type="button" wire:click="cancelRecordingOutcome" class="dot-btn dot-btn-ghost">Cancel</button>
                                    </div>
                                </form>
                            </td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>
