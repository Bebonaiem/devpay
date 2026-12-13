<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\User;
use App\Services\BillingService;
use App\Services\GatewayManager;
use App\Services\NotificationService;
use App\Services\OutgoingWebhookService;
use App\Services\WalletService;
use App\Support\Locales;
use ArPHP\I18N\Arabic;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class InvoiceController extends Controller
{
    public function index(Request $request)
    {
        $filter = (string) $request->query('status', 'all');
        $query = auth()->user()->invoices();

        // Cross-currency aggregates are summed in base equivalents.
        $stats = [
            'open' => (float) (clone $query)->whereIn('status', [Invoice::STATUS_PENDING, Invoice::STATUS_OVERDUE])
                ->get(['total', 'currency', 'meta'])->sum(fn (Invoice $i) => $i->baseTotal()),
            'paid' => (float) (clone $query)->where('status', Invoice::STATUS_PAID)
                ->get(['total', 'currency', 'meta'])->sum(fn (Invoice $i) => $i->baseTotal()),
            'all' => (clone $query)->count(),
            'unpaid' => (clone $query)->whereIn('status', [Invoice::STATUS_PENDING, Invoice::STATUS_OVERDUE])->count(),
            'paid_count' => (clone $query)->where('status', Invoice::STATUS_PAID)->count(),
        ];

        $invoices = $query->with('order')
            ->when($filter === 'unpaid', fn ($q) => $q->whereIn('status', [Invoice::STATUS_PENDING, Invoice::STATUS_OVERDUE]))
            ->when($filter === 'paid', fn ($q) => $q->where('status', Invoice::STATUS_PAID))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('invoices.index', compact('invoices', 'stats', 'filter'));
    }

    public function show(Invoice $invoice)
    {
        abort_unless($invoice->user_id === auth()->id(), 403);
        $invoice->load('payments');
        $gateways = app(GatewayManager::class)->enabledEntries();
        $walletBalance = app(WalletService::class)->balance(auth()->user(), (string) $invoice->currency);

        return view('invoices.show', compact('invoice', 'gateways', 'walletBalance'));
    }

    public function pay(Request $request, Invoice $invoice, BillingService $billing)
    {
        abort_unless($invoice->user_id === auth()->id() && $invoice->isPayable(), 403);

        $data = $request->validate([
            'gateway' => ['nullable', 'string'],
            'use_wallet' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();

        if ($request->boolean('use_wallet') && $billing->payWithWallet($user, $invoice)) {
            return redirect()->route('invoices.show', $invoice)->with('status', __('Paid from wallet.'));
        }

        // Partial wallet credit first (same as checkout), then the
        // gateway charges only the remainder.
        $user->refresh();

        if ($request->boolean('use_wallet') && app(WalletService::class)->balance($user, (string) $invoice->currency) > 0) {
            $invoice = $billing->applyPartialWallet($user, $invoice);
        }

        if ((float) $invoice->total <= 0) {
            return redirect()->route('invoices.show', $invoice)->with('status', __('Paid from wallet.'));
        }

        $gateway = app(GatewayManager::class)->resolveSelection((string) ($data['gateway'] ?? ''), true);

        abort_if(! $gateway, 422, 'Gateway not available.');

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

    /**
     * Manual payments: the customer tells us they already transferred
     * the money (reference + optional proof screenshot). Finance staff
     * are notified and approve from the admin panel.
     */
    public function claimManualPayment(Request $request, Invoice $invoice)
    {
        abort_unless($invoice->user_id === $request->user()->id, 403);
        abort_unless($invoice->gateway === 'manual', 422, __('This invoice is not a manual payment.'));
        abort_unless($invoice->isPayable(), 422, __('This invoice can no longer be paid.'));

        $data = $request->validate([
            'reference' => ['nullable', 'string', 'max:120'],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);

        $claim = [
            'reference' => $data['reference'] ?? null,
            'claimed_at' => now()->toIso8601String(),
        ];

        if ($proof = $request->file('proof')) {
            $claim['proof_path'] = $proof->store('invoice-proofs');
            $claim['proof_name'] = $proof->getClientOriginalName();
        } elseif ($existing = $invoice->meta['manual_claim'] ?? null) {
            // Re-claiming without a new file keeps the previous proof.
            $claim['proof_path'] = $existing['proof_path'] ?? null;
            $claim['proof_name'] = $existing['proof_name'] ?? null;
        }

        $invoice->update(['meta' => array_merge($invoice->meta ?? [], ['manual_claim' => $claim])]);

        ActivityLog::record('invoice.manual_claimed', $invoice, ['reference' => $claim['reference']]);

        $notifications = app(NotificationService::class);
        // whereHas instead of the role() scope: a missing role row must
        // never turn a customer claim into a 500.
        $staffMembers = User::query()
            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['admin', 'accountant']))
            ->get();

        foreach ($staffMembers as $staff) {
            $notifications->send('invoice.manual_claimed', $staff, [
                'invoice' => $invoice,
                'reference' => $claim['reference'],
                'customer_name' => $request->user()->name,
            ]);
        }

        app(OutgoingWebhookService::class)->dispatch('invoice.manual_claimed', [
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->displayNumber(),
            'reference' => $claim['reference'],
        ]);

        return back()->with('status', __('Payment claim submitted. Our team will review it and approve your invoice shortly.'));
    }

    public function pdf(Invoice $invoice)
    {
        abort_unless($invoice->user_id === auth()->id(), 403);
        $invoice->load('user', 'order.items.product', 'service.product', 'payments');

        $html = view('invoices.pdf', compact('invoice'))->render();

        // DomPDF does not shape Arabic (letters render reversed and
        // disconnected). For RTL locales, pre-shape Arabic runs into
        // presentation forms in visual order with ArPHP, then render
        // the (already visual) HTML left-to-right.
        if (Locales::isRtl(app()->getLocale())) {
            $arabic = new Arabic;
            $html = preg_replace_callback(
                '/((?:[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{08A0}-\x{08FF}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]+)(?:\s+(?1))*)/u',
                fn ($matches) => $arabic->utf8Glyphs($matches[0], 50, hindo: false),
                $html
            ) ?? $html;
        }

        $pdf = Pdf::loadHTML($html);

        return $pdf->download("invoice-{$invoice->displayNumber()}.pdf");
    }
}
