<?php

namespace Tests\Feature;

use App\Actions\Jetstream\InviteTeamMember;
use App\Models\User;
use App\Notifications\QueuedResetPassword;
use App\Support\EssentialCron;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Laravel\Jetstream\Mail\TeamInvitation;
use Tests\TestCase;

/** EA-8 (EM-01, EM-03): account mail goes through the queue, and the queue has a worker even under the cron order. */
class QueuedMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_team_invitation_is_queued_not_sent_inside_the_request(): void
    {
        Mail::fake();
        $owner = User::factory()->withPersonalTeam()->create();

        app(InviteTeamMember::class)->invite($owner, $owner->currentTeam, 'new.member@example.test', 'editor');

        Mail::assertQueued(TeamInvitation::class, fn ($mail) => $mail->hasTo('new.member@example.test'));
        Mail::assertNothingSent();
        $this->assertDatabaseHas('team_invitations', ['email' => 'new.member@example.test']);
    }

    public function test_a_password_reset_mail_is_queued(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHasNoErrors();

        Notification::assertSentTo($user, QueuedResetPassword::class);
        $this->assertInstanceOf(ShouldQueue::class, new QueuedResetPassword('t'));
    }

    public function test_the_queue_worker_is_scheduled_and_kept_under_the_essential_only_cron_order(): void
    {
        config(['dot_cron.essential_only' => true]);
        $schedule = app(Schedule::class);
        EssentialCron::apply($schedule);

        $worker = collect($schedule->events())->first(fn ($event) => str_contains((string) $event->command, 'queue:work'));

        $this->assertNotNull($worker, 'a queue worker is scheduled');
        $this->assertTrue(EssentialCron::isEssential($worker));
        $this->assertTrue($worker->filtersPass($this->app), 'the worker runs while the cron order is in force');
        $this->assertStringContainsString('--stop-when-empty', (string) $worker->command);
    }

    public function test_guardian_warns_when_mail_goes_nowhere(): void
    {
        config(['guardian.token' => 'g-token', 'mail.default' => 'log']);

        $this->getJson('/guardian/health', ['Authorization' => 'Bearer g-token'])->assertOk()
            ->assertJsonPath('checks.mail.status', 'warning')
            ->assertJsonPath('checks.mail.metrics.mailer', 'log');

        config(['mail.default' => 'smtp']);
        $this->getJson('/guardian/health', ['Authorization' => 'Bearer g-token'])->assertJsonPath('checks.mail.status', 'healthy');
    }
}
