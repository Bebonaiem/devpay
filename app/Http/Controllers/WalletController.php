<?php

namespace App\Http\Controllers;

use App\Models\Currency;
use App\Models\Invoice;
use App\Models\Referral;
use App\Models\SavedPaymentMethod;
use App\Services\BillingService;
use App\Services\GatewayManager;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class WalletController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $transactions = $user->walletTransactions()->paginate(20);
        $referralsCount = Referral::query()->where('referrer_id', $user->id)->count();
        $referralsEarned = (float) Referral::query()->where('referrer_id', $user->id)->where('status', 'credited')
            ->get(['reward', 'currency'])
            ->sum(fn (Referral $r) => Currency::convertToBase((float) $r->reward, (string) ($r->currency ?: Currency::baseCode())));
        $balances = app(WalletService::class)->balances($user);

        return view('wallet.index', compact('user', 'transactions', 'referralsCount', 'referralsEarned', 'balances'));
    }

    public function topup(Request $request, BillingService $billing)
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:1', 'max:1000000']]);

        // The visitor types the amount in their display currency and the
        // top-up invoice + wallet credit stay in that same currency.
        $display = Currency::resolveDisplayCode();

        abort_if((float) $data['amount'] <= 0, 422, __('Invalid top-up amount.'));

        $invoice = $billing->createWalletTopupInvoice($request->user(), (float) $data['amount'], $display);

        $manager = app(GatewayManager::class);
        $first = $manager->enabledEntries()->first();
        $gateway = $first ? $manager->resolveSelection($first['key'], true) : null;
        abort_if(! $gateway, 422, 'No payment gateway available.');

        $invoice->update(['gateway_instance_id' => $gateway->instanceId()]);

        try {
            return redirect()->away($gateway->pay($invoice));
        } catch (HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['gateway' => __('Payment could not be started. Please try again.')]);
        }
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

        // Cards saved under the old single-card scheme live only in
        // users.stripe_pm_id; materialize them as a row on first visit
        // so every card goes through the same list UI.
        if ($user->stripe_pm_id && ! $user->savedPaymentMethods()->where('gateway_pm_id', $user->stripe_pm_id)->exists()) {
            $user->savedPaymentMethods()->create([
                'gateway' => 'stripe',
                'gateway_pm_id' => $user->stripe_pm_id,
                'is_default' => ! $user->savedPaymentMethods()->where('is_default', true)->exists(),
            ]);
        }

        return view('wallet.cards', [
            'user' => $user,
            'cards' => $user->savedPaymentMethods()->get(),
            'tokens' => $user->tokens()->latest()->get(),
            'clients' => $user->oauthClients()->with('tokens')->get(),
        ]);
    }

    public function makeDefaultCard(Request $request, int $cardId)
    {
        $card = $request->user()->savedPaymentMethods()->whereKey($cardId)->firstOrFail();
        $card->markAsDefault();

        return back()->with('status', __('Default card updated.'));
    }

    public function destroyCard(Request $request, int $cardId)
    {
        $user = $request->user();
        $card = $user->savedPaymentMethods()->whereKey($cardId)->firstOrFail();
        $wasDefault = $card->is_default;

        $gateway = app(GatewayManager::class)->find('stripe');
        if ($gateway && method_exists($gateway, 'detachSavedMethod')) {
            $gateway->detachSavedMethod($card);
        }

        $card->delete();

        if ($wasDefault) {
            // Promote the oldest remaining card so auto-renewals
            // keep working; syncLegacyColumns clears the legacy
            // mirror when none remain.
            ($user->savedPaymentMethods()->oldest('id')->first()?->markAsDefault())
                ?? SavedPaymentMethod::syncLegacyColumns($user);
        }

        return back()->with('status', __('Card removed.'));
    }

    public function saveCard(Request $request)
    {
        $gateway = app(GatewayManager::class)->find('stripe', requireEnabled: true);
        abort_unless($gateway && $gateway->supportsBillingAgreements(), 422);

        try {
            return redirect()->away($gateway->createBillingAgreement($request->user()));
        } catch (HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['card' => __('We could not verify the saved card. Please try again.')]);
        }
    }

    public function autoRenew(Request $request, Invoice $invoice)
    {
        abort_unless($invoice->user_id === auth()->id() && $invoice->isPayable(), 403);

        $user = $request->user();

        // Saved cards are a Stripe capability regardless of which
        // gateway the invoice was opened with (a manual invoice must
        // still be chargeable to the saved card). When the invoice
        // belongs to a Stripe instance, charge through that instance
        // (its account holds the saved payment methods).
        $manager = app(GatewayManager::class);
        $gateway = null;

        if ($invoice->gateway_instance_id) {
            $candidate = $manager->findByInstanceId((int) $invoice->gateway_instance_id, true);

            if ($candidate && $candidate->slug() === 'stripe') {
                $gateway = $candidate;
            }
        }

        $gateway ??= $manager->find('stripe', true);

        if ($gateway && $gateway->supportsBillingAgreements() && $gateway->charge($invoice, $user)) {
            return redirect()->route('invoices.show', $invoice)->with('status', __('Charged to saved card.'));
        }

        return back()->withErrors(['gateway' => $this->savedCardFailureMessage($invoice)]);
    }

    /**
     * Translate the last recorded charge failure into an actionable
     * customer message instead of one generic line for every cause.
     */
    protected function savedCardFailureMessage(Invoice $invoice): string
    {
        $failure = $invoice->payments()
            ->where('status', 'failed')
            ->latest('id')
            ->first();

        $code = (string) ($failure?->raw['code'] ?? '');
        $decline = (string) ($failure?->raw['decline_code'] ?? '');
        $reason = (string) ($failure?->raw['failure'] ?? '');

        if (in_array($code, ['authentication_required', 'payment_intent_authentication_failure'], true)
            || str_contains($reason, 'requires_action')
            || str_contains($reason, 'authentication')) {
            return __('Your card needs verification. Pay via the Stripe checkout to confirm it.');
        }

        if (in_array($code, ['card_declined', 'expired_card'], true)
            || in_array($decline, ['insufficient_funds', 'card_declined', 'generic_decline', 'expired_card'], true)
            || str_contains($reason, 'declined')) {
            return __('Your saved card was declined. Try another card or pay manually.');
        }

        return __('Saved card charge failed. Pay manually.');
    }

    public function destroyToken(int $tokenId)
    {
        $token = auth()->user()->tokens()->whereKey($tokenId)->firstOrFail();
        $token->delete();

        return back()->with('status', __('Token revoked.'));
    }
}
