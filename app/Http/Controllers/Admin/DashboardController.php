<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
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
            'revenue' => Invoice::query()->where('status', Invoice::STATUS_PAID)->sum('total'),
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

        return view('admin.dashboard', compact('stats', 'recentInvoices', 'recentOrders'));
    }
}
