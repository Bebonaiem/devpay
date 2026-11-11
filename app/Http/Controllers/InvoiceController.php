<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\BillingService;
use App\Services\GatewayManager;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    public function index()
    {
        $invoices = auth()->user()->invoices()->latest()->paginate(15);

        return view('invoices.index', compact('invoices'));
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

        $gateway = app(GatewayManager::class)->find((string) ($data['gateway'] ?? ''));

        abort_if(! $gateway, 422, 'Gateway not available.');

        return redirect()->away($gateway->pay($invoice));
    }

    public function pdf(Invoice $invoice)
    {
        abort_unless($invoice->user_id === auth()->id(), 403);
        $invoice->load('user', 'order.items.product', 'service.product', 'payments');

        $pdf = Pdf::loadView('invoices.pdf', compact('invoice'));

        return $pdf->download("invoice-{$invoice->displayNumber()}.pdf");
    }
}
