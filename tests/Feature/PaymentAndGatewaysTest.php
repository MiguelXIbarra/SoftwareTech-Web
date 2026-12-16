<?php

namespace Tests\Feature;

use App\Http\Controllers\PaymentController;
use App\Models\ActivityLog;
use App\Models\Asset;
use App\Models\Milestone;
use App\Models\Payment;
use App\Models\Project;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentAndGatewaysTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_factor_authentication_challenge_and_verification(): void
    {
        $secret = TwoFactorService::generateSecretKey();
        $user = User::factory()->create([
            'email' => 'dev.2fa@softwaretech.test',
            'password' => Hash::make('SecretPass123!'),
            'role' => 'empleado',
            'active' => 1,
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
        ]);

        // Step 1: Login password check redirects to 2FA challenge
        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'SecretPass123!',
        ]);

        $response->assertRedirect(route('two-factor.login'));
        $this->assertGuest();

        // Step 2: Invalid TOTP code is rejected
        $challengeResponse = $this->withSession(['login.id' => $user->id])
            ->post(route('two-factor.verify'), ['code' => '000000']);

        $challengeResponse->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_client_can_approve_milestone_and_signs_off(): void
    {
        $client = User::factory()->create(['role' => 'cliente', 'active' => 1]);
        $project = Project::create([
            'nombre' => 'Sistema Alpha',
            'modulo' => 'Core Web',
            'user_id' => $client->id,
            'estado' => 'En Desarrollo',
            'progreso' => 50,
            'currency' => 'MXN',
        ]);

        $milestone = Milestone::create([
            'project_id' => $project->id,
            'name' => 'Entregable Sprint 1',
            'cost' => 15000,
            'currency' => 'MXN',
            'due_date' => now()->addDays(14),
            'status' => 'pending',
            'approval_status' => 'in_review',
        ]);

        $response = $this->actingAs($client)->post(route('portal.milestones.approve', $milestone->id), [
            'approval_notes' => 'Aprobado formalmente conforme a los requerimientos.',
        ]);

        $response->assertSessionHas('success');

        $milestone->refresh();
        $this->assertEquals('approved', $milestone->approval_status);
        $this->assertEquals($client->id, $milestone->approved_by);
        $this->assertNotNull($milestone->approved_at);

        $this->assertDatabaseHas('activity_logs', [
            'project_id' => $project->id,
            'action' => 'milestone_approved',
        ]);
    }

    public function test_client_can_request_milestone_changes(): void
    {
        $client = User::factory()->create(['role' => 'cliente', 'active' => 1]);
        $project = Project::create([
            'nombre' => 'Sistema Beta',
            'modulo' => 'API Backend',
            'user_id' => $client->id,
            'estado' => 'En Desarrollo',
            'progreso' => 30,
            'currency' => 'MXN',
        ]);

        $milestone = Milestone::create([
            'project_id' => $project->id,
            'name' => 'Fase 02 Core API',
            'cost' => 20000,
            'currency' => 'MXN',
            'due_date' => now()->addDays(20),
            'status' => 'pending',
        ]);

        $response = $this->actingAs($client)->post(route('portal.milestones.requestChanges', $milestone->id), [
            'feedback_changes' => 'Se requiere ajustar el formato de salida JSON del endpoint de catálogo.',
        ]);

        $response->assertSessionHas('info');

        $milestone->refresh();
        $this->assertEquals('changes_requested', $milestone->approval_status);
        $this->assertStringContainsString('ajustar el formato', $milestone->feedback_changes);

        $this->assertDatabaseHas('activity_logs', [
            'project_id' => $project->id,
            'action' => 'milestone_changes_requested',
        ]);
    }

    public function test_uploading_spei_receipt_stores_asset_and_computes_sha256(): void
    {
        Storage::fake('public');

        $client = User::factory()->create(['role' => 'cliente', 'active' => 1]);
        $project = Project::create([
            'nombre' => 'Portal Corporativo',
            'modulo' => 'B2B Client Portal',
            'user_id' => $client->id,
            'currency' => 'MXN',
        ]);

        $milestone = Milestone::create([
            'project_id' => $project->id,
            'name' => 'Anticipo 50%',
            'cost' => 18000,
            'currency' => 'MXN',
            'due_date' => now()->addDays(7),
            'status' => 'pending',
        ]);

        $file = UploadedFile::fake()->create('comprobante_spei.pdf', 150, 'application/pdf');

        $response = $this->actingAs($client)->post(route('portal.milestones.comprobante', $milestone->id), [
            'comprobante' => $file,
        ]);

        $response->assertSessionHas('success');

        $asset = Asset::where('assetable_id', $milestone->id)
            ->where('assetable_type', Milestone::class)
            ->first();

        $this->assertNotNull($asset);
        $this->assertEquals(64, strlen($asset->sha256));
        $this->assertEquals('Comprobante de Pago', $asset->tipo);
        Storage::disk('public')->assertExists($asset->path);
    }

    public function test_settle_milestone_payment_is_idempotent_and_creates_records(): void
    {
        $client = User::factory()->create(['role' => 'cliente', 'active' => 1]);
        $project = Project::create([
            'nombre' => 'App Finanzas',
            'modulo' => 'Payment Core',
            'user_id' => $client->id,
            'currency' => 'MXN',
        ]);

        $milestone = Milestone::create([
            'project_id' => $project->id,
            'name' => 'Finiquito 50%',
            'cost' => 25000,
            'currency' => 'MXN',
            'due_date' => now()->addDays(30),
            'is_paid' => false,
            'status' => 'pending',
        ]);

        $txnId = 'TXN-STRIPE-TEST-999';

        // First settlement call
        $payment1 = PaymentController::settleMilestonePayment(
            $milestone,
            'stripe',
            'stripe_card',
            $txnId,
            25000,
            'MXN',
            'cs_test_session_id',
            ['env' => 'test'],
            $client->id
        );

        $milestone->refresh();
        $this->assertTrue($milestone->is_paid);
        $this->assertEquals('Liquidado', $milestone->status);
        $this->assertEquals(1, Payment::where('transaction_id', $txnId)->count());

        // Duplicate settlement call with same transaction ID must return same payment without duplicates
        $payment2 = PaymentController::settleMilestonePayment(
            $milestone,
            'stripe',
            'stripe_card',
            $txnId,
            25000,
            'MXN',
            'cs_test_session_id',
            ['env' => 'test'],
            $client->id
        );

        $this->assertEquals($payment1->id, $payment2->id);
        $this->assertEquals(1, Payment::where('transaction_id', $txnId)->count());
    }

    public function test_lead_capture_form_persists_lead(): void
    {
        $payload = [
            'empresa' => 'Industrias Acme S.A.',
            'email' => 'contacto@acme.test',
            'asunto' => 'Desarrollo de Plataforma Web B2B',
            'mensaje' => 'Requerimos cotización para un sistema con 2FA y pasarelas de pago.',
        ];

        $response = $this->postJson(route('contacto.store'), $payload);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('leads', [
            'email' => 'contacto@acme.test',
            'empresa' => 'Industrias Acme S.A.',
        ]);
    }
}
