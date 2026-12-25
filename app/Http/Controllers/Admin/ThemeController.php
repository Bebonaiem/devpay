<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Services\ThemeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

class ThemeController extends Controller
{
    public function index(Request $request, ThemeService $themes)
    {
        $q = mb_strtolower(trim((string) $request->query('q', '')));

        $all = $themes->all()->map(function (array $theme) {
            $dir = base_path('themes/'.$theme['slug']);
            $viewsDir = $dir.'/views';
            $assetsDir = $dir.'/assets';

            $viewCount = is_dir($viewsDir) ? count(File::allFiles($viewsDir)) : 0;
            $assetCount = is_dir($assetsDir) ? count(File::allFiles($assetsDir)) : 0;
            $sizeKb = is_dir($dir)
                ? (int) round(array_sum(array_map(fn ($f) => $f->getSize(), File::allFiles($dir))) / 1024)
                : 0;

            return $theme + [
                'views_count' => $viewCount,
                'assets_count' => $assetCount,
                'size_kb' => $sizeKb,
            ];
        });

        $stats = [
            'total' => $all->count(),
            'active_name' => $all->firstWhere('active', true)['name'] ?? 'Default',
            'total_views' => (int) $all->sum('views_count'),
            'total_size_kb' => (int) $all->sum('size_kb'),
        ];

        $filtered = $q === ''
            ? $all
            : $all->filter(fn (array $t) => str_contains(mb_strtolower($t['name'].' '.$t['slug'].' '.($t['author'] ?? '')), $q))->values();

        return view('admin.themes.index', [
            'themes' => $filtered,
            'stats' => $stats,
            'q' => $request->query('q', ''),
        ]);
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
