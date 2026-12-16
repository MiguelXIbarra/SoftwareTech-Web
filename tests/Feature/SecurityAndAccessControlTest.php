<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class SecurityAndAccessControlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('login:127.0.0.1');
    }

    public function test_client_cannot_access_administrative_console_routes(): void
    {
        $client = User::factory()->create([
            'role' => 'cliente',
            'active' => 1,
        ]);

        $response = $this->actingAs($client)->get('/console/dashboard');
        $response->assertStatus(403);

        $responseEquipo = $this->actingAs($client)->get('/console/equipo');
        $responseEquipo->assertStatus(403);
    }

    public function test_login_anti_brute_force_locks_out_after_5_failed_attempts(): void
    {
        $user = User::factory()->create([
            'email' => 'security.target@softwaretech.test',
            'password' => Hash::make('CorrectPassword123!'),
            'role' => 'empleado',
            'active' => 1,
        ]);

        for ($i = 1; $i <= 5; $i++) {
            $response = $this->post('/login', [
                'email' => $user->email,
                'password' => 'WrongPassword!',
            ]);
            if ($i < 5) {
                $response->assertSessionHasErrors('email');
            }
        }

        // 6th attempt must be locked out with HTTP 429
        $response6 = $this->post('/login', [
            'email' => $user->email,
            'password' => 'WrongPassword!',
        ]);

        $response6->assertStatus(429);
    }

    public function test_activation_link_expires_after_24_hours(): void
    {
        $user = User::factory()->create([
            'role' => 'cliente',
            'active' => 0,
            'activation_token' => 'expired_token_1234567890',
            'activation_token_expires_at' => now()->subHours(25),
        ]);

        $response = $this->get(route('portal.activate.form', $user->activation_token));
        $response->assertStatus(410);
    }

    public function test_clickup_webhook_rejects_unauthorized_hmac_signature(): void
    {
        config(['services.clickup.webhook_secret' => 'super_secret_hmac_key']);

        $payload = json_encode(['event' => 'taskUpdated', 'task_id' => '12345']);

        // Without signature or with invalid signature
        $response = $this->withHeaders([
            'X-Signature' => 'invalid_signature_hash',
            'Content-Type' => 'application/json',
        ])->post('/api/clickup/webhook', json_decode($payload, true));

        $response->assertStatus(401);
    }

    public function test_clickup_webhook_accepts_valid_hmac_signature(): void
    {
        $secret = 'super_secret_hmac_key';
        config(['services.clickup.webhook_secret' => $secret]);
        config(['services.clickup.token' => 'fake_clickup_token']);

        $rawBody = json_encode(['event' => 'taskUpdated', 'event_id' => 'evt_' . uniqid()]);
        $signature = hash_hmac('sha256', $rawBody, $secret);

        $response = $this->call(
            'POST',
            '/api/clickup/webhook',
            [],
            [],
            [],
            [
                'HTTP_X_SIGNATURE' => $signature,
                'CONTENT_TYPE' => 'application/json',
            ],
            $rawBody
        );

        // Expect 200 (processed, or ignored if list_id missing, but authenticated!)
        $response->assertStatus(200);
    }
}
