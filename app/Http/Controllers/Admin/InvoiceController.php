<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\WalletTransaction;
use App\Services\BillingService;
use App\Services\GatewayManager;
use App\Services\WalletService;
use Illuminate\Support\Facades\DB;

class InvoiceController extends Controller
{
    public function index()
    {
        $q = trim((string) request('q', ''));

        $invoices = Invoice::query()->with('user')
            ->when($q !== '', function ($query) use ($q) {
                $query->where('id', $q)
                    ->orWhere('number', 'like', "%{$q}%")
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
        abort_unless(auth()->user()->hasAnyRole(['admin', 'accountant']), 403);

        $billing->markInvoicePaid($invoice, 'manual', 'manual-'.$invoice->id, []);
        ActivityLog::record('invoice.marked_paid', $invoice);

        return back()->with('status', __('Invoice marked as paid.'));
    }

    public function cancel(Invoice $invoice, WalletService $wallet)
    {
        abort_unless(auth()->user()->hasAnyRole(['admin', 'accountant']), 403);

        if ($invoice->status === Invoice::STATUS_PAID) {
            return back()->withErrors(['invoice' => __('Paid invoices cannot be cancelled.')]);
        }

        DB::transaction(function () use ($invoice, $wallet) {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === Invoice::STATUS_CANCELLED) {
                return;
            }

            $walletPaid = (float) ($locked->meta['wallet_paid'] ?? 0);

            if ($walletPaid > 0 && $locked->user) {
                $wallet->credit($locked->user, $walletPaid, WalletTransaction::REASON_REFUND, $locked);
                $locked->payments()->where('gateway', 'wallet')->where('status', 'succeeded')->update(['status' => 'refunded']);
            }

            $meta = $locked->meta ?? [];
            if ($walletPaid > 0) {
                $meta['wallet_refunded'] = $walletPaid;
                unset($meta['wallet_paid']);
            }

            $locked->update([
                'status' => Invoice::STATUS_CANCELLED,
                'meta' => $meta,
            ]);
        });

        ActivityLog::record('invoice.cancelled', $invoice);

        return back()->with('status', __('Invoice cancelled.'));
    }

    public function refund(Invoice $invoice, GatewayManager $gateways)
    {
        abort_unless(auth()->user()->hasAnyRole(['admin', 'accountant']), 403);

        $driver = $gateways->find((string) ($invoice->gateway ?? ''));

        if (! $driver || ! method_exists($driver, 'refund')) {
            return back()->withErrors(['invoice' => __('Refunds are not supported by this gateway.')]);
        }

        $result = $driver->refund($invoice);
        ActivityLog::record('invoice.refunded', $invoice, ['ok' => $result['ok']]);

        if (! $result['ok']) {
            return back()->withErrors(['invoice' => $result['message']]);
        }

        return back()->with('status', $result['message']);
    }
}
