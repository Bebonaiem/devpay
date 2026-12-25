<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

class DashboardController extends Controller
{
    public function index()
    {
        $stats = Cache::remember('admin.kpis', 60, fn () => [
            'revenue' => (float) Invoice::query()->where('status', Invoice::STATUS_PAID)
                ->get(['total', 'currency', 'meta'])->sum(fn (Invoice $i) => $i->baseTotal()),
            'pending_invoices' => Invoice::query()->where('status', Invoice::STATUS_PENDING)->count(),
            'overdue' => Invoice::query()->where('status', Invoice::STATUS_OVERDUE)->count(),
            'services_active' => Service::query()->where('status', Service::STATUS_ACTIVE)->count(),
            'services_suspended' => Service::query()->where('status', Service::STATUS_SUSPENDED)->count(),
            'orders' => Order::query()->count(),
            'clients' => User::query()->role('client')->count(),
            'open_tickets' => Ticket::query()->whereIn('status', ['open', 'client-reply'])->count(),
        ]);

        $recentInvoices = Invoice::query()->with('user')->latest()->take(8)->get();
        $recentOrders = Order::query()->with('user')->latest()->take(8)->get();

        $start = now()->subMonths(5)->startOfMonth();
        $paidByMonth = Invoice::query()
            ->where('status', Invoice::STATUS_PAID)
            ->where('paid_at', '>=', $start)
            ->get(['total', 'currency', 'meta', 'paid_at'])
            ->groupBy(fn ($inv) => $inv->paid_at->format('Y-m'))
            ->map(fn ($group) => round((float) $group->sum(fn (Invoice $i) => $i->baseTotal()), 2));

        $monthlyRevenue = [];
        for ($i = 5; $i >= 0; $i--) {
            $m = now()->subMonths($i);
            $key = $m->format('Y-m');
            $monthlyRevenue[] = [
                'label' => $m->format('M Y'),
                'total' => (float) ($paidByMonth[$key] ?? 0),
            ];
        }

        $announcements = Announcement::visible()->whereIn('audience', ['all', 'staff'])->take(5)->get();

        return view('admin.dashboard', compact('stats', 'recentInvoices', 'recentOrders', 'monthlyRevenue', 'announcements'));
    }
}
