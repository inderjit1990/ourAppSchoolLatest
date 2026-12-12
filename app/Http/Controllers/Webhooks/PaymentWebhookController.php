<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Payments\OnlinePaymentSettlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    public function handle(
        Request $request,
        string $provider,
        string $tenantId,
        OnlinePaymentSettlementService $settlement
    ): JsonResponse {
        $tenant = Tenant::find($tenantId);
        if (! $tenant) {
            return response()->json(['message' => 'Tenant not found.'], 404);
        }

        $rawPayload = $request->getContent();
        $result = $settlement->handleWebhook($tenant, strtolower($provider), $rawPayload, $request->headers->all());

        return response()->json([
            'message' => $result['message'],
            'order_reference' => $result['order']->order_reference ?? null,
        ], $result['http_status']);
    }
}
