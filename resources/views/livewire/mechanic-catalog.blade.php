<div>
    <div aria-live="polite">
        @if ($statusMessage)
            <p class="cr-status" role="status">{{ $statusMessage }}</p>
        @endif
        @error('mechanic') <p class="cr-error" role="alert" style="margin:0 0 12px;">{{ $message }}</p> @enderror
    </div>

    @if ($this->canGovern() && $this->retirementCandidates->isNotEmpty())
        <section class="dot-card cr-panel" style="margin-bottom:16px; border-color:rgba(248,113,113,.45);" aria-labelledby="retire-h">
            <h2 id="retire-h" style="font-family:var(--font-display); font-size:16px; margin:0 0 4px;">Retirement candidates</h2>
            <p class="cr-muted" style="margin:0 0 8px;">The decoupling scan found these mechanics moving engagement without moving outcomes.</p>
            @foreach ($this->retirementCandidates as $candidate)
                <div style="padding:12px 0; border-top:1px solid var(--rule);" wire:key="candidate-{{ $candidate->id }}">
                    <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px;">
                        <div>
                            <strong>{{ $candidate->mechanic->name }}</strong>
                            <span class="cr-muted">coupling rate <span class="cr-figure">{{ number_format($candidate->coupling_rate * 100, 1) }}%</span> across {{ trans_choice('{1} 1 record|[2,*] :count records', $candidate->sample_size) }}</span>
                        </div>
                        <div style="display:flex; gap:8px;">
                            <button type="button" wire:click="confirmRetirementCandidate({{ $candidate->id }})" wire:confirm="Confirm retirement? This decertifies {{ $candidate->mechanic->name }}." class="dot-btn dot-btn-danger-solid">Confirm retirement</button>
                            <button type="button" wire:click="startDismissingCandidate({{ $candidate->id }})" class="dot-btn dot-btn-ghost">Dismiss</button>
                        </div>
                    </div>
                    @php($latestWellbeing = $candidate->mechanic->wellbeingObservations()->latest('window_end')->first())
                    @if ($latestWellbeing)
                        <p class="cr-muted" style="margin:6px 0 0;">Latest wellbeing observation: {{ $latestWellbeing->cohort }}, movement <span class="cr-figure">{{ $latestWellbeing->wellbeing_movement }}</span> (n=<span class="cr-figure">{{ $latestWellbeing->cohort_size }}</span>)</p>
                    @endif
                    @if ($dismissingCandidateId === $candidate->id)
                        <div style="margin-top:10px;">
                            <label for="dismissal-notes" class="cr-label">Why it should stay (required)</label>
                            <textarea id="dismissal-notes" wire:model="dismissalNotes" class="dot-input" rows="2" @error('dismissalNotes') aria-invalid="true" aria-describedby="dismissal-notes-error" @enderror></textarea>
                            @error('dismissalNotes') <div id="dismissal-notes-error" class="cr-error" role="alert">{{ $message }}</div> @enderror
                            <div style="display:flex; gap:8px; margin-top:8px;">
                                <button type="button" wire:click="confirmDismissCandidate" class="dot-btn dot-btn-ghost">Dismiss candidate</button>
                                <button type="button" wire:click="$set('dismissingCandidateId', null)" class="dot-btn dot-btn-ghost">Cancel</button>
                            </div>
                        </div>
                    @endif
                </div>
            @endforeach
        </section>
    @endif

    <div class="dot-card cr-panel" style="margin-bottom:16px; display:flex; gap:16px; flex-wrap:wrap; align-items:flex-end;">
        <div>
            <label for="filter-status" class="cr-label">Status</label>
            <select id="filter-status" wire:model.live="statusFilter" class="dot-input" style="width:auto; min-width:12rem;">
                <option value="">All statuses</option>
                @foreach ($this->statuses as $status)
                    <option value="{{ $status->value }}">{{ $status->label() }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="filter-category" class="cr-label">Category</label>
            <select id="filter-category" wire:model.live="categoryFilter" class="dot-input" style="width:auto; min-width:12rem;">
                <option value="">All categories</option>
                @foreach ($this->categories as $category)
                    <option value="{{ $category->value }}">{{ $category->label() }}</option>
                @endforeach
            </select>
        </div>
        <p class="cr-muted" style="margin:0 0 8px auto;" aria-live="polite">{{ trans_choice('{0} No mechanics|{1} 1 mechanic|[2,*] :count mechanics', $this->mechanics->count()) }}</p>
    </div>

    <div class="cr-grid" style="grid-template-columns:repeat(auto-fill, minmax(300px, 1fr));" wire:loading.class="cr-loading" wire:target="statusFilter,categoryFilter">
        @forelse ($this->mechanics as $mechanic)
            <article class="cr-panel" wire:key="mechanic-{{ $mechanic->id }}" aria-labelledby="mechanic-{{ $mechanic->id }}-h">
                <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:8px; margin-bottom:8px;">
                    <div style="min-width:0;">
                        <h2 id="mechanic-{{ $mechanic->id }}-h" style="margin:0;">{{ $mechanic->name }}</h2>
                        <code class="cr-muted" style="font-family:var(--font-mono); font-size:12px; overflow-wrap:anywhere;">{{ $mechanic->key }}</code>
                    </div>
                    <span class="dot-badge dot-badge-accent">{{ $mechanic->category->label() }}</span>
                </div>

                <p style="color:var(--text-2); margin:0 0 8px;">{{ $mechanic->description }}</p>
                <p class="cr-muted" style="margin:0 0 12px;">{{ $mechanic->category->intent() }}</p>

                <div style="display:flex; align-items:center; gap:8px 12px; flex-wrap:wrap; font-size:13px;">
                    <span class="dot-badge {{ $mechanic->status->value === 'certified' ? 'dot-badge-ok' : ($mechanic->status->value === 'decertified' ? 'dot-badge-danger' : 'dot-badge-accent') }}">{{ $mechanic->status->label() }}</span>
                    <span class="cr-muted">Acid test: {{ $mechanic->acid_test_passed ? 'passed' : 'not recorded' }}</span>
                    <span class="cr-muted">{{ trans_choice('{0} No teams use it|{1} 1 team uses it|[2,*] :count teams use it', $mechanic->active_deployments_count) }}</span>
                    @if ($mechanic->coupling_rate_computed_at)
                        <span style="color:{{ $mechanic->coupling_rate >= 0.5 ? 'var(--ok)' : 'var(--danger)' }};">Coupling <span class="cr-figure">{{ number_format($mechanic->coupling_rate * 100, 0) }}%</span></span>
                    @endif
                </div>

                <div style="display:flex; gap:8px; margin-top:14px; flex-wrap:wrap;">
                    @if ($mechanic->status->value === 'certified')
                        <button type="button" wire:click="deployToCurrentTeam({{ $mechanic->id }})" wire:loading.attr="disabled" wire:target="deployToCurrentTeam({{ $mechanic->id }})" class="dot-btn dot-btn-primary">
                            <span wire:loading.remove wire:target="deployToCurrentTeam({{ $mechanic->id }})">Deploy to my team</span>
                            <span wire:loading wire:target="deployToCurrentTeam({{ $mechanic->id }})">Deploying…</span>
                        </button>
                    @endif

                    @if ($this->canGovern())
                        @if ($mechanic->status->value === 'proposed')
                            <button type="button" wire:click="certify({{ $mechanic->id }})" @disabled(! $mechanic->acid_test_passed) @if (! $mechanic->acid_test_passed) aria-describedby="certify-hint-{{ $mechanic->id }}" @endif class="dot-btn dot-btn-ghost">Certify</button>
                            @if (! $mechanic->acid_test_passed)
                                <span id="certify-hint-{{ $mechanic->id }}" class="cr-muted" style="font-size:13px; align-self:center;">Record a passed acid test first.</span>
                            @endif
                        @endif
                        @if ($mechanic->status->value === 'certified')
                            <button type="button" wire:click="startDecertify({{ $mechanic->id }})" class="dot-btn dot-btn-danger">Decertify</button>
                        @endif
                        <button type="button" wire:click="startRecordingWellbeing({{ $mechanic->id }})" class="dot-btn dot-btn-ghost">Record wellbeing</button>
                    @endif
                </div>

                @if ($decertifyingId === $mechanic->id)
                    <div style="margin-top:12px; padding-top:12px; border-top:1px solid var(--rule);">
                        <label for="decertify-reason" class="cr-label">Why it is decertified (required; kept as an incident record)</label>
                        <textarea id="decertify-reason" wire:model="decertifyingReason" class="dot-input" rows="2" @error('decertifyingReason') aria-invalid="true" aria-describedby="decertify-reason-error" @enderror></textarea>
                        @error('decertifyingReason') <div id="decertify-reason-error" class="cr-error" role="alert">{{ $message }}</div> @enderror
                        <div style="display:flex; gap:8px; margin-top:8px;">
                            <button type="button" wire:click="confirmDecertify" class="dot-btn dot-btn-danger-solid">Decertify {{ $mechanic->name }}</button>
                            <button type="button" wire:click="$set('decertifyingId', null)" class="dot-btn dot-btn-ghost">Cancel</button>
                        </div>
                    </div>
                @endif

                @if ($recordingWellbeingId === $mechanic->id)
                    <form wire:submit="saveWellbeingObservation" style="margin-top:12px; padding-top:12px; border-top:1px solid var(--rule);" aria-label="Record a wellbeing observation for {{ $mechanic->name }}">
                        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(130px, 1fr)); gap:10px;">
                            @foreach ([
                                ['wellbeingCohort', 'Cohort', 'text', 'e.g. Dot.Projects pilot team'],
                                ['wellbeingWindowStart', 'Window start', 'date', null],
                                ['wellbeingWindowEnd', 'Window end', 'date', null],
                                ['wellbeingCohortSize', 'Cohort size (50 or more)', 'number', null],
                                ['wellbeingMovement', 'Wellbeing movement', 'text', 'e.g. 0.05'],
                            ] as [$field, $label, $type, $placeholder])
                                <div>
                                    <label for="wb-{{ $field }}" class="cr-label">{{ $label }}</label>
                                    <input id="wb-{{ $field }}" type="{{ $type }}" wire:model="{{ $field }}" @if ($placeholder) placeholder="{{ $placeholder }}" @endif class="dot-input"
                                        @error($field) aria-invalid="true" aria-describedby="wb-{{ $field }}-error" @enderror>
                                    @error($field) <div id="wb-{{ $field }}-error" class="cr-error" role="alert">{{ $message }}</div> @enderror
                                </div>
                            @endforeach
                        </div>
                        <label for="wb-notes" class="cr-label" style="margin-top:10px;">Notes (optional)</label>
                        <textarea id="wb-notes" wire:model="wellbeingNotes" class="dot-input" rows="2"></textarea>
                        <div style="display:flex; gap:8px; margin-top:10px;">
                            <button type="submit" class="dot-btn dot-btn-primary" wire:loading.attr="disabled" wire:target="saveWellbeingObservation">Save observation</button>
                            <button type="button" wire:click="cancelRecordingWellbeing" class="dot-btn dot-btn-ghost">Cancel</button>
                        </div>
                    </form>
                @endif
            </article>
        @empty
            <div class="cr-panel" style="grid-column:1/-1; text-align:center;">
                <p class="cr-muted" style="margin:0;">No mechanics match these filters. Choose "All statuses" and "All categories" to see the whole catalogue.</p>
            </div>
        @endforelse
    </div>
</div>
