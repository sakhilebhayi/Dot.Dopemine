<?php

namespace App\Actions\Jetstream;

use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Jetstream\Contracts\DeletesTeams;
use Laravel\Jetstream\Contracts\DeletesUsers;

class DeleteUser implements DeletesUsers
{
    /**
     * Create a new action instance.
     */
    public function __construct(protected DeletesTeams $deletesTeams) {}

    /**
     * Delete the given user.
     */
    public function delete(User $user): void
    {
        DB::transaction(function () use ($user) {
            $this->deleteTeams($user);
            $user->deleteProfilePhoto();
            $user->tokens->each->delete();
            $user->delete();
        });
    }

    /**
     * Leave every team, and settle the teams the user owns (EA-4, D-01). A team that has other members is handed to the
     * longest-standing administrator among them (else the longest-standing member): they keep the deployments and outcomes they were already working with. Only a team nobody else belongs
     * to is deleted with the account. Before this, deleting an owner deleted the whole team, and with it every
     * deployment and outcome the other members had recorded.
     */
    protected function deleteTeams(User $user): void
    {
        $user->teams()->detach();

        $user->ownedTeams->each(function (Team $team) use ($user): void {
            $successor = $team->users()
                ->where('users.id', '!=', $user->id)
                ->orderByRaw("CASE WHEN team_user.role = 'admin' THEN 0 ELSE 1 END")
                ->orderBy('team_user.created_at')
                ->orderBy('team_user.id')
                ->first();

            if ($successor === null) {
                $this->deletesTeams->delete($team);

                return;
            }

            $team->users()->detach($successor->id);
            $team->forceFill(['user_id' => $successor->id, 'personal_team' => false])->save();
        });
    }
}
