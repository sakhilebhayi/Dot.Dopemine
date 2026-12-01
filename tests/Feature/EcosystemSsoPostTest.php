<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * EA-5 (F-01): the old `/auth/ecosystem` token door is retired. Whatever arrives there, it signs nobody in, reads no
 * token and echoes nothing; it sends the visitor to the sign-in page (InfoDot OIDC once DOTSSO_ENABLED is on).
 */
class EcosystemSsoPostTest extends TestCase
{
    use RefreshDatabase;

    private function token(User $user): string
    {
        $plain = Str::random(40);
        $id = DB::table('personal_access_tokens')->insertGetId([
            'tokenable_type' => User::class, 'tokenable_id' => $user->getKey(), 'name' => 'ecosystem-handoff',
            'token' => hash('sha256', $plain), 'abilities' => json_encode(['ecosystem:read']),
            'expires_at' => now()->addMinute(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id.'|'.$plain;
    }

    public function test_a_post_with_even_a_valid_looking_token_signs_nobody_in_and_spends_nothing(): void
    {
        $user = User::factory()->create();
        $token = $this->token($user);

        $response = $this->post('/auth/ecosystem', ['token' => $token], ['Origin' => 'https://infodot.co.za']);

        $response->assertRedirect('/login');
        $this->assertGuest();
        $this->assertStringNotContainsString($token, (string) $response->headers->get('Location'));
        $this->assertSame(1, DB::table('personal_access_tokens')->count(), 'the token is not read, so not spent');
    }

    public function test_an_old_get_link_goes_to_the_sign_in_page(): void
    {
        $user = User::factory()->create();
        $token = $this->token($user);

        $this->get('/auth/ecosystem?token='.urlencode($token))->assertRedirect('/login');
        $this->assertGuest();
    }
}
