<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_returns_201_with_user_shape_and_token(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Saurav',
            'email' => 'saurav@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $response->assertCreated()
            ->assertJsonStructure([
                'user' => ['id', 'name', 'email'],
                'token',
            ])
            ->assertJsonPath('user.email', 'saurav@example.com');

        $this->assertDatabaseHas('users', ['email' => 'saurav@example.com']);
    }

    public function test_register_rejects_invalid_payload(): void
    {
        $this->postJson('/api/register', [
            'name' => 'X',
            'email' => 'not-an-email',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertUnprocessable();
    }

    public function test_login_returns_200_with_token_on_valid_credentials(): void
    {
        User::factory()->create([
            'email' => 'login@example.com',
            'password' => 'secret123',
        ]);

        $this->postJson('/api/login', [
            'email' => 'login@example.com',
            'password' => 'secret123',
        ])
            ->assertOk()
            ->assertJsonStructure(['user' => ['id', 'name', 'email'], 'token']);
    }

    public function test_login_returns_401_on_invalid_credentials(): void
    {
        User::factory()->create([
            'email' => 'u@example.com',
            'password' => 'right-password',
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'u@example.com',
            'password' => 'wrong-password',
        ]);

        $response->assertUnauthorized()
            ->assertJson(['message' => 'Invalid credentials']);
    }

    public function test_logout_revokes_current_token(): void
    {
        $user = User::factory()->create();
        $plain = $user->createToken('api-token')->plainTextToken;

        $this->postJson('/api/logout', [], [
            'Authorization' => 'Bearer '.$plain,
        ])
            ->assertOk()
            ->assertJsonFragment(['message' => 'Logged out']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
