<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PaymentController;
use App\Models\Milestone;
use App\Models\WebhookLog;
use App\Services\PaymentGatewayService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaymentWebhookController extends Controller
{
    /**
     * Procesa eventos webhook de Stripe con verificación HMAC y control de idempotencia.
     */
    public function handleStripe(Request $request, PaymentGatewayService $gateways)
    {
        $rawBody = $request->getContent();
        $signatureHeader = $request->header('Stripe-Signature');
        $webhookSecret = (string) config('services.stripe.webhook_secret');

        if ($webhookSecret === '') {
            Log::error('Stripe webhook rechazado: STRIPE_WEBHOOK_SECRET no está configurado.');
            return response()->json(['error' => 'Webhook secret no configurado.'], 500);
        }

        if (!$gateways->verifyStripeWebhookSignature($rawBody, $signatureHeader, $webhookSecret)) {
            Log::warning('Intento de webhook Stripe con firma inválida.');
            return response()->json(['error' => 'Firma de Stripe no válida.'], 401);
        }

        $payload = json_decode($rawBody, true) ?: [];
        $eventId = $payload['id'] ?? md5($rawBody);
        $eventType = $payload['type'] ?? 'unknown';

        $alreadyProcessed = WebhookLog::where('provider', 'stripe')
            ->where('event_id', $eventId)
            ->where('status', 'success')
            ->first();

        if ($alreadyProcessed) {
            return response()->json(['status' => 'already_processed', 'log_id' => $alreadyProcessed->id], 200);
        }

        $object = $payload['data']['object'] ?? [];
        $milestoneId = $object['metadata']['milestone_id'] ?? $object['client_reference_id'] ?? null;
        $milestone = $milestoneId ? Milestone::with('project.user')->find($milestoneId) : null;

        $log = WebhookLog::create([
            'provider' => 'stripe',
            'event_id' => $eventId,
            'event_type' => $eventType,
            'project_id' => $milestone?->project_id,
            'payload' => $payload,
            'status' => 'pending',
            'attempts' => 1,
        ]);

        if ($eventType === 'checkout.session.completed' && ($object['payment_status'] ?? '') === 'paid') {
            if (!$milestone) {
                $log->update([
                    'status' => 'ignored',
                    'error_message' => 'Hito no encontrado para el evento Stripe.',
                    'processed_at' => now(),
                ]);
                return response()->json(['status' => 'ignored', 'log_id' => $log->id], 200);
            }

            $transactionId = (string) ($object['payment_intent'] ?? $object['id'] ?? $eventId);
            $amount = isset($object['amount_total']) ? ((float) $object['amount_total'] / 100) : (float) $milestone->cost;
            $currency = strtoupper((string) ($object['currency'] ?? $milestone->currency ?? 'MXN'));

            PaymentController::settleMilestonePayment(
                $milestone,
                'stripe',
                'stripe_card',
                $transactionId,
                $amount,
                $currency,
                $object['id'] ?? null,
                $object
            );

            $log->update(['status' => 'success', 'processed_at' => now()]);
            return response()->json(['status' => 'success', 'log_id' => $log->id], 200);
        }

        $log->update(['status' => 'ignored', 'processed_at' => now()]);
        return response()->json(['status' => 'ignored', 'log_id' => $log->id], 200);
    }

    /**
     * Procesa eventos webhook de PayPal verificando firma oficial e idempotencia.
     */
    public function handlePayPal(Request $request, PaymentGatewayService $gateways)
    {
        $rawBody = $request->getContent();
        $payload = json_decode($rawBody, true) ?: [];

        if (empty(config('services.paypal.webhook_id'))) {
            Log::error('PayPal webhook rechazado: PAYPAL_WEBHOOK_ID no está configurado.');
            return response()->json(['error' => 'Webhook ID de PayPal no configurado.'], 500);
        }

        if (!$gateways->verifyPayPalWebhookSignature($request->headers->all(), $payload)) {
            Log::warning('Intento de webhook PayPal con firma inválida.');
            return response()->json(['error' => 'Firma de PayPal no válida.'], 401);
        }

        $eventId = $payload['id'] ?? md5($rawBody);
        $eventType = $payload['event_type'] ?? 'unknown';

        $alreadyProcessed = WebhookLog::where('provider', 'paypal')
            ->where('event_id', $eventId)
            ->where('status', 'success')
            ->first();

        if ($alreadyProcessed) {
            return response()->json(['status' => 'already_processed', 'log_id' => $alreadyProcessed->id], 200);
        }

        $resource = $payload['resource'] ?? [];
        $milestoneId = $resource['custom_id'] ?? null;
        $milestone = $milestoneId ? Milestone::with('project.user')->find($milestoneId) : null;

        $log = WebhookLog::create([
            'provider' => 'paypal',
            'event_id' => $eventId,
            'event_type' => $eventType,
            'project_id' => $milestone?->project_id,
            'payload' => $payload,
            'status' => 'pending',
            'attempts' => 1,
        ]);

        if ($eventType === 'PAYMENT.CAPTURE.COMPLETED' && strtoupper((string) ($resource['status'] ?? '')) === 'COMPLETED') {
            if (!$milestone) {
                $log->update([
                    'status' => 'ignored',
                    'error_message' => 'Hito no encontrado para el evento PayPal.',
                    'processed_at' => now(),
                ]);
                return response()->json(['status' => 'ignored', 'log_id' => $log->id], 200);
            }

            $transactionId = (string) ($resource['id'] ?? $eventId);
            $amount = isset($resource['amount']['value']) ? (float) $resource['amount']['value'] : (float) $milestone->cost;
            $currency = strtoupper((string) ($resource['amount']['currency_code'] ?? $milestone->currency ?? 'MXN'));
            $orderRef = $resource['supplementary_data']['related_ids']['order_id'] ?? null;

            PaymentController::settleMilestonePayment(
                $milestone,
                'paypal',
                'paypal',
                $transactionId,
                $amount,
                $currency,
                $orderRef,
                $resource
            );

            $log->update(['status' => 'success', 'processed_at' => now()]);
            return response()->json(['status' => 'success', 'log_id' => $log->id], 200);
        }

        $log->update(['status' => 'ignored', 'processed_at' => now()]);
        return response()->json(['status' => 'ignored', 'log_id' => $log->id], 200);
    }
}
