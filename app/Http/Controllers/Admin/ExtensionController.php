<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Extension as ExtensionModel;
use App\Models\Setting;
use App\Services\ExtensionManager;
use App\Services\Extensions\UploadExtensionService;
use App\Services\GatewayManager;
use App\Services\ServerManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class ExtensionController extends Controller
{
    /** @var array<int, string> */
    protected const BUILTIN_GATEWAYS = ['stripe', 'paypal', 'manual'];

    /** @var array<int, string> */
    protected const BUILTIN_SERVERS = ['pterodactyl'];

    public function index(
        ExtensionManager $extensions,
        GatewayManager $gateways,
        ServerManager $servers,
        UploadExtensionService $uploader
    ) {
        return view('admin.extensions.index', [
            'staged' => $uploader->staged(),
            'extensions' => $extensions->all(),
            'gateways' => $gateways->all()->map(fn (array $g) => $g + [
                'builtin' => in_array($g['slug'], self::BUILTIN_GATEWAYS, true),
            ]),
            'servers' => $servers->all()->map(fn (array $s) => $s + [
                'builtin' => in_array($s['slug'], self::BUILTIN_SERVERS, true),
            ]),
        ]);
    }

    public function upload(Request $request, UploadExtensionService $uploader)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        $request->validate([
            'extension' => ['required', 'file', 'mimes:zip', 'max:10240'],
        ]);

        $file = $request->file('extension');
        $stored = $file->storeAs('extensions', uniqid().'.zip');
        $storedPath = Storage::disk('local')->path($stored);

        try {
            $result = $uploader->stage($storedPath, (string) $file->getClientOriginalName(), $request->user()->id);
        } catch (\Throwable $e) {
            return back()->withErrors(['extension' => $e->getMessage()]);
        } finally {
            File::delete($storedPath);
        }

        ActivityLog::record('extension.staged', null, [
            'id' => $result['id'],
            'type' => $result['type'],
            'class' => $result['class'],
            'slug' => $result['slug'],
            'filename' => $result['filename'],
        ]);

        return back()->with('status', __('Uploaded :name and detected as :type. Click Install when ready.', [
            'name' => $result['name'],
            'type' => $this->typeLabel($result['type']),
        ]));
    }

    public function installStaged(Request $request, UploadExtensionService $uploader, string $id)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        try {
            $result = $uploader->installStaged($id);
        } catch (\Throwable $e) {
            return back()->withErrors(['extension' => $e->getMessage()]);
        }

        ActivityLog::record('extension.installed', null, [
            'type' => $result['type'],
            'class' => $result['class'],
            'slug' => $result['slug'],
            'updating' => $result['updating'],
        ]);

        return back()->with('status', $result['updating']
            ? __('Updated :class (:type).', ['class' => $result['class'], 'type' => $this->typeLabel($result['type'])])
            : __('Installed :class (:type).', ['class' => $result['class'], 'type' => $this->typeLabel($result['type'])]));
    }

    public function destroyStaged(Request $request, UploadExtensionService $uploader, string $id)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        try {
            $removed = $uploader->deleteStaged($id);
        } catch (\Throwable $e) {
            return back()->withErrors(['extension' => $e->getMessage()]);
        }

        ActivityLog::record('extension.staged_deleted', null, [
            'id' => $id,
            'type' => $removed['type'],
            'class' => $removed['class'],
            'filename' => $removed['filename'] ?? null,
        ]);

        return back()->with('status', __('Uploaded package deleted from server.'));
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

    public function destroyInstalled(GatewayManager $gateways, ServerManager $servers, string $type, string $slug)
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);

        $slug = strtolower($slug);

        if ($type === 'gateway') {
            abort_if(in_array($slug, self::BUILTIN_GATEWAYS, true), 422, __('Built-in gateways cannot be deleted.'));
            $meta = $gateways->all()->firstWhere('slug', $slug);
            abort_if(! $meta, 404);

            File::deleteDirectory($meta['dir']);
            Setting::set("gateway.{$slug}.enabled", '0');
            ActivityLog::record('gateway.uninstalled', null, ['gateway' => $slug]);

            return back()->with('status', __('Gateway deleted.'));
        }

        if ($type === 'server') {
            abort_if(in_array($slug, self::BUILTIN_SERVERS, true), 422, __('Built-in servers cannot be deleted.'));
            $meta = $servers->all()->firstWhere('slug', $slug);
            abort_if(! $meta, 404);

            File::deleteDirectory($meta['dir']);
            Setting::set("server.{$slug}.enabled", '0');
            ActivityLog::record('server.uninstalled', null, ['server' => $slug]);

            return back()->with('status', __('Server deleted.'));
        }

        abort(404);
    }

    protected function typeLabel(string $type): string
    {
        return match ($type) {
            'server' => __('Server'),
            'gateway' => __('Gateway'),
            default => __('Extension'),
        };
    }
}
