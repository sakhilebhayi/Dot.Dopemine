<?php

namespace Tests\Feature;

use App\Livewire\NotificationBell;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Generic notification bell coverage, adapted from a discontinued platform's version
 * (which exercised a billing-specific notification). Dot.Dopemine has no
 * automated notification triggers yet (see wiki.md roadmap), so this test
 * uses a small inline test notification instead.
 */
class NotificationBellTest extends TestCase
{
    use RefreshDatabase;

    /**
     * EA-7 (UX-03): nothing in Dopemine sends an in-app notification yet, so the shell no longer shows a bell that can
     * only ever say "No notifications yet". The component stays (and is tested below) for when something does.
     */
    public function test_the_shell_does_not_show_a_bell_that_has_nothing_to_show(): void
    {
        $user = User::factory()->withPersonalTeam()->create();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertDontSeeLivewire('notification-bell');
    }

    public function test_a_refresh_event_re_reads_the_list_and_never_marks_anything_read(): void
    {
        $user = User::factory()->withPersonalTeam()->create();
        $user->notify(new DopemineTestNotification('Mechanic certified'));

        Livewire::actingAs($user)->test(NotificationBell::class)->dispatch('notifications-refresh');

        $this->assertSame(1, $user->fresh()->unreadNotifications()->count());
    }

    public function test_unread_count_reflects_database_notifications(): void
    {
        $user = User::factory()->withPersonalTeam()->create();

        $user->notify(new DopemineTestNotification('Mechanic certified'));

        $this->assertDatabaseCount('notifications', 1);

        Livewire::actingAs($user)
            ->test(NotificationBell::class)
            ->assertSet('open', false)
            ->call('toggle')
            ->assertSet('open', true)
            ->assertSee('Mechanic certified');

        $this->assertEquals(1, $user->fresh()->unreadNotifications()->count());
    }

    public function test_mark_all_as_read_clears_unread_count(): void
    {
        $user = User::factory()->withPersonalTeam()->create();

        $user->notify(new DopemineTestNotification('Mechanic decertified'));

        Livewire::actingAs($user)
            ->test(NotificationBell::class)
            ->call('markAllAsRead');

        $this->assertEquals(0, $user->fresh()->unreadNotifications()->count());
    }
}

class DopemineTestNotification extends Notification
{
    public function __construct(private readonly string $title) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'message' => 'Test notification for NotificationBell coverage.',
        ];
    }
}
