<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\WalletTransaction;
use App\Services\BillingService;
use App\Services\GatewayManager;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CheckoutController extends Controller
{
    public function index(BillingService $billing)
    {
        $cart = CartController::cart();
        abort_if($cart === [], 400, 'Cart is empty.');

        $quote = $billing->quote($cart, session('coupon'), auth()->user()->country);
        $gateways = app(GatewayManager::class)->enabled();

        return view('checkout.index', compact('quote', 'cart', 'gateways'));
    }

    public function store(Request $request, BillingService $billing)
    {
        $data = $request->validate([
            'gateway' => ['nullable', 'string'],
            'use_wallet' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $cart = CartController::cart();
        abort_if($cart === [], 400, 'Cart is empty.');

        $order = $billing->createOrder($user, $cart, session('coupon'));
        $invoice = $order->invoices()->latest()->firstOrFail();

        session()->forget(['cart', 'coupon']);

        // Full wallet payment
        if ($request->boolean('use_wallet') && $billing->payWithWallet($user, $invoice)) {
            return redirect()->route('invoices.show', $invoice)->with('status', __('Paid from wallet.'));
        }

        // Partial wallet credit first
        $user->refresh();

        if ($request->boolean('use_wallet') && (float) $user->balance > 0) {
            $invoice = $this->applyPartialWallet($billing, $user, $invoice);
        }

        if ((float) $invoice->total <= 0) {
            return redirect()->route('invoices.show', $invoice);
        }

        $requestedSlug = (string) ($data['gateway'] ?? '');

        if ($requestedSlug !== '') {
            $gateway = app(GatewayManager::class)->find($requestedSlug);
            abort_if(! $gateway, 422, 'Invalid payment gateway.');
        } else {
            $first = app(GatewayManager::class)->enabled()->first();
            $gateway = $first ? app(GatewayManager::class)->find($first['slug']) : null;
        }

        abort_if(! $gateway, 422, 'No payment gateway available.');

        return redirect()->away($gateway->pay($invoice));
    }

    protected function applyPartialWallet(BillingService $billing, mixed $user, Invoice $invoice): Invoice
    {
        return DB::transaction(function () use ($user, $invoice) {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->user_id === $user->id && $locked->isPayable(), 403);

            $freshUser = $user->fresh();
            $credit = min((float) $freshUser->balance, (float) $locked->total);

            if ($credit <= 0) {
                return $locked;
            }

            app(WalletService::class)->debit(
                $freshUser, $credit, WalletTransaction::REASON_PURCHASE, $locked
            );

            $locked->decrement('total', $credit);

            return $locked->fresh();
        });
    }

    public function success(Request $request, Invoice $invoice)
    {
        abort_unless($invoice->user_id === auth()->id(), 403);

        $request->validate([
            'session_id' => ['nullable', 'string', 'max:255', 'regex:/^(cs_|pi_|seti_)[A-Za-z0-9_]+$/'],
        ]);

        // Best-effort verification: if the webhook hasn't arrived (localhost,
        // delays, misconfigured endpoint), confirm payment directly with Stripe.
        $verified = null;

        if ($invoice->isPayable() && $request->filled('session_id')) {
            try {
                $gateway = app(GatewayManager::class)->find($invoice->gateway ?? 'stripe');

                if ($gateway && method_exists($gateway, 'verifyCheckoutSession')) {
                    $verified = $gateway->verifyCheckoutSession((string) $request->string('session_id'), (int) $invoice->id);
                }
            } catch (\Throwable) {
                $verified = null;
            }
        }

        $invoice->refresh();

        return view('checkout.success', compact('invoice', 'verified'));
    }
}
