<?php

namespace App\Http\Controllers;

use App\Support\Locales;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function edit()
    {
        return view('profile.index', [
            'user' => auth()->user(),
            'countries' => config('devliopay.countries', []),
            'locales' => Locales::all(),
        ]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $localeCodes = array_keys(Locales::all());

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'in:'.implode(',', array_keys(config('devliopay.countries', [])))],
            'lang' => ['required', 'string', Rule::in($localeCodes)],
        ]);

        $user->update([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'name' => trim($data['first_name'].' '.$data['last_name']),
            'country' => $data['country'] ?: null,
            'lang' => $data['lang'],
        ]);

        session(['locale' => $data['lang']]);

        return back()->with('status', __('Profile updated.'));
    }

    public function updatePassword(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'current_password' => $user->canSkipPasswordConfirmation()
                ? ['nullable', 'string']
                : ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user->update([
            'password' => $data['password'],
            'password_set_by_user' => true,
        ]);

        // A password change revokes every other session and API token.
        Auth::logoutOtherDevices($data['password']);
        $user->tokens()->delete();
        $user->forceFill(['remember_token' => Str::random(60)])->save();

        try {
            DB::table('sessions')
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        } catch (\Throwable) {
            // Session driver is not database-backed.
        }

        return back()->with('status', __('Password updated.'));
    }
}
