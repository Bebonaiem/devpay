<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class SecurityController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $logins = $user->logins()->take(10)->get();

        return view('security.index', compact('user', 'logins'));
    }
}
