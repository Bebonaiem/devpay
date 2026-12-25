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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index()
    {
        $q = trim((string) request('q', ''));

        $users = User::query()->with(['roles', 'walletBalances', 'lastLogin'])
            ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"))
            ->latest()->paginate(20)->withQueryString();

        return view('admin.users.index', compact('users'));
    }

    public function show(User $user)
    {
        $user->load('services.product', 'invoices', 'walletTransactions', 'lastLogin');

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

        if ($amount > 0) {
            app(NotificationService::class)->send('wallet.credited', $user->fresh(), [
                'amount' => '+'.$amount.' '.$code,
                'balance' => $wallet->balance($user->fresh(), $code).' '.$code,
            ]);
        }

        ActivityLog::record('user.balance_adjusted', $user, ['amount' => $amount, 'currency' => $code]);

        return back()->with('status', __('Balance updated.'));
    }

    /** Re-send the verification code email (admin-only support action). */
    public function resendVerification(Request $request, User $user)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        if ($user->email_verified_at) {
            return back()->withErrors(['user' => __('User is already verified.')]);
        }

        $code = $user->issueVerificationCode();
        app(NotificationService::class)->send('user.verify', $user, ['code' => $code]);

        ActivityLog::record('user.verification_resent', $user);

        return back()->with('status', __('Verification email sent.'));
    }

    /** Email the user a password reset link (admin never sees the token). */
    public function sendPasswordReset(Request $request, User $user)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        $status = Password::broker()->sendResetLink(['email' => $user->email]);

        if ($status !== Password::RESET_LINK_SENT) {
            return back()->withErrors(['user' => __('Could not send the password reset email.')]);
        }

        ActivityLog::record('user.password_reset_sent', $user);

        return back()->with('status', __('Password reset email sent.'));
    }

    /**
     * Correct a user's email (support action for registration typos):
     * resets verification, revokes tokens and emails a fresh code to
     * the new address so the user proves control of the inbox.
     */
    public function changeEmail(Request $request, User $user)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        $request->merge(['email' => strtolower(trim((string) $request->input('email', '')))]);

        $data = $request->validate([
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
                Rule::notIn([strtolower($user->email)]),
            ],
        ]);

        $old = $user->email;

        $user->forceFill([
            'email' => $data['email'],
            'email_verified_at' => null,
            'remember_token' => Str::random(60),
        ])->save();

        $user->tokens()->delete();

        try {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        } catch (\Throwable) {
            // Session driver is not database-backed.
        }

        $code = $user->issueVerificationCode();
        app(NotificationService::class)->send('user.verify', $user, ['code' => $code]);

        ActivityLog::record('user.email_changed', $user, ['from' => $old, 'to' => $user->email]);

        return back()->with('status', __('Email changed. Verification code sent to the new address.'));
    }

    /**
     * Disable a user's two-factor authentication (support action for
     * lost authenticator devices): clears the secret/recovery codes,
     * revokes API tokens and database sessions so the next sign-in is
     * a fresh password login.
     */
    public function disableTwoFactor(Request $request, User $user)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        if (! $user->hasTwoFactor()) {
            return back()->withErrors(['user' => __('User does not have two-factor authentication enabled.')]);
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
        ])->save();

        $user->tokens()->delete();

        try {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        } catch (\Throwable) {
            // Session driver is not database-backed.
        }

        ActivityLog::record('user.two_factor_disabled', $user);

        return back()->with('status', __('Two-factor authentication disabled for this user.'));
    }

    /** Correct a user's display name (registration typo fix). */
    public function updateName(Request $request, User $user)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
        ]);

        $oldName = $user->name;
        $first = trim($data['first_name']);
        $last = trim((string) ($data['last_name'] ?? ''));

        $user->update([
            'first_name' => $first,
            'last_name' => $last,
            'name' => trim($first.' '.$last),
        ]);

        ActivityLog::record('user.name_updated', $user, ['from' => $oldName, 'to' => $user->name]);

        return back()->with('status', __('Name updated.'));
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

    /** Ban / suspend a client account, revoking all sessions and API tokens immediately. */
    public function ban(Request $request, User $user)
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        abort_if($user->id === $request->user()->id, 422, __('You cannot ban your own account.'));

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $reason = trim((string) ($data['reason'] ?? '')) ?: null;

        $user->forceFill([
            'banned_at' => now(),
            'ban_reason' => $reason,
            'remember_token' => Str::random(60),
        ])->save();

        $user->tokens()->delete();

        try {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        } catch (\Throwable) {
            // Session driver is not database-backed.
        }

        ActivityLog::record('user.banned', $user, ['reason' => $reason]);

        return back()->with('status', __('User account suspended.'));
    }

    /** Lift a ban/suspension on a user account. */
    public function unban(Request $request, User $user)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        $user->forceFill([
            'banned_at' => null,
            'ban_reason' => null,
        ])->save();

        ActivityLog::record('user.unbanned', $user);

        return back()->with('status', __('User account reactivated.'));
    }
}
