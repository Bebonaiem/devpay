<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ExtensionManager;
use App\Services\GatewayManager;
use App\Services\ServerManager;
use App\Services\ThemeService;

class DeveloperDocController extends Controller
{
    public function index(
        GatewayManager $gateways,
        ServerManager $servers,
        ExtensionManager $extensions,
        ThemeService $themes
    ) {
        abort_unless(auth()->user()?->hasRole('admin'), 403);

        return view('admin.developer-docs.index', [
            'counts' => [
                'gateways' => $gateways->all()->count(),
                'servers' => $servers->all()->count(),
                'extensions' => $extensions->all()->count(),
                'themes' => $themes->all()->count(),
            ],
        ]);
    }
}
