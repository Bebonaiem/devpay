<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\BillingService;
use App\Services\GatewayManager;
use App\Support\Locales;
use ArPHP\I18N\Arabic;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    public function index(Request $request)
    {
        $filter = (string) $request->query('status', 'all');
        $query = auth()->user()->invoices();

        $stats = [
            'open' => (float) (clone $query)->whereIn('status', [Invoice::STATUS_PENDING, Invoice::STATUS_OVERDUE])->sum('total'),
            'paid' => (float) (clone $query)->where('status', Invoice::STATUS_PAID)->sum('total'),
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
        $gateways = app(GatewayManager::class)->enabled();

        return view('invoices.show', compact('invoice', 'gateways'));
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

        if ($request->boolean('use_wallet') && (float) $user->balance > 0) {
            $invoice = $billing->applyPartialWallet($user, $invoice);
        }

        if ((float) $invoice->total <= 0) {
            return redirect()->route('invoices.show', $invoice)->with('status', __('Paid from wallet.'));
        }

        $gateway = app(GatewayManager::class)->find((string) ($data['gateway'] ?? ''), requireEnabled: true);

        abort_if(! $gateway, 422, 'Gateway not available.');

        return redirect()->away($gateway->pay($invoice));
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
