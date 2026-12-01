<?php

namespace Tests\Feature;

use App\Models\MechanicDeployment;
use App\Models\MechanicOutcome;
use App\Models\Team;
use App\Models\User;
use App\Models\WellbeingObservation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Jetstream\Contracts\DeletesUsers;
use Tests\TestCase;

/** EA-4 (D-01): deleting an account never takes other people's work with it. */
class AccountDeletionKeepsSharedDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_evidence_a_deleted_person_recorded_is_kept_without_their_name(): void
    {
        $recorder = User::factory()->withPersonalTeam()->create();
        $observation = WellbeingObservation::factory()->create(['recorded_by' => $recorder->id]);
        $outcome = MechanicOutcome::factory()->create(['recorded_by' => $recorder->id]);

        app(DeletesUsers::class)->delete($recorder);

        $this->assertNull($recorder->fresh());
        $this->assertNotNull($observation->fresh(), 'the wellbeing observation is shared ethics evidence and stays');
        $this->assertNull($observation->fresh()->recorded_by);
        $this->assertNotNull($outcome->fresh());
        $this->assertNull($outcome->fresh()->recorded_by);
    }

    public function test_a_team_with_other_members_is_handed_on_with_its_deployments(): void
    {
        $owner = User::factory()->withPersonalTeam()->create();
        $team = $owner->ownedTeams()->first();
        $member = User::factory()->withPersonalTeam()->create();
        $admin = User::factory()->withPersonalTeam()->create();
        $team->users()->attach($member, ['role' => 'editor']);
        $team->users()->attach($admin, ['role' => 'admin']);
        $deployment = MechanicDeployment::factory()->create(['team_id' => $team->id]);
        $outcome = MechanicOutcome::factory()->create(['deployment_id' => $deployment->id, 'recorded_by' => $member->id]);

        app(DeletesUsers::class)->delete($owner);

        $team = Team::find($team->id);
        $this->assertNotNull($team, 'the team survives its owner');
        $this->assertSame($admin->id, $team->user_id, 'an administrator takes over before a plain member');
        $this->assertFalse($team->users()->where('users.id', $admin->id)->exists(), 'the new owner is the owner, not also a member');
        $this->assertTrue($team->users()->where('users.id', $member->id)->exists());
        $this->assertNotNull(MechanicDeployment::withoutGlobalScopes()->find($deployment->id));
        $this->assertNotNull($outcome->fresh());
    }

    public function test_a_team_nobody_else_belongs_to_goes_with_the_account(): void
    {
        $owner = User::factory()->withPersonalTeam()->create();
        $team = $owner->ownedTeams()->first();

        app(DeletesUsers::class)->delete($owner);

        $this->assertNull(Team::find($team->id));
    }
}
