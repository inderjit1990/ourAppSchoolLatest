<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Guardian;
use App\Models\OnlinePaymentOrder;
use App\Models\Student;
use App\Models\StudentFeeLedger;
use App\Models\TenantPaymentGateway;
use App\Services\Payments\OnlinePaymentSettlementService;
use App\Services\UniversalFeeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ParentCheckoutController extends Controller
{
    public function index(Request $request): View
    {
        $tenant = app('currentTenant');
        $user = auth()->user();
        abort_unless($user->isParent(), 403);

        $children = $user->children();
        $childId = $request->query('student_id', session('active_child_id', $children->first()?->id));
        $selectedChild = $children->firstWhere('id', $childId);
        abort_unless($selectedChild !== null, 403);

        $selectedChild->load('advanceWallet');

        $ledgers = StudentFeeLedger::where('tenant_id', $tenant->id)
            ->where('student_id', $selectedChild->id)
            ->whereIn('status', ['pending', 'partial', 'unpaid'])
            ->with('feeStructure')
            ->get();

        $gateways = TenantPaymentGateway::where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->get();

        $orders = OnlinePaymentOrder::where('tenant_id', $tenant->id)
            ->where('student_id', $selectedChild->id)
            ->with('payment')
            ->latest()
            ->limit(10)
            ->get();

        return view('tenant.portal.parent_fees', [
            'tenant' => $tenant,
            'student' => $selectedChild,
            'children' => $children,
            'ledgers' => $ledgers,
            'gateways' => $gateways,
            'orders' => $orders,
        ]);
    }

    public function checkout(
        Request $request,
        OnlinePaymentSettlementService $settlement,
        UniversalFeeService $feeService
    ): RedirectResponse {
        $tenant = app('currentTenant');
        $user = auth()->user();
        abort_unless($user->isParent(), 403);

        $validated = $request->validate([
            'student_id' => ['required', 'uuid'],
            'provider' => ['required', Rule::in(['razorpay', 'stripe', 'mock'])],
            'ledger_ids' => ['required', 'array', 'min:1'],
            'ledger_ids.*' => ['uuid'],
            'use_wallet' => ['nullable', 'boolean'],
        ]);

        // Strict IDOR protection: student must be linked to this parent
        $children = $user->children();
        $student = $children->firstWhere('id', $validated['student_id']);
        abort_unless($student !== null && $student->tenant_id === $tenant->id, 403, 'Unauthorized student access.');

        $guardian = Guardian::where('tenant_id', $tenant->id)
            ->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('email', $user->email))
            ->first();

        if (! $guardian) {
            $guardian = $student->guardians()->where('tenant_id', $tenant->id)->firstOrFail();
        }

        $gateway = TenantPaymentGateway::where('tenant_id', $tenant->id)
            ->where('provider', $validated['provider'])
            ->where('is_active', true)
            ->firstOrFail();

        $ledgers = StudentFeeLedger::where('tenant_id', $tenant->id)
            ->where('student_id', $student->id)
            ->whereIn('id', $validated['ledger_ids'])
            ->get();

        abort_unless($ledgers->isNotEmpty(), 422, 'No valid unpaid ledgers selected.');

        $allocations = [];
        $totalAmount = 0;

        foreach ($ledgers as $ledger) {
            $due = (int) $ledger->remainingDue();
            if ($due <= 0) {
                continue;
            }
            $allocations[] = [
                'ledger_id' => $ledger->id,
                'amount' => $due,
            ];
            $totalAmount += $due;
        }

        abort_unless($totalAmount > 0, 422, 'Selected ledgers have zero remaining due.');

        // Optional advance wallet offset
        if ($request->boolean('use_wallet') && $student->advanceWallet && $student->advanceWallet->balance > 0) {
            $walletUse = min((int) $student->advanceWallet->balance, $totalAmount - 100);
            if ($walletUse > 0) {
                $walletAlloc = [];
                $remWallet = $walletUse;
                foreach ($allocations as &$alloc) {
                    if ($remWallet <= 0) {
                        break;
                    }
                    $deduct = min($remWallet, $alloc['amount']);
                    $walletAlloc[$alloc['ledger_id']] = $deduct;
                    $alloc['amount'] -= $deduct;
                    $remWallet -= $deduct;
                }
                unset($alloc);
                $feeService->recordPayment($student, $walletUse, 'advance_wallet', $walletAlloc, ['notes' => 'Online checkout wallet offset'], $user);
                $allocations = array_values(array_filter($allocations, fn ($a) => $a['amount'] > 0));
                $totalAmount -= $walletUse;
            }
        }

        $order = OnlinePaymentOrder::create([
            'tenant_id' => $tenant->id,
            'order_reference' => 'ORD-' . now()->format('Y') . '-' . strtoupper(Str::random(8)),
            'student_id' => $student->id,
            'guardian_id' => $guardian->id,
            'provider' => $gateway->provider,
            'currency' => $tenant->currency() ?: 'INR',
            'amount' => $totalAmount,
            'ledger_allocations' => $allocations,
            'status' => 'created',
        ]);

        $driver = $settlement->resolveDriver($gateway->provider);
        $gatewayRes = $driver->createCheckoutOrder($order, $gateway);

        $order->update([
            'gateway_order_id' => $gatewayRes['gateway_order_id'],
            'status' => 'pending',
        ]);

        if (! empty($gatewayRes['checkout_url'])) {
            return redirect()->away($gatewayRes['checkout_url']);
        }

        return redirect()->route('tenant.portal.parent.fees.success', $order->id);
    }

    public function mockCheckout(OnlinePaymentOrder $order): View
    {
        $tenant = app('currentTenant');
        $user = auth()->user();
        abort_unless($user->isParent() && $order->tenant_id === $tenant->id, 403);
        abort_unless($user->children()->pluck('id')->contains($order->student_id), 403);

        return view('tenant.portal.mock_checkout', ['order' => $order, 'tenant' => $tenant]);
    }

    public function mockComplete(OnlinePaymentOrder $order, OnlinePaymentSettlementService $settlement): RedirectResponse
    {
        $tenant = app('currentTenant');
        $user = auth()->user();
        abort_unless($user->isParent() && $order->tenant_id === $tenant->id, 403);
        abort_unless($user->children()->pluck('id')->contains($order->student_id), 403);

        $gateway = TenantPaymentGateway::where('tenant_id', $tenant->id)->where('provider', 'mock')->firstOrFail();
        $rawPayload = json_encode([
            'gateway_order_id' => $order->gateway_order_id,
            'gateway_payment_id' => 'mock_pay_' . Str::random(10),
        ]);
        $sig = hash_hmac('sha256', (string) $rawPayload, (string) $gateway->webhook_secret);

        $settlement->handleWebhook($tenant, 'mock', (string) $rawPayload, ['x-mock-signature' => $sig]);

        return redirect()->route('tenant.portal.parent.fees.success', $order->id);
    }

    public function success(OnlinePaymentOrder $order): View
    {
        $tenant = app('currentTenant');
        $user = auth()->user();
        abort_unless($user->isParent() && $order->tenant_id === $tenant->id, 403);
        abort_unless($user->children()->pluck('id')->contains($order->student_id), 403);

        $order->load(['student', 'payment']);

        return view('tenant.portal.payment_success', ['order' => $order, 'tenant' => $tenant]);
    }
}
