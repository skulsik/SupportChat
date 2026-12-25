<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeaders([
            'Origin' => 'http://localhost:3000',
            'Referer' => 'http://localhost:3000/',
            'Accept' => 'application/json',
        ]);
    }

    public function test_user_can_login_with_valid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'customer@example.com',
            'password' => 'CorrectPassword123!',
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'customer@example.com',
            'password' => 'CorrectPassword123!',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.email', 'customer@example.com')
            ->assertJsonPath('data.user.role', User::ROLE_CUSTOMER)
            ->assertJsonMissingPath('data.user.password');

        $this->assertAuthenticatedAs($user);
    }

    public function test_user_cannot_login_with_invalid_password(): void
    {
        User::factory()->create([
            'email' => 'customer@example.com',
            'password' => 'CorrectPassword123!',
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'customer@example.com',
            'password' => 'WrongPassword123!',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertGuest();
    }

    public function test_login_requires_email_and_password(): void
    {
        $response = $this->postJson('/api/login', []);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'email',
                'password',
            ]);

        $this->assertGuest();
    }

    public function test_guest_cannot_access_current_user_endpoint(): void
    {
        $this->getJson('/api/user')
            ->assertUnauthorized();
    }

    public function test_api_returns_401_without_accept_json_header(): void
    {
        $this->get('/api/tickets', [
            'Origin' => 'http://localhost:3000',
            'Referer' => 'http://localhost:3000/',
        ])
            ->assertUnauthorized()
            ->assertJson([
                'message' => 'Unauthenticated.',
            ]);
    }

    public function test_authenticated_user_can_get_own_profile(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.email', $user->email)
            ->assertJsonPath('data.user.role', User::ROLE_CUSTOMER)
            ->assertJsonMissingPath('data.user.password');
    }

    public function test_authenticated_user_can_logout(): void
    {
        User::factory()->create([
            'email' => 'logout@example.com',
            'password' => 'CorrectPassword123!',
        ]);

        $this->postJson('/api/login', [
            'email' => 'logout@example.com',
            'password' => 'CorrectPassword123!',
        ])->assertOk();

        $this->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('data.user.email', 'logout@example.com');

        $this->postJson('/api/logout')
            ->assertNoContent();

        // Simulate a fresh PHP request: PHPUnit reuses the application instance.
        Auth::forgetGuards();

        $this->getJson('/api/user')
            ->assertUnauthorized();
    }

    public function test_login_is_rate_limited(): void
    {
        User::factory()->create([
            'email' => 'customer@example.com',
            'password' => 'CorrectPassword123!',
        ]);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/login', [
                'email' => 'customer@example.com',
                'password' => 'WrongPassword123!',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/login', [
            'email' => 'customer@example.com',
            'password' => 'WrongPassword123!',
        ])->assertTooManyRequests();
    }
}
