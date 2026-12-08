<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_creates_user_and_returns_a_working_token(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Ada', 'email' => 'Ada@Example.com', 'password' => 'secret-pass',
        ])->assertCreated()
            ->assertJsonPath('data.user.email', 'ada@example.com') // stored lowercase
            ->assertJsonMissingPath('data.user.password');

        $this->assertDatabaseHas('users', ['email' => 'ada@example.com']);
        // The password is stored hashed, never as typed.
        $this->assertNotSame('secret-pass', User::first()->password);

        $this->withToken($response->json('data.token'))
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.name', 'Ada');
    }

    public function test_register_rejects_duplicate_email_and_short_password(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->postJson('/api/auth/register', ['name' => 'X', 'email' => 'TAKEN@example.com', 'password' => 'long-enough'])
            ->assertStatus(422)->assertJsonValidationErrors('email');

        $this->postJson('/api/auth/register', ['name' => 'X', 'email' => 'new@example.com', 'password' => 'short'])
            ->assertStatus(422)->assertJsonValidationErrors('password');
    }

    public function test_login_with_correct_password_returns_token(): void
    {
        User::factory()->create(['email' => 'ada@example.com', 'password' => 'secret-pass']);

        $this->postJson('/api/auth/login', ['email' => 'ada@example.com', 'password' => 'secret-pass'])
            ->assertOk()
            ->assertJsonStructure(['data' => ['token', 'user' => ['id', 'name', 'email']]]);
    }

    public function test_login_with_wrong_password_fails_without_a_token(): void
    {
        User::factory()->create(['email' => 'ada@example.com', 'password' => 'secret-pass']);

        $this->postJson('/api/auth/login', ['email' => 'ada@example.com', 'password' => 'wrong-pass'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email')
            ->assertJsonMissingPath('data.token');

        // An unknown email gives the same answer, so the API doesn't reveal who has an account.
        $this->postJson('/api/auth/login', ['email' => 'nobody@example.com', 'password' => 'whatever1'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_protected_routes_return_401_without_a_token(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
        $this->getJson('/api/orders')->assertUnauthorized();
        $this->postJson('/api/auth/logout')->assertUnauthorized();

        // A made-up token is rejected too.
        $this->withToken('1|not-a-real-token')->getJson('/api/orders')->assertUnauthorized();
    }

    public function test_orders_only_lists_the_signed_in_users_orders(): void
    {
        $mine = User::factory()->create();
        $other = User::factory()->create();
        foreach ([$mine, $other] as $user) {
            $user->orders()->create(['status' => 'pending', 'total_cents' => 1000, 'expires_at' => now()->addMinutes(15)]);
        }

        $token = $mine->createToken('t')->plainTextToken;

        $this->withToken($token)->getJson('/api/orders')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_logout_invalidates_the_token(): void
    {
        $token = User::factory()->create()->createToken('t')->plainTextToken;

        $this->withToken($token)->getJson('/api/me')->assertOk();
        $this->withToken($token)->postJson('/api/auth/logout')->assertNoContent();

        // Sanctum caches the user inside one test's app instance; clear it to behave like a fresh request.
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/auth/login', ['email' => 'a@example.com', 'password' => 'x'])->assertStatus(422);
        }

        $this->postJson('/api/auth/login', ['email' => 'a@example.com', 'password' => 'x'])->assertStatus(429);
    }
}
