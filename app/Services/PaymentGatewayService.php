<?php

namespace App\Services;

use App\Models\Milestone;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PaymentGatewayService
{
    public function isStripeConfigured(): bool
    {
        return !empty(config('services.stripe.secret'));
    }

    public function isPayPalConfigured(): bool
    {
        return !empty(config('services.paypal.client_id'))
            && !empty(config('services.paypal.client_secret'));
    }

    protected function paypalBaseUrl(): string
    {
        $mode = strtolower((string) config('services.paypal.mode', 'sandbox'));

        return $mode === 'live'
            ? 'https://api-m.paypal.com'
            : 'https://api-m.sandbox.paypal.com';
    }

    /**
     * Crea una Checkout Session en Stripe para liquidar un hito.
     */
    public function createStripeCheckoutSession(Milestone $milestone, string $successUrl, string $cancelUrl): array
    {
        $secret = config('services.stripe.secret');
        if (empty($secret)) {
            throw new \RuntimeException('Stripe no está configurado en las variables de entorno.');
        }

        $currency = strtolower($milestone->currency ?: 'MXN');
        $unitAmount = (int) round(((float) $milestone->cost) * 100);
        if ($unitAmount <= 0) {
            throw new \RuntimeException('El monto del hito debe ser mayor a cero para procesarse en Stripe.');
        }

        $projectName = $milestone->project->nombre ?? 'Proyecto ST-Web';
        $customerEmail = $milestone->project->user->email ?? null;

        $payload = [
            'mode' => 'payment',
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'client_reference_id' => (string) $milestone->id,
            'payment_method_types[0]' => 'card',
            'line_items[0][price_data][currency]' => $currency,
            'line_items[0][price_data][unit_amount]' => $unitAmount,
            'line_items[0][price_data][product_data][name]' => "Hito: {$milestone->name}",
            'line_items[0][price_data][product_data][description]' => "Liquidación de entregable - {$projectName}",
            'line_items[0][quantity]' => 1,
            'metadata[milestone_id]' => (string) $milestone->id,
            'metadata[project_id]' => (string) $milestone->project_id,
        ];

        if (!empty($customerEmail)) {
            $payload['customer_email'] = $customerEmail;
        }

        $response = Http::withToken($secret)
            ->asForm()
            ->timeout(15)
            ->post('https://api.stripe.com/v1/checkout/sessions', $payload);

        if (!$response->successful()) {
            $err = $response->json('error.message') ?? $response->body();
            Log::error('Stripe Checkout Error: ' . $err);
            throw new \RuntimeException('No se pudo iniciar la sesión de pago en Stripe: ' . $err);
        }

        $data = $response->json();

        return [
            'id' => $data['id'] ?? null,
            'url' => $data['url'] ?? null,
            'payment_intent' => $data['payment_intent'] ?? null,
        ];
    }

    /**
     * Consulta una Checkout Session de Stripe para verificar su estado real de pago.
     */
    public function retrieveStripeCheckoutSession(string $sessionId): array
    {
        $secret = config('services.stripe.secret');
        if (empty($secret)) {
            throw new \RuntimeException('Stripe no está configurado.');
        }

        $response = Http::withToken($secret)
            ->timeout(15)
            ->get("https://api.stripe.com/v1/checkout/sessions/{$sessionId}");

        if (!$response->successful()) {
            $err = $response->json('error.message') ?? $response->body();
            throw new \RuntimeException('No se pudo verificar la sesión en Stripe: ' . $err);
        }

        return $response->json();
    }

    /**
     * Verifica la firma HMAC SHA-256 del header Stripe-Signature.
     */
    public function verifyStripeWebhookSignature(string $payload, ?string $signatureHeader, string $webhookSecret, int $toleranceSeconds = 300): bool
    {
        if (empty($signatureHeader) || empty($webhookSecret)) {
            return false;
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $signatureHeader) as $part) {
            $pair = explode('=', trim($part), 2);
            if (count($pair) !== 2) {
                continue;
            }
            if ($pair[0] === 't') {
                $timestamp = (int) $pair[1];
            } elseif ($pair[0] === 'v1') {
                $signatures[] = $pair[1];
            }
        }

        if (!$timestamp || empty($signatures)) {
            return false;
        }

        if (abs(time() - $timestamp) > $toleranceSeconds) {
            return false;
        }

        $signedPayload = "{$timestamp}.{$payload}";
        $expectedSignature = hash_hmac('sha256', $signedPayload, $webhookSecret);

        foreach ($signatures as $sig) {
            if (hash_equals($expectedSignature, $sig)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Obtiene un Access Token OAuth2 de PayPal.
     */
    public function getPayPalAccessToken(): string
    {
        $clientId = config('services.paypal.client_id');
        $clientSecret = config('services.paypal.client_secret');

        if (empty($clientId) || empty($clientSecret)) {
            throw new \RuntimeException('PayPal no está configurado en las variables de entorno.');
        }

        $response = Http::withBasicAuth($clientId, $clientSecret)
            ->asForm()
            ->timeout(15)
            ->post($this->paypalBaseUrl() . '/v1/oauth2/token', [
                'grant_type' => 'client_credentials',
            ]);

        if (!$response->successful()) {
            $err = $response->json('error_description') ?? $response->body();
            Log::error('PayPal Auth Error: ' . $err);
            throw new \RuntimeException('No se pudo autenticar con PayPal: ' . $err);
        }

        return (string) $response->json('access_token');
    }

    /**
     * Crea una orden de cobro en PayPal Orders API v2 y devuelve el link de aprobación.
     */
    public function createPayPalOrder(Milestone $milestone, string $returnUrl, string $cancelUrl): array
    {
        $amountValue = number_format((float) $milestone->cost, 2, '.', '');
        if ((float) $amountValue <= 0) {
            throw new \RuntimeException('El monto del hito debe ser mayor a cero para procesarse en PayPal.');
        }

        $currency = strtoupper($milestone->currency ?: 'MXN');
        $projectName = $milestone->project->nombre ?? 'Proyecto ST-Web';
        $accessToken = $this->getPayPalAccessToken();

        $response = Http::withToken($accessToken)
            ->acceptJson()
            ->timeout(15)
            ->post($this->paypalBaseUrl() . '/v2/checkout/orders', [
                'intent' => 'CAPTURE',
                'purchase_units' => [
                    [
                        'reference_id' => 'MILESTONE-' . $milestone->id,
                        'custom_id' => (string) $milestone->id,
                        'description' => substr("Hito: {$milestone->name} ({$projectName})", 0, 127),
                        'amount' => [
                            'currency_code' => $currency,
                            'value' => $amountValue,
                        ],
                    ],
                ],
                'payment_source' => [
                    'paypal' => [
                        'experience_context' => [
                            'brand_name' => 'Software Technologies',
                            'locale' => 'es-MX',
                            'shipping_preference' => 'NO_SHIPPING',
                            'user_action' => 'PAY_NOW',
                            'return_url' => $returnUrl,
                            'cancel_url' => $cancelUrl,
                        ],
                    ],
                ],
            ]);

        if (!$response->successful()) {
            $err = $response->json('message') ?? $response->body();
            Log::error('PayPal Create Order Error: ' . $err);
            throw new \RuntimeException('No se pudo crear la orden en PayPal: ' . $err);
        }

        $data = $response->json();
        $approveUrl = null;
        foreach ($data['links'] ?? [] as $link) {
            if (in_array($link['rel'] ?? '', ['payer-action', 'approve'], true)) {
                $approveUrl = $link['href'];
                break;
            }
        }

        return [
            'id' => $data['id'] ?? null,
            'status' => $data['status'] ?? null,
            'approve_url' => $approveUrl,
        ];
    }

    /**
     * Captura los fondos de una orden PayPal aprobada por el cliente.
     */
    public function capturePayPalOrder(string $orderId): array
    {
        $accessToken = $this->getPayPalAccessToken();

        $response = Http::withToken($accessToken)
            ->withHeaders(['Content-Type' => 'application/json'])
            ->timeout(15)
            ->post($this->paypalBaseUrl() . "/v2/checkout/orders/{$orderId}/capture", (object) []);

        if (!$response->successful()) {
            $err = $response->json('message') ?? $response->body();
            Log::error('PayPal Capture Error: ' . $err);
            throw new \RuntimeException('No se pudo capturar el pago en PayPal: ' . $err);
        }

        return $response->json();
    }

    /**
     * Verifica la firma de un webhook entrante usando la API oficial de PayPal.
     */
    public function verifyPayPalWebhookSignature(array $headers, array $eventPayload): bool
    {
        $webhookId = config('services.paypal.webhook_id');
        if (empty($webhookId)) {
            return false;
        }

        $requiredHeaders = [
            'paypal-transmission-id',
            'paypal-transmission-time',
            'paypal-cert-url',
            'paypal-auth-algo',
            'paypal-transmission-sig',
        ];

        $normalized = array_change_key_case($headers, CASE_LOWER);
        foreach ($requiredHeaders as $header) {
            $val = $normalized[$header][0] ?? $normalized[$header] ?? null;
            if (empty($val)) {
                return false;
            }
        }

        $accessToken = $this->getPayPalAccessToken();

        $response = Http::withToken($accessToken)
            ->acceptJson()
            ->timeout(15)
            ->post($this->paypalBaseUrl() . '/v1/notifications/verify-webhook-signature', [
                'transmission_id' => $normalized['paypal-transmission-id'][0] ?? $normalized['paypal-transmission-id'],
                'transmission_time' => $normalized['paypal-transmission-time'][0] ?? $normalized['paypal-transmission-time'],
                'cert_url' => $normalized['paypal-cert-url'][0] ?? $normalized['paypal-cert-url'],
                'auth_algo' => $normalized['paypal-auth-algo'][0] ?? $normalized['paypal-auth-algo'],
                'transmission_sig' => $normalized['paypal-transmission-sig'][0] ?? $normalized['paypal-transmission-sig'],
                'webhook_id' => $webhookId,
                'webhook_event' => $eventPayload,
            ]);

        if (!$response->successful()) {
            return false;
        }

        return strtoupper((string) $response->json('verification_status')) === 'SUCCESS';
    }
}
