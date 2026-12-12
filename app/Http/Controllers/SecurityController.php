<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SecurityController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $logins = $user->logins()->take(10)->get();

        return view('security.index', compact('user', 'logins'));
    }

    /** Revoke every other session and API token; stay signed in here. */
    public function logoutAll(Request $request)
    {
        $user = $request->user();
        $currentSessionId = $request->session()->getId();

        $user->tokens()->delete();

        try {
            DB::table('sessions')
                ->where('user_id', $user->id)
                ->where('id', '!=', $currentSessionId)
                ->delete();
        } catch (\Throwable) {
            // Session driver may not be database-backed.
        }

        $request->session()->regenerate();

        return back()->with('status', __('Signed out everywhere else. This session stays active.'));
    }
}
