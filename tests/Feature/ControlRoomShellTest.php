<?php

namespace Tests\Feature;

use App\Livewire\MechanicCatalog;
use App\Models\Mechanic;
use App\Models\MechanicDeployment;
use App\Models\Redemption;
use App\Models\Reward;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** EA-7: the signed-in shell (one navigation, built assets, a state bar that says what needs you, honest feedback). */
class ControlRoomShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_shell_uses_the_built_assets_one_navigation_and_a_skip_link(): void
    {
        $user = User::factory()->withPersonalTeam()->create();

        $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringNotContainsString('cdn.tailwindcss.com', $html);
        $this->assertStringContainsString('href="#main"', $html);
        $this->assertStringContainsString('id="main"', $html);
        $this->assertSame(1, substr_count($html, 'aria-label="Main"'), 'exactly one main navigation');
        $this->assertStringContainsString('action="'.route('logout').'"', $html, 'signing out is in the shell');
        $this->assertStringContainsString('<title>Control room · Dot.Dopemine</title>', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
    }

    public function test_the_state_bar_says_nothing_needs_you_when_nothing_does(): void
    {
        $this->actingAs(User::factory()->withPersonalTeam()->create())->get(route('dashboard'))
            ->assertSee('Nothing needs you right now.');
    }

    public function test_an_administrator_is_told_what_is_waiting_and_where_to_go(): void
    {
        $admin = User::factory()->admin()->create();
        $reward = Reward::create(['key' => 'r', 'title' => 'R', 'kind' => 'billing_credit', 'price_points' => 5, 'active' => true]);
        Redemption::create(['idempotency_key' => 'k-1', 'user_uuid' => (string) Str::uuid(), 'reward_id' => $reward->id, 'points' => 5, 'status' => 'pending']);
        Mechanic::factory()->create(['status' => 'proposed']);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertSee('1 redemption is waiting to be delivered.')
            ->assertSee('1 proposed mechanic is waiting at the ethics gate.')
            ->assertSee(route('admin.points.redemptions'), false);
    }

    public function test_deploying_says_so_and_a_second_deploy_of_the_same_mechanic_is_refused(): void
    {
        $user = User::factory()->withPersonalTeam()->create();
        $mechanic = Mechanic::factory()->certified()->create(['name' => 'Milestone Recognition']);

        Livewire::actingAs($user)->test(MechanicCatalog::class)
            ->call('deployToCurrentTeam', $mechanic->id)
            ->assertSet('statusMessage', "Milestone Recognition is now deployed to {$user->currentTeam->name}. Record its outcomes under Our deployments.")
            ->call('deployToCurrentTeam', $mechanic->id)
            ->assertHasErrors('mechanic');

        $this->assertSame(1, MechanicDeployment::withoutGlobalScopes()->where('mechanic_id', $mechanic->id)->count());
    }
}
