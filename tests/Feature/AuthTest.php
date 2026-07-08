<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_is_logged_in(): void
    {
        $response = $this->postJson('/api/register', [
            'username' => 'alice',
            'password' => 'correct-horse-1',
        ]);

        $response->assertCreated()->assertJson(['username' => 'alice']);
        $this->getJson('/api/me')->assertOk()->assertJson(['username' => 'alice']);
    }

    public function test_duplicate_usernames_are_rejected(): void
    {
        User::factory()->create(['username' => 'carol']);

        $this->postJson('/api/register', [
            'username' => 'carol',
            'password' => 'password123',
        ])->assertUnprocessable();
    }

    public function test_weak_credentials_are_rejected(): void
    {
        $this->postJson('/api/register', ['username' => 'x', 'password' => 'password123'])
            ->assertUnprocessable();
        $this->postJson('/api/register', ['username' => 'dave', 'password' => 'short'])
            ->assertUnprocessable();
        $this->postJson('/api/register', ['username' => 'ev il', 'password' => 'password123'])
            ->assertUnprocessable();
    }

    public function test_password_is_stored_hashed(): void
    {
        $this->postJson('/api/register', [
            'username' => 'erin',
            'password' => 'super-secret-pw',
        ])->assertCreated();

        $hash = User::where('username', 'erin')->value('password');
        $this->assertStringNotContainsString('super-secret-pw', $hash);
        $this->assertTrue(Hash::check('super-secret-pw', $hash));
    }

    public function test_login_with_valid_and_invalid_credentials(): void
    {
        User::factory()->create(['username' => 'bob', 'password' => 'password123']);

        $this->postJson('/api/login', ['username' => 'bob', 'password' => 'wrong'])
            ->assertUnauthorized();

        $this->postJson('/api/login', ['username' => 'bob', 'password' => 'password123'])
            ->assertOk()
            ->assertJson(['username' => 'bob']);
    }

    public function test_logout_ends_the_session(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/logout')->assertOk();
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_endpoints_require_authentication(): void
    {
        $this->getJson('/api/receipts')->assertUnauthorized();
        $this->postJson('/api/receipts/1/process')->assertUnauthorized();
        $this->getJson('/api/invoices')->assertUnauthorized();
    }
}
