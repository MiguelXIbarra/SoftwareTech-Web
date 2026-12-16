<?php

namespace Tests\Feature;

use App\Models\Milestone;
use App\Models\Project;
use App\Models\User;
use App\Models\WebhookLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_stripe_webhook_rejects_invalid_signature(): void
    {
        config(['services.stripe.webhook_secret' => 'whsec_test_secret_123']);

        $payload = json_encode(['id' => 'evt_test_1', 'type' => 'checkout.session.completed']);

        $response = $this->call(
            'POST',
            route('webhooks.stripe'),
            [],
            [],
            [],
            [
                'HTTP_STRIPE_SIGNATURE' => 't=123456,v1=invalid_sig',
                'CONTENT_TYPE' => 'application/json',
            ],
            $payload
        );

        $response->assertStatus(401);
    }

    public function test_stripe_webhook_processes_paid_checkout_session_with_valid_signature(): void
    {
        $secret = 'whsec_test_secret_stripe_live';
        config(['services.stripe.webhook_secret' => $secret]);

        $client = User::factory()->create(['role' => 'cliente', 'active' => 1]);
        $project = Project::create([
            'nombre' => 'App eCommerce',
            'modulo' => 'Core Web',
            'user_id' => $client->id,
            'currency' => 'MXN',
        ]);

        $milestone = Milestone::create([
            'project_id' => $project->id,
            'name' => 'Fase 01 Prototipo',
            'cost' => 10000,
            'currency' => 'MXN',
            'due_date' => now()->addDays(10),
            'status' => 'pending',
            'is_paid' => false,
        ]);

        $eventId = 'evt_test_stripe_' . uniqid();
        $payloadArray = [
            'id' => $eventId,
            'type' => 'checkout.session.completed',
            'data' => [
                'object' => [
                    'id' => 'cs_test_' . uniqid(),
                    'payment_intent' => 'pi_test_' . uniqid(),
                    'payment_status' => 'paid',
                    'amount_total' => 1000000, // 10,000.00 MXN in cents
                    'currency' => 'mxn',
                    'metadata' => [
                        'milestone_id' => (string) $milestone->id,
                    ],
                ],
            ],
        ];

        $rawBody = json_encode($payloadArray);
        $timestamp = time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$rawBody}", $secret);
        $header = "t={$timestamp},v1={$signature}";

        $response = $this->call(
            'POST',
            route('webhooks.stripe'),
            [],
            [],
            [],
            [
                'HTTP_STRIPE_SIGNATURE' => $header,
                'CONTENT_TYPE' => 'application/json',
            ],
            $rawBody
        );

        $response->assertStatus(200)
            ->assertJson(['status' => 'success']);

        $milestone->refresh();
        $this->assertTrue($milestone->is_paid);
        $this->assertEquals('Liquidado', $milestone->status);

        $this->assertDatabaseHas('webhook_logs', [
            'provider' => 'stripe',
            'event_id' => $eventId,
            'status' => 'success',
        ]);
    }
}
