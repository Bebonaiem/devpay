<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Services\BillingService;
use App\Services\GatewayManager;

class InvoiceController extends Controller
{
    public function index()
    {
        $q = trim((string) request('q', ''));

        $invoices = Invoice::query()->with('user')
            ->when($q !== '', function ($query) use ($q) {
                $query->where('id', $q)
                    ->orWhere('status', $q)
                    ->orWhere('type', $q)
                    ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%"));
            })
            ->latest()->paginate(20)->withQueryString();

        return view('admin.invoices.index', compact('invoices'));
    }

    public function show(Invoice $invoice)
    {
        $invoice->load('user', 'order.items.product', 'service.product', 'payments');

        return view('admin.invoices.show', compact('invoice'));
    }

    public function markPaid(Invoice $invoice, BillingService $billing)
    {
        $billing->markInvoicePaid($invoice, 'manual', 'manual-'.$invoice->id, []);
        ActivityLog::record('invoice.marked_paid', $invoice);

        return back()->with('status', __('Invoice marked as paid.'));
    }

    public function cancel(Invoice $invoice)
    {
        if ($invoice->status === Invoice::STATUS_PAID) {
            return back()->withErrors(['invoice' => __('Paid invoices cannot be cancelled.')]);
        }

        $invoice->update(['status' => Invoice::STATUS_CANCELLED]);
        ActivityLog::record('invoice.cancelled', $invoice);

        return back()->with('status', __('Invoice cancelled.'));
    }

    public function refund(Invoice $invoice, GatewayManager $gateways)
    {
        $driver = $gateways->find((string) ($invoice->gateway ?? ''));

        if (! $driver || ! method_exists($driver, 'refund')) {
            return back()->withErrors(['invoice' => __('Refunds are not supported by this gateway.')]);
        }

        $result = $driver->refund($invoice);
        ActivityLog::record('invoice.refunded', $invoice, ['ok' => $result['ok']]);

        return back()->with($result['ok'] ? 'status' : 'gateway_error', $result['message']);
    }
}
