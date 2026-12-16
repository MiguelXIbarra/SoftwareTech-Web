<?php

namespace App\Http\Controllers;

use App\Mail\MilestoneNotificationMail;
use App\Models\ActivityLog;
use App\Models\Asset;
use App\Models\Milestone;
use App\Models\Payment;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\PaymentGatewayService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class PaymentController extends Controller
{
    /**
     * Inicia una sesión segura de Stripe Checkout para el hito seleccionado.
     */
    public function checkoutStripe(Request $request, $milestoneId, PaymentGatewayService $gateways)
    {
        $milestone = Milestone::with('project.user')->findOrFail($milestoneId);
        $this->authorizeClientOrAdmin($milestone);

        if ($milestone->is_paid) {
            return back()->with('info', 'Este hito ya se encuentra liquidado.');
        }

        if (!$gateways->isStripeConfigured()) {
            return back()->with('info', 'La pasarela Stripe aún no tiene credenciales configuradas en este entorno. Puedes utilizar PayPal o Transferencia SPEI.');
        }

        try {
            $successUrl = route('portal.milestones.stripe.success', $milestone->id) . '?session_id={CHECKOUT_SESSION_ID}';
            $cancelUrl = route('portal.milestones.stripe.cancel', $milestone->id);

            $session = $gateways->createStripeCheckoutSession($milestone, $successUrl, $cancelUrl);
            if (empty($session['url'])) {
                return back()->with('error', 'Stripe no devolvió una URL de pago válida.');
            }

            return redirect()->away($session['url']);
        } catch (\Throwable $e) {
            Log::error('Error iniciando Stripe Checkout: ' . $e->getMessage());
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Callback de retorno exitoso desde Stripe Checkout.
     */
    public function stripeSuccess(Request $request, $milestoneId, PaymentGatewayService $gateways)
    {
        $milestone = Milestone::with('project.user')->findOrFail($milestoneId);
        $this->authorizeClientOrAdmin($milestone);

        $sessionId = (string) $request->query('session_id', '');
        if ($sessionId === '') {
            return redirect()->route('portal.proyecto', $milestone->project_id)
                ->with('error', 'No se recibió el identificador de sesión de Stripe.');
        }

        try {
            $session = $gateways->retrieveStripeCheckoutSession($sessionId);
            $metaMilestoneId = $session['metadata']['milestone_id'] ?? $session['client_reference_id'] ?? null;

            if ((string) $metaMilestoneId !== (string) $milestone->id) {
                abort(403, 'La sesión de pago no corresponde a este hito.');
            }

            if (($session['payment_status'] ?? '') !== 'paid') {
                return redirect()->route('portal.proyecto', $milestone->project_id)
                    ->with('info', 'El pago en Stripe aún se está procesando. Se acreditará automáticamente al confirmarse.');
            }

            $transactionId = (string) ($session['payment_intent'] ?? $session['id']);
            $amount = isset($session['amount_total']) ? ((float) $session['amount_total'] / 100) : (float) $milestone->cost;
            $currency = strtoupper((string) ($session['currency'] ?? $milestone->currency ?? 'MXN'));

            self::settleMilestonePayment(
                $milestone,
                'stripe',
                'stripe_card',
                $transactionId,
                $amount,
                $currency,
                $sessionId,
                $session,
                auth()->id()
            );

            return redirect()->route('portal.proyecto', $milestone->project_id)
                ->with('success', "¡Pago procesado vía Stripe exitosamente! Folio: {$transactionId}");
        } catch (\Throwable $e) {
            Log::error('Error verificando Stripe Success: ' . $e->getMessage());
            return redirect()->route('portal.proyecto', $milestone->project_id)
                ->with('error', 'No se pudo confirmar la transacción con Stripe: ' . $e->getMessage());
        }
    }

    /**
     * Retorno cuando el cliente cancela en Stripe Checkout.
     */
    public function stripeCancel($milestoneId)
    {
        $milestone = Milestone::with('project')->findOrFail($milestoneId);
        $this->authorizeClientOrAdmin($milestone);

        return redirect()->route('portal.proyecto', $milestone->project_id)
            ->with('info', 'El pago con Stripe fue cancelado. Puedes intentarlo de nuevo o elegir PayPal / Transferencia SPEI.');
    }

    /**
     * Crea una orden en PayPal y redirige al cliente a aprobar el cobro.
     */
    public function createPayPalOrder(Request $request, $milestoneId, PaymentGatewayService $gateways)
    {
        $milestone = Milestone::with('project.user')->findOrFail($milestoneId);
        $this->authorizeClientOrAdmin($milestone);

        if ($milestone->is_paid) {
            return back()->with('info', 'Este hito ya se encuentra liquidado.');
        }

        if (!$gateways->isPayPalConfigured()) {
            return back()->with('info', 'La pasarela PayPal aún no tiene credenciales configuradas en este entorno. Puedes utilizar Stripe o Transferencia SPEI.');
        }

        try {
            $returnUrl = route('portal.milestones.paypal.capture', $milestone->id);
            $cancelUrl = route('portal.milestones.paypal.cancel', $milestone->id);

            $order = $gateways->createPayPalOrder($milestone, $returnUrl, $cancelUrl);
            if (empty($order['approve_url'])) {
                return back()->with('error', 'PayPal no devolvió una URL de autorización válida.');
            }

            return redirect()->away($order['approve_url']);
        } catch (\Throwable $e) {
            Log::error('Error creando orden PayPal: ' . $e->getMessage());
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Captura los fondos tras la aprobación del cliente en PayPal.
     */
    public function capturePayPalOrder(Request $request, $milestoneId, PaymentGatewayService $gateways)
    {
        $milestone = Milestone::with('project.user')->findOrFail($milestoneId);
        $this->authorizeClientOrAdmin($milestone);

        $orderId = (string) $request->query('token', '');
        if ($orderId === '') {
            return redirect()->route('portal.proyecto', $milestone->project_id)
                ->with('error', 'No se recibió el token de autorización de PayPal.');
        }

        try {
            $captureData = $gateways->capturePayPalOrder($orderId);
            $status = strtoupper((string) ($captureData['status'] ?? ''));

            if ($status !== 'COMPLETED') {
                return redirect()->route('portal.proyecto', $milestone->project_id)
                    ->with('info', "La orden PayPal quedó en estado '{$status}'. Se acreditará al confirmarse.");
            }

            $unit = $captureData['purchase_units'][0] ?? [];
            $capture = $unit['payments']['captures'][0] ?? [];
            $customId = $unit['custom_id'] ?? null;

            if ($customId !== null && (string) $customId !== (string) $milestone->id) {
                abort(403, 'La orden de PayPal no corresponde a este hito.');
            }

            $transactionId = (string) ($capture['id'] ?? $orderId);
            $amount = isset($capture['amount']['value']) ? (float) $capture['amount']['value'] : (float) $milestone->cost;
            $currency = strtoupper((string) ($capture['amount']['currency_code'] ?? $milestone->currency ?? 'MXN'));

            self::settleMilestonePayment(
                $milestone,
                'paypal',
                'paypal',
                $transactionId,
                $amount,
                $currency,
                $orderId,
                $captureData,
                auth()->id()
            );

            return redirect()->route('portal.proyecto', $milestone->project_id)
                ->with('success', "¡Pago acreditado vía PayPal exitosamente! Folio: {$transactionId}");
        } catch (\Throwable $e) {
            Log::error('Error capturando orden PayPal: ' . $e->getMessage());
            return redirect()->route('portal.proyecto', $milestone->project_id)
                ->with('error', 'No se pudo completar el cobro en PayPal: ' . $e->getMessage());
        }
    }

    /**
     * Retorno cuando el cliente cancela el flujo en PayPal.
     */
    public function paypalCancel($milestoneId)
    {
        $milestone = Milestone::with('project')->findOrFail($milestoneId);
        $this->authorizeClientOrAdmin($milestone);

        return redirect()->route('portal.proyecto', $milestone->project_id)
            ->with('info', 'El pago con PayPal fue cancelado. Puedes elegir otro método cuando lo desees.');
    }

    /**
     * Endpoint legado: redirige hacia el flujo de Stripe Checkout o PayPal según elección.
     */
    public function payWithCard(Request $request, $milestoneId, PaymentGatewayService $gateways)
    {
        $provider = strtolower((string) $request->input('provider', 'stripe'));

        if ($provider === 'paypal') {
            return $this->createPayPalOrder($request, $milestoneId, $gateways);
        }

        return $this->checkoutStripe($request, $milestoneId, $gateways);
    }

    /**
     * Acredita un pago verificado de manera idempotente (seguro ante retornos duplicados o webhooks).
     */
    public static function settleMilestonePayment(
        Milestone $milestone,
        string $provider,
        string $paymentMethod,
        string $transactionId,
        float $amount,
        string $currency,
        ?string $providerReference = null,
        array $metadata = [],
        ?int $actorUserId = null
    ): Payment {
        return DB::transaction(function () use (
            $milestone,
            $provider,
            $paymentMethod,
            $transactionId,
            $amount,
            $currency,
            $providerReference,
            $metadata,
            $actorUserId
        ) {
            $lockedMilestone = Milestone::with('project.user')->lockForUpdate()->findOrFail($milestone->id);

            $existingPayment = Payment::where('transaction_id', $transactionId)->first();
            if ($existingPayment) {
                if (!$lockedMilestone->is_paid) {
                    $lockedMilestone->update(['is_paid' => true, 'status' => 'Liquidado']);
                }
                return $existingPayment;
            }

            $payment = Payment::create([
                'milestone_id' => $lockedMilestone->id,
                'amount' => $amount,
                'currency' => strtoupper($currency ?: ($lockedMilestone->currency ?? 'MXN')),
                'transaction_id' => $transactionId,
                'payment_method' => $paymentMethod,
                'provider' => $provider,
                'status' => 'completed',
                'provider_reference' => $providerReference,
                'metadata' => $metadata,
            ]);

            if (!$lockedMilestone->is_paid) {
                $lockedMilestone->update([
                    'is_paid' => true,
                    'status' => 'Liquidado',
                ]);
            }

            ActivityLog::log(
                'milestone_paid',
                "Pago acreditado vía {$provider} por \${$amount} {$payment->currency} para el hito '{$lockedMilestone->name}'. Folio: {$transactionId}.",
                $lockedMilestone->project_id,
                [
                    'milestone_id' => $lockedMilestone->id,
                    'milestone_name' => $lockedMilestone->name,
                    'amount' => $amount,
                    'currency' => $payment->currency,
                    'transaction_id' => $transactionId,
                    'payment_method' => $paymentMethod,
                    'provider' => $provider,
                ],
                $actorUserId
            );

            NotificationService::notifyMilestone($lockedMilestone, 'paid');

            return $payment;
        });
    }

    /**
     * Subir comprobante de transferencia bancaria (SPEI).
     */
    public function uploadReceipt(Request $request, $milestoneId)
    {
        $milestone = Milestone::with('project')->findOrFail($milestoneId);
        $user = auth()->user();
        $this->authorizeClientOrAdmin($milestone);

        $file = $request->file('comprobante') ?? $request->file('receipt');

        if (!$file) {
            return back()->withErrors(['comprobante' => 'Debes adjuntar un archivo de comprobante válido (PDF o Imagen).']);
        }

        $request->validate([
            'comprobante' => 'nullable|file|mimes:pdf,png,jpg,jpeg,webp|max:20480',
            'receipt' => 'nullable|file|mimes:pdf,png,jpg,jpeg,webp|max:20480',
        ]);

        $extension = strtolower($file->getClientOriginalExtension());
        $sha256 = hash_file('sha256', $file->getRealPath());
        $path = $file->store("hitos/{$milestone->id}/comprobantes", 'public');

        $asset = Asset::create([
            'nombre' => 'Comprobante_' . str_replace(' ', '_', $milestone->name ?? $milestone->title ?? 'Hito') . '.' . $extension,
            'path' => $path,
            'tipo' => 'Comprobante de Pago',
            'sha256' => $sha256,
            'assetable_id' => $milestone->id,
            'assetable_type' => Milestone::class,
        ]);

        ActivityLog::log(
            'receipt_uploaded',
            "El cliente {$user->name} subió un comprobante de transferencia bancaria para el hito '{$milestone->name}'.",
            $milestone->project_id,
            ['milestone_id' => $milestone->id, 'asset_id' => $asset->id, 'sha256' => $sha256]
        );

        return back()->with('success', 'Comprobante de transferencia adjuntado correctamente. El equipo de finanzas validará la acreditación a la brevedad.');
    }

    /**
     * Toggle manual de estado de pago por parte del administrador.
     */
    public function togglePaymentStatus(Request $request, $milestoneId)
    {
        if (!in_array(auth()->user()->role, ['superadmin', 'admin'])) {
            abort(403, 'Acceso denegado.');
        }

        $milestone = Milestone::with('project')->findOrFail($milestoneId);
        $newStatus = !$milestone->is_paid;

        $milestone->update([
            'is_paid' => $newStatus,
            'status' => $newStatus ? 'Liquidado' : 'Pendiente',
        ]);

        if ($newStatus) {
            if ($milestone->payments()->count() === 0) {
                Payment::create([
                    'milestone_id' => $milestone->id,
                    'amount' => $milestone->cost,
                    'currency' => strtoupper($milestone->currency ?? 'MXN'),
                    'transaction_id' => 'MANUAL-SPEI-' . strtoupper(Str::random(8)),
                    'payment_method' => 'bank_transfer_manual',
                    'provider' => 'spei',
                    'status' => 'completed',
                ]);
            }

            ActivityLog::log(
                'milestone_paid_manual',
                'El administrador ' . auth()->user()->name . " acreditó manualmente el pago del hito '{$milestone->name}'.",
                $milestone->project_id,
                ['milestone_id' => $milestone->id, 'cost' => $milestone->cost]
            );

            NotificationService::notifyMilestone($milestone, 'paid');
        } else {
            ActivityLog::log(
                'milestone_unpaid_manual',
                'El administrador ' . auth()->user()->name . " revirtió el estado de pago del hito '{$milestone->name}' a Pendiente.",
                $milestone->project_id,
                ['milestone_id' => $milestone->id]
            );
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'is_paid' => $newStatus,
                'message' => 'Hito actualizado a: ' . ($newStatus ? 'Liquidado' : 'Pendiente'),
            ]);
        }

        return back()->with('success', 'Estado del hito actualizado a: ' . ($newStatus ? 'Liquidado' : 'Pendiente'));
    }

    /**
     * Descarga de Recibo Oficial en PDF.
     */
    public function downloadReceiptPdf($milestoneId)
    {
        $milestone = Milestone::with(['project.user', 'payments' => function ($q) {
            $q->latest();
        }])->findOrFail($milestoneId);

        $user = auth()->user();
        if ($user->role === 'cliente' && $milestone->project->user_id !== $user->id) {
            abort(403, 'No tienes permisos para descargar este recibo.');
        }

        if (!$milestone->is_paid) {
            return back()->with('error', 'No se puede generar un recibo para un hito que aún no ha sido liquidado.');
        }

        $payment = $milestone->payments->first();

        $pdf = Pdf::loadView('pdf.recibo_pago', compact('milestone', 'payment'))
            ->setPaper('a4', 'portrait');

        $fileName = 'Recibo_' . Str::slug($milestone->project->nombre) . '_Hito_' . $milestone->id . '.pdf';

        return $pdf->download($fileName);
    }

    /**
     * Aprobación Formal de Entregable (Sign-Off) por el Cliente.
     */
    public function approveMilestone(Request $request, $milestoneId)
    {
        return app(\App\Http\Controllers\Portal\MilestoneReviewController::class)->approve($request, $milestoneId);
    }

    /**
     * Solicitud de Ajustes / Cambios por el Cliente.
     */
    public function requestMilestoneChanges(Request $request, $milestoneId)
    {
        return app(\App\Http\Controllers\Portal\MilestoneReviewController::class)->requestChanges($request, $milestoneId);
    }

    /**
     * Cambiar estado de revisión del hito (Admin/Developer).
     */
    public function setReviewStatus(Request $request, $milestoneId)
    {
        if (!in_array(auth()->user()->role, ['superadmin', 'admin', 'empleado'])) {
            abort(403, 'Acceso denegado.');
        }

        $request->validate([
            'approval_status' => 'required|string|in:pending,in_review,approved,changes_requested',
        ]);

        $milestone = Milestone::with('project')->findOrFail($milestoneId);
        $milestone->update([
            'approval_status' => $request->approval_status,
        ]);

        ActivityLog::log(
            'milestone_review_status_updated',
            "El estado de revisión del hito '{$milestone->name}' fue cambiado a '{$request->approval_status}' por " . auth()->user()->name,
            $milestone->project_id,
            ['milestone_id' => $milestone->id, 'new_status' => $request->approval_status]
        );

        return back()->with('success', 'Estado de revisión actualizado correctamente.');
    }

    protected function authorizeClientOrAdmin(Milestone $milestone): void
    {
        $user = auth()->user();
        if ($user && $user->role === 'cliente' && $milestone->project->user_id !== $user->id) {
            abort(403, 'No tienes permisos sobre este proyecto.');
        }
    }
}
