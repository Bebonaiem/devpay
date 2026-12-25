<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SessionController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        $q = trim((string) $request->query('q', ''));
        $driver = (string) config('session.driver');

        if ($driver !== 'database') {
            return view('admin.sessions.index', [
                'driver' => $driver,
                'sessions' => collect(),
                'currentId' => $request->session()->getId(),
                'total' => 0,
            ]);
        }

        $query = DB::table('sessions')
            ->leftJoin('users', 'users.id', '=', 'sessions.user_id')
            ->select([
                'sessions.id',
                'sessions.user_id',
                'sessions.ip_address',
                'sessions.user_agent',
                'sessions.last_activity',
                'users.name as user_name',
                'users.email as user_email',
            ])
            ->when($q !== '', function ($builder) use ($q) {
                $builder->where(function ($sub) use ($q) {
                    $sub->where('users.name', 'like', "%{$q}%")
                        ->orWhere('users.email', 'like', "%{$q}%")
                        ->orWhere('sessions.ip_address', 'like', "%{$q}%")
                        ->orWhere('sessions.user_agent', 'like', "%{$q}%");
                });
            })
            ->orderByDesc('sessions.last_activity');

        $sessions = $query->paginate(30)->withQueryString();
        $sessions->getCollection()->transform(function ($row) {
            $row->last_active = Carbon::createFromTimestamp((int) $row->last_activity);

            return $row;
        });

        return view('admin.sessions.index', [
            'driver' => $driver,
            'sessions' => $sessions,
            'currentId' => $request->session()->getId(),
            'total' => DB::table('sessions')->count(),
        ]);
    }

    public function destroy(Request $request, string $id)
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        if ($id === $request->session()->getId()) {
            return back()->withErrors(['session' => __('You cannot terminate your own current session here.')]);
        }

        $row = DB::table('sessions')->where('id', $id)->first();
        if ($row) {
            DB::table('sessions')->where('id', $id)->delete();
            ActivityLog::record('session.revoked', null, ['user_id' => $row->user_id, 'ip' => $row->ip_address]);
        }

        return back()->with('status', __('Session terminated.'));
    }

    public function destroyForUser(Request $request, User $user)
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        $deleted = DB::table('sessions')
            ->where('user_id', $user->id)
            ->when($user->id === $request->user()->id, fn ($q) => $q->where('id', '!=', $request->session()->getId()))
            ->delete();

        ActivityLog::record('session.revoked_all_for_user', $user, ['count' => $deleted]);

        return back()->with('status', __('Terminated :n session(s).', ['n' => $deleted]));
    }
}
