<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Extension as ExtensionModel;
use App\Services\ExtensionManager;
use App\Services\Extensions\UploadExtensionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class ExtensionController extends Controller
{
    public function index(ExtensionManager $extensions)
    {
        return view('admin.extensions.index', [
            'extensions' => $extensions->all(),
        ]);
    }

    public function upload(Request $request, UploadExtensionService $uploader)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        $request->validate([
            'extension' => ['required', 'file', 'mimes:zip', 'max:10240'],
        ]);

        $stored = $request->file('extension')->storeAs('extensions', uniqid().'.zip');
        $storedPath = Storage::disk('local')->path($stored);

        try {
            $result = $uploader->handle($storedPath);
        } catch (\Throwable $e) {
            return back()->withErrors(['extension' => $e->getMessage()]);
        } finally {
            File::delete($storedPath);
        }

        ActivityLog::record('extension.uploaded', null, [
            'type' => $result['type'],
            'class' => $result['class'],
            'updating' => $result['updating'],
        ]);

        return back()->with('status', __('Extension installed: :class (:type).', [
            'class' => $result['class'],
            'type' => $result['type'],
        ]));
    }

    public function toggle(ExtensionManager $extensions, string $slug)
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);

        $meta = $extensions->all()->firstWhere('slug', $slug);
        abort_if(! $meta, 404);

        $row = ExtensionModel::query()->updateOrCreate(
            ['type' => 'other', 'extension' => $slug],
            ['name' => $meta['name'], 'enabled' => ! $meta['enabled']]
        );

        ActivityLog::record('extension.toggled', null, ['extension' => $slug, 'enabled' => $row->enabled]);

        return back()->with('status', __('Extension saved.'));
    }

    public function destroy(ExtensionManager $extensions, string $slug)
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);

        $meta = $extensions->all()->firstWhere('slug', $slug);
        abort_if(! $meta, 404);

        try {
            $extensions->find($slug)?->uninstalled();
        } catch (\Throwable) {
            // Uninstall hooks are best-effort.
        }

        File::deleteDirectory($meta['dir']);
        ExtensionModel::query()->where('extension', $slug)->delete();

        ActivityLog::record('extension.uninstalled', null, ['extension' => $slug]);

        return back()->with('status', __('Extension deleted.'));
    }
}
