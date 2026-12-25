<?php

namespace App\Http\Controllers;

use App\Models\Currency;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Services\BillingService;
use App\Services\GatewayManager;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class CheckoutController extends Controller
{
    public function index(BillingService $billing)
    {
        $cart = CartController::cart();

        if ($cart === []) {
            return redirect()->route('cart.index')->withErrors(['cart' => __('Your cart is empty.')]);
        }

        $quote = $billing->quote($cart, session('coupon'), auth()->user()->country);
        $gateways = app(GatewayManager::class)->enabledEntries();

        $products = Product::with(['prices', 'configOptions'])
            ->whereIn('id', collect($cart)->pluck('product_id')->unique()->values()->all())
            ->get()->keyBy('id');

        $items = collect($cart)->map(function (array $line) use ($products, $billing) {
            $product = $products->get($line['product_id']);

            if (! $product) {
                return null;
            }

            try {
                $opts = $billing->priceOptions($product, $line['options'] ?? [], true);
            } catch (\Throwable) {
                $opts = ['price' => 0, 'details' => []];
            }

            return ['line' => $line, 'product' => $product, 'options' => $opts['details'], 'optionsPrice' => $opts['price']];
        })->filter()->values();

        $walletBalance = app(WalletService::class)->balance($user = auth()->user(), Currency::resolveDisplayCode());

        return view('checkout.index', compact('quote', 'cart', 'gateways', 'items', 'walletBalance'));
    }

    public function store(Request $request, BillingService $billing)
    {
        $data = $request->validate([
            'gateway' => ['nullable', 'string'],
            'use_wallet' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $cart = CartController::cart();

        if ($cart === []) {
            return redirect()->route('cart.index')->withErrors(['cart' => __('Your cart is empty.')]);
        }

        $order = $billing->createOrder($user, $cart, session('coupon'));
        $invoice = $order->invoices()->latest()->firstOrFail();

        session()->forget(['cart', 'coupon']);

        // Full wallet payment
        if ($request->boolean('use_wallet') && $billing->payWithWallet($user, $invoice)) {
            return redirect()->route('invoices.show', $invoice)->with('status', __('Paid from wallet.'));
        }

        // Partial wallet credit first
        $user->refresh();

        if ($request->boolean('use_wallet') && app(WalletService::class)->balance($user, (string) $invoice->currency) > 0) {
            $invoice = $billing->applyPartialWallet($user, $invoice);
        }

        if ((float) $invoice->total <= 0) {
            if ($invoice->isPayable()) {
                $billing->markInvoicePaid($invoice, 'wallet', 'wallet-'.Str::random(10), ['settled' => 'zero_or_wallet']);
            }

            return redirect()->route('invoices.show', $invoice)->with('status', __('Paid from wallet.'));
        }

        $requested = (string) ($data['gateway'] ?? '');
        $manager = app(GatewayManager::class);

        if ($requested !== '') {
            $gateway = $manager->resolveSelection($requested, true);
            abort_if(! $gateway, 422, 'Invalid payment gateway.');
        } else {
            $first = $manager->enabledEntries()->first();
            $gateway = $first ? $manager->resolveSelection($first['key'], true) : null;
        }

        abort_if(! $gateway, 422, 'No payment gateway available.');

        $invoice->update(['gateway_instance_id' => $gateway->instanceId()]);

        try {
            return redirect()->away($gateway->pay($invoice));
        } catch (HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('invoices.show', $invoice)
                ->withErrors(['gateway' => __('Payment could not be started. Please try again.')]);
        }
    }

    public function success(Request $request, Invoice $invoice)
    {
        abort_unless($invoice->user_id === auth()->id(), 403);

        $request->validate([
            'session_id' => ['nullable', 'string', 'max:255', 'regex:/^(cs_|pi_|seti_)[A-Za-z0-9_]+$/'],
            'token' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-]+$/'],
        ]);

        // Best-effort verification: if the webhook hasn't arrived (localhost,
        // delays, misconfigured endpoint), confirm payment directly with the gateway.
        $verified = null;
        $verificationId = $request->filled('session_id')
            ? (string) $request->string('session_id')
            : (string) $request->string('token');

        if ($invoice->isPayable() && $verificationId !== '') {
            try {
                $manager = app(GatewayManager::class);
                $gateway = $invoice->gateway_instance_id
                    ? $manager->findByInstanceId((int) $invoice->gateway_instance_id)
                    : $manager->find($invoice->gateway ?? 'stripe');

                if ($gateway && method_exists($gateway, 'verifyCheckoutSession')) {
                    $verified = $gateway->verifyCheckoutSession($verificationId, (int) $invoice->id);
                }
            } catch (\Throwable) {
                $verified = null;
            }
        }

        $invoice->refresh();

        return view('checkout.success', compact('invoice', 'verified'));
    }
}
