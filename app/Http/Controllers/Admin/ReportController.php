<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()->hasAnyRole(['admin', 'accountant']), 403);
        // Grouped in PHP (not SQL) so it works on both SQLite and MySQL.
        // Limited to 12 months of paid invoices; totals use conditional aggregates (2 queries).
        $revenueByMonth = Invoice::query()
            ->where('status', Invoice::STATUS_PAID)
            ->where('paid_at', '>=', now()->subMonths(12))
            ->orderBy('paid_at')
            ->get(['paid_at', 'total', 'currency', 'meta'])
            ->groupBy(fn (Invoice $i) => $i->paid_at->format('Y-m'))
            ->map(fn ($group) => (float) $group->sum(fn (Invoice $i) => $i->baseTotal()));

        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $key = now()->subMonths($i)->format('Y-m');
            $months[$key] = (float) ($revenueByMonth[$key] ?? 0);
        }

        $maxMonth = max(1, max($months));

        $ordersByStatus = Order::query()
            ->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');

        $servicesByStatus = Service::query()
            ->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');

        $topProducts = Product::query()->withCount(['services as active_services_count' => fn ($q) => $q->where('status', Service::STATUS_ACTIVE)])->orderByDesc('active_services_count')->take(5)->get();

        $totals = [
            'revenue' => (float) Invoice::query()->where('status', Invoice::STATUS_PAID)->get(['total', 'currency', 'meta'])->sum(fn (Invoice $i) => $i->baseTotal()),
            'revenue_month' => (float) Invoice::query()->where('status', Invoice::STATUS_PAID)->where('paid_at', '>=', now()->startOfMonth())->get(['total', 'currency', 'meta'])->sum(fn (Invoice $i) => $i->baseTotal()),
            'pending' => (float) Invoice::query()->whereIn('status', [Invoice::STATUS_PENDING, Invoice::STATUS_OVERDUE])->get(['total', 'currency', 'meta'])->sum(fn (Invoice $i) => $i->baseTotal()),
            'clients' => User::query()->role('client')->count(),
        ];

        return view('admin.reports.index', compact('months', 'maxMonth', 'ordersByStatus', 'servicesByStatus', 'topProducts', 'totals'));
    }

    public function export(string $type): StreamedResponse
    {
        abort_unless(auth()->user()->hasAnyRole(['admin', 'accountant']), 403);
        $map = [
            'invoices' => fn () => Invoice::query()->with('user')->latest()->cursor(),
            'orders' => fn () => Order::query()->with('user')->latest()->cursor(),
            'services' => fn () => Service::query()->with(['user', 'product'])->latest()->cursor(),
            'users' => fn () => User::query()->latest()->cursor(),
            'payments' => fn () => Payment::query()->with('invoice')->latest()->cursor(),
            'products' => fn () => Product::query()->with('prices')->latest()->cursor(),
        ];

        abort_unless(isset($map[$type]), 404);

        $rows = $map[$type]();

        $columns = match ($type) {
            'invoices' => ['id', 'number', 'user', 'type', 'status', 'total', 'currency', 'due_date', 'paid_at', 'gateway'],
            'orders' => ['id', 'user', 'status', 'total', 'currency', 'created_at'],
            'services' => ['id', 'user', 'product', 'cycle', 'status', 'expires_at', 'ptero_server_id'],
            'users' => ['id', 'name', 'email', 'balance', 'country', 'created_at'],
            'payments' => ['id', 'invoice_id', 'gateway', 'txn_id', 'amount', 'status', 'created_at'],
            'products' => ['id', 'slug', 'name', 'server_type', 'stock', 'active', 'monthly_price', 'setup_fee'],
        };

        return response()->streamDownload(function () use ($rows, $columns, $type) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $columns);

            foreach ($rows as $row) {
                fputcsv($out, array_map($this->sanitizeCell(...), $this->row($type, $row)));
            }

            fclose($out);
        }, "devliopay-{$type}-".now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    /** Neutralize spreadsheet formula injection (=, +, -, @, tab/CR prefixes). */
    protected function sanitizeCell(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        $first = ltrim($value);

        if ($first !== '' && str_contains('=+-@', $first[0])) {
            return "'".$value;
        }

        return $value;
    }

    /** @return array<int, mixed> */
    protected function row(string $type, mixed $row): array
    {
        return match ($type) {
            'invoices' => [$row->id, $row->number, $row->user?->email, $row->type, $row->status, $row->total, $row->currency, $row->due_date?->format('Y-m-d'), $row->paid_at?->format('Y-m-d H:i'), $row->gateway],
            'orders' => [$row->id, $row->user?->email, $row->status, $row->total, $row->currency, $row->created_at->format('Y-m-d H:i')],
            'services' => [$row->id, $row->user?->email, $row->product?->name('en'), $row->cycle, $row->status, $row->expires_at?->format('Y-m-d'), $row->ptero_server_id],
            'users' => [$row->id, $row->name, $row->email, $row->balance, $row->country, $row->created_at->format('Y-m-d H:i')],
            'payments' => [$row->id, $row->invoice_id, $row->gateway, $row->txn_id, $row->amount, $row->status, $row->created_at->format('Y-m-d H:i')],
            'products' => [$row->id, $row->slug, $row->name('en'), $row->server_type, $row->stock, $row->active ? 1 : 0, $row->priceFor('monthly')?->price, $row->setup_fee],
        };
    }
}
