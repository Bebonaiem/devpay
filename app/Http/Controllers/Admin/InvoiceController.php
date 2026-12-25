<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\WalletTransaction;
use App\Services\BillingService;
use App\Services\GatewayManager;
use App\Services\NotificationService;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class InvoiceController extends Controller
{
    public function index()
    {
        $q = trim((string) request('q', ''));
        $gateway = trim((string) request('gateway', ''));
        $status = trim((string) request('status', ''));
        $claimed = request('claimed') === '1';

        $invoices = Invoice::query()->with('user')
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('id', $q)
                        ->orWhere('number', 'like', "%{$q}%")
                        ->orWhere('status', $q)
                        ->orWhere('type', $q)
                        ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%"));
                });
            })
            ->when($gateway !== '', fn ($query) => $query->where('gateway', $gateway))
            ->when(in_array($status, [Invoice::STATUS_PENDING, Invoice::STATUS_OVERDUE, Invoice::STATUS_PAID, Invoice::STATUS_REFUNDED, Invoice::STATUS_CANCELLED], true), fn ($query) => $query->where('status', $status))
            ->when($claimed, fn ($query) => $query->whereNotNull('meta->manual_claim->claimed_at'))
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

        if (! $invoice->isPayable()) {
            return back()->withErrors(['invoice' => __('This invoice is already settled.')]);
        }

        $billing->markInvoicePaid($invoice, 'manual', 'manual-'.$invoice->id, []);
        ActivityLog::record('invoice.marked_paid', $invoice);

        return back()->with('status', __('Invoice marked as paid.'));
    }

    /**
     * Download the proof-of-transfer a customer attached to a manual
     * payment claim. Finance staff only (route group + role check).
     */
    public function proof(Invoice $invoice)
    {
        abort_unless(auth()->user()->hasAnyRole(['admin', 'accountant']), 403);

        $claim = $invoice->meta['manual_claim'] ?? null;
        abort_unless($claim['proof_path'] ?? null, 404);

        return Storage::disk('local')->download(
            $claim['proof_path'],
            $claim['proof_name'] ?? basename($claim['proof_path'])
        );
    }

    /** Push the due date out by N days (dunning flexibility for pending/overdue invoices). */
    public function extendDueDate(Request $request, Invoice $invoice)
    {
        abort_unless($request->user()->hasAnyRole(['admin', 'accountant']), 403);

        $data = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:3650'],
        ]);

        if (! $invoice->isPayable()) {
            return back()->withErrors(['invoice' => __('Only pending or overdue invoices can be extended.')]);
        }

        $base = $invoice->due_date && $invoice->due_date->isFuture()
            ? $invoice->due_date
            : today();

        $invoice->update([
            'due_date' => $base->copy()->addDays((int) $data['days']),
            'status' => Invoice::STATUS_PENDING,
        ]);

        ActivityLog::record('invoice.due_date_extended', $invoice, [
            'days' => (int) $data['days'],
            'due_date' => $invoice->due_date->format('Y-m-d'),
        ]);

        return back()->with('status', __('Invoice due date extended by :days day(s).', ['days' => (int) $data['days']]));
    }

    /** Re-send the invoice email to the customer (created notice or paid receipt). */
    public function resendEmail(Request $request, Invoice $invoice)
    {
        abort_unless($request->user()->hasAnyRole(['admin', 'accountant']), 403);

        $event = match ($invoice->status) {
            Invoice::STATUS_PAID => 'invoice.paid',
            Invoice::STATUS_PENDING, Invoice::STATUS_OVERDUE => 'invoice.created',
            default => null,
        };

        if ($event === null) {
            return back()->withErrors(['invoice' => __('This invoice cannot be re-sent.')]);
        }

        app(NotificationService::class)->send($event, $invoice->user, ['invoice' => $invoice]);

        ActivityLog::record('invoice.email_resent', $invoice, ['event' => $event]);

        return back()->with('status', __('Invoice email resent.'));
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
                $wallet->credit($locked->user, $walletPaid, WalletTransaction::REASON_REFUND, $locked, (string) $locked->currency);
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

        if ($invoice->status !== Invoice::STATUS_PAID) {
            return back()->withErrors(['invoice' => __('Only paid invoices can be refunded.')]);
        }

        $driver = $invoice->gateway_instance_id
            ? $gateways->findByInstanceId((int) $invoice->gateway_instance_id)
            : $gateways->find((string) ($invoice->gateway ?? ''));

        if (! $driver || ! method_exists($driver, 'refund')) {
            return back()->withErrors(['invoice' => __('Refunds are not supported by this gateway.')]);
        }

        $result = $driver->refund($invoice);

        if (! $result['ok']) {
            return back()->withErrors(['invoice' => $result['message']]);
        }

        ActivityLog::record('invoice.refunded', $invoice, ['ok' => true]);

        return back()->with('status', $result['message']);
    }
}
