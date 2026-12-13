<?php

namespace App\Http\Controllers;

use App\Models\Currency;
use App\Models\Invoice;
use App\Models\Referral;
use App\Models\Service;

class DashboardController extends Controller
{
    public function index()
    {
        $user = auth()->user();

        $dueQuery = $user->invoices()
            ->whereIn('status', [Invoice::STATUS_PENDING, Invoice::STATUS_OVERDUE]);

        $due = (clone $dueQuery)->orderBy('due_date')->get();
        $dueTotal = (float) $due->sum(fn (Invoice $i) => $i->baseTotal());

        $services = $user->services()->with('product')->latest()->take(6)->get();

        $expiring = $user->services()->with('product')
            ->where('status', Service::STATUS_ACTIVE)
            ->where('expires_at', '<', now()->addDays(30))
            ->orderBy('expires_at')->take(5)->get();

        $tickets = $user->tickets()->latest()->take(4)->get();
        $openTickets = $user->tickets()->whereIn('status', ['open', 'client-reply'])->count();

        $referralsCount = Referral::query()->where('referrer_id', $user->id)->count();
        $referralsEarned = (float) Referral::query()->where('referrer_id', $user->id)->where('status', 'credited')
            ->get(['reward', 'currency'])
            ->sum(fn (Referral $r) => Currency::convertToBase((float) $r->reward, (string) ($r->currency ?: Currency::baseCode())));

        return view('dashboard', compact(
            'user', 'due', 'dueTotal', 'services', 'expiring', 'tickets', 'openTickets', 'referralsCount', 'referralsEarned'
        ));
    }
}
