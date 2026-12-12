<?php

namespace App\Http\Controllers;

use App\Models\Currency;
use App\Models\Invoice;
use App\Models\Referral;
use App\Services\BillingService;
use App\Services\GatewayManager;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $transactions = $user->walletTransactions()->paginate(20);
        $referralsCount = Referral::query()->where('referrer_id', $user->id)->count();
        $referralsEarned = (float) Referral::query()->where('referrer_id', $user->id)->where('status', 'credited')->sum('reward');

        return view('wallet.index', compact('user', 'transactions', 'referralsCount', 'referralsEarned'));
    }

    public function topup(Request $request, BillingService $billing)
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:1', 'max:1000000']]);

        // The visitor types the amount in their display currency; storage
        // and charging stay in base, so convert before invoicing.
        $display = Currency::resolveDisplayCode();
        $baseAmount = Currency::convertToBase((float) $data['amount'], $display);

        abort_if($baseAmount <= 0, 422, __('Invalid top-up amount.'));

        $invoice = $billing->createWalletTopupInvoice($request->user(), $baseAmount);

        $gateway = app(GatewayManager::class)->enabled()->first();
        abort_if(! $gateway, 422, 'No payment gateway available.');

        return redirect()->away(app(GatewayManager::class)->find($gateway['slug'], requireEnabled: true)->pay($invoice));
    }

    public function cards(Request $request)
    {
        $user = $request->user();

        // Returning from Stripe's saved-card setup: verify the session
        // server-side so the card is stored even if the webhook has
        // not arrived (or cannot reach this server).
        if ($sessionId = (string) $request->query('session_id', '')) {
            $gateway = app(GatewayManager::class)->find('stripe', requireEnabled: true);
            $verified = false;

            if ($gateway && method_exists($gateway, 'verifySetupSession')) {
                try {
                    $verified = ($gateway->verifySetupSession($sessionId, $user)['ok'] ?? false);
                } catch (\Throwable) {
                    $verified = false;
                }
            }

            if ($verified) {
                return redirect()->route('wallet.cards')->with('status', __('Card saved.'));
            }

            return redirect()->route('wallet.cards')
                ->withErrors(['card' => __('We could not verify the saved card. Please try again.')]);
        }

        return view('wallet.cards', ['user' => $user, 'tokens' => $user->tokens()->latest()->get()]);
    }

    public function saveCard(Request $request)
    {
        $gateway = app(GatewayManager::class)->find('stripe', requireEnabled: true);
        abort_unless($gateway && $gateway->supportsBillingAgreements(), 422);

        return redirect()->away($gateway->createBillingAgreement($request->user()));
    }

    public function autoRenew(Request $request, Invoice $invoice)
    {
        abort_unless($invoice->user_id === auth()->id() && $invoice->isPayable(), 403);

        $user = $request->user();
        $gateway = app(GatewayManager::class)->find((string) ($invoice->gateway ?? 'stripe'), requireEnabled: true);

        if ($gateway && $gateway->supportsBillingAgreements() && $gateway->charge($invoice, $user)) {
            return redirect()->route('invoices.show', $invoice)->with('status', __('Charged to saved card.'));
        }

        return back()->withErrors(['gateway' => __('Saved card charge failed. Pay manually.')]);
    }

    public function destroyToken(int $tokenId)
    {
        $token = auth()->user()->tokens()->whereKey($tokenId)->firstOrFail();
        $token->delete();

        return back()->with('status', __('Token revoked.'));
    }
}
