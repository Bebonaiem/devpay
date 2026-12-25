<?php

namespace App\Http\Controllers;

use App\Models\Currency;
use App\Models\Order;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $filter = (string) $request->query('status', 'all');
        $query = auth()->user()->orders();

        $stats = [
            'all' => (clone $query)->count(),
            'paid' => (float) (clone $query)->where('status', Order::STATUS_PAID)
                ->get(['total', 'currency'])
                ->sum(fn (Order $o) => Currency::convertToBase((float) $o->total, (string) $o->currency)),
            'open' => (clone $query)->where('status', Order::STATUS_PENDING)->count(),
            'paid_count' => (clone $query)->where('status', Order::STATUS_PAID)->count(),
            'cancelled_count' => (clone $query)->where('status', Order::STATUS_CANCELLED)->count(),
        ];

        $orders = $query
            ->with(['items.product', 'invoices'])
            ->when(in_array($filter, ['pending', 'paid', 'cancelled'], true), fn ($q) => $q->where('status', $filter))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('orders.index', compact('orders', 'stats', 'filter'));
    }

    public function show(Order $order)
    {
        abort_unless($order->user_id === auth()->id(), 403);
        $order->load(['items.product', 'invoices', 'coupon']);

        return view('orders.show', compact('order'));
    }
}
