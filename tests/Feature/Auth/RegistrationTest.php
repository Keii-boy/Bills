<?php

namespace Tests\Feature\Auth;

use App\Models\Invitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Registration is by invite only since release prep R1; InvitationTest covers every refusal. */
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered()
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register_with_an_invite()
    {
        $token = Invitation::issue('test@example.com', 7);

        $response = $this->post('/register', [
            'name' => 'Test User',
            'invite' => $token,
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }
}
