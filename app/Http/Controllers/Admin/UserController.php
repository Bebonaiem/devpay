<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Currency;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\NotificationService;
use App\Services\WalletService;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function index()
    {
        $q = trim((string) request('q', ''));

        $users = User::query()->with('roles')
            ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"))
            ->latest()->paginate(20)->withQueryString();

        return view('admin.users.index', compact('users'));
    }

    public function show(User $user)
    {
        $user->load('services.product', 'invoices', 'walletTransactions');

        return view('admin.users.show', compact('user'));
    }

    public function adjustBalance(Request $request, User $user, WalletService $wallet)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:-100000', 'max:100000'],
            'currency' => ['nullable', 'string', 'max:8', 'exists:currencies,code,active,1'],
        ]);

        $amount = (float) $data['amount'];
        $code = strtoupper((string) ($data['currency'] ?? Currency::baseCode()));

        if ($amount > 0) {
            $wallet->credit($user, $amount, WalletTransaction::REASON_ADJUST, null, $code);
        } elseif ($amount < 0) {
            $wallet->debit($user, -$amount, WalletTransaction::REASON_ADJUST, null, $code);
        }

        if ($amount !== 0.0) {
            app(NotificationService::class)->send('wallet.credited', $user->fresh(), [
                'amount' => ($amount > 0 ? '+' : '').$amount.' '.$code,
                'balance' => $wallet->balance($user->fresh(), $code).' '.$code,
            ]);
        }

        ActivityLog::record('user.balance_adjusted', $user, ['amount' => $amount, 'currency' => $code]);

        return back()->with('status', __('Balance updated.'));
    }

    public function setRole(Request $request, User $user)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        abort_if($user->id === $request->user()->id, 422, 'You cannot change your own role.');

        $data = $request->validate(['role' => ['required', 'in:admin,support,accountant,client']]);

        $user->syncRoles([$data['role']]);
        ActivityLog::record('user.role_changed', $user, ['role' => $data['role']]);

        return back()->with('status', __('Role updated.'));
    }
}
