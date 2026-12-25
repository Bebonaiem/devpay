<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Services\ThemeService;
use Illuminate\Support\Facades\Artisan;

class ThemeController extends Controller
{
    public function index(ThemeService $themes)
    {
        return view('admin.themes.index', ['themes' => $themes->all()]);
    }

    public function activate(ThemeService $themes, string $slug)
    {
        abort_unless(request()->user()->hasRole('admin'), 403);
        abort_unless($themes->activate($slug), 404);

        Setting::flushCache();
        Artisan::call('view:clear');
        ActivityLog::record('theme.activated', null, ['theme' => $slug]);

        return back()->with('status', __('Theme activated.'));
    }
}
