<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Service;
use App\Services\ProvisioningService;
use Illuminate\Http\Request;

class ServiceController extends Controller
{
    public function index()
    {
        $q = trim((string) request('q', ''));

        $services = Service::query()->with(['user', 'product'])
            ->when($q !== '', function ($query) use ($q) {
                $query->where('id', $q)
                    ->orWhere('status', $q)
                    ->orWhere('ptero_server_id', $q)
                    ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%"));
            })
            ->latest()->paginate(20)->withQueryString();

        return view('admin.services.index', compact('services'));
    }

    public function show(Service $service)
    {
        $service->load('user', 'product', 'invoices');

        return view('admin.services.show', compact('service'));
    }

    public function suspend(Service $service, ProvisioningService $provisioning)
    {
        if (! $provisioning->suspendServer($service)) {
            return back()->withErrors(['service' => __('Suspend failed on the panel. Check server logs.')]);
        }

        ActivityLog::record('service.suspended', $service);

        return back()->with('status', __('Service suspended.'));
    }

    public function unsuspend(Service $service, ProvisioningService $provisioning)
    {
        if (! $provisioning->unsuspendServer($service)) {
            return back()->withErrors(['service' => __('Unsuspend failed on the panel. Check server logs.')]);
        }

        ActivityLog::record('service.unsuspended', $service);

        return back()->with('status', __('Service unsuspended.'));
    }

    /**
     * Bulk suspend/unsuspend from the services index. Runs the sync
     * *Now operations so the response can report exact ok/failed/
     * skipped counts. Terminate stays single-only (admin, destructive).
     */
    public function bulk(Request $request, ProvisioningService $provisioning)
    {
        $data = $request->validate([
            'action' => ['required', 'in:suspend,unsuspend'],
            'ids' => ['required', 'array', 'min:1', 'max:50'],
            'ids.*' => ['integer'],
        ]);

        $eligible = $data['action'] === 'suspend' ? Service::STATUS_ACTIVE : Service::STATUS_SUSPENDED;

        $services = Service::query()->whereIn('id', $data['ids'])->get();
        $skipped = count($data['ids']) - $services->count();
        $ok = 0;
        $failed = 0;

        foreach ($services as $service) {
            if ($service->status !== $eligible) {
                $skipped++;

                continue;
            }

            $done = $data['action'] === 'suspend'
                ? $provisioning->suspendServerNow($service)
                : $provisioning->unsuspendServerNow($service);

            if ($done) {
                $ok++;
                ActivityLog::record($data['action'] === 'suspend' ? 'service.suspended' : 'service.unsuspended', $service);
            } else {
                $failed++;
            }
        }

        $summary = __(':ok done, :failed failed, :skipped skipped.', ['ok' => $ok, 'failed' => $failed, 'skipped' => $skipped]);

        return $failed > 0
            ? back()->withErrors(['bulk' => $summary])
            : back()->with('status', $summary);
    }

    /** Grant extra days onto the expiry (support compensation). Admin-only route group. */
    public function extend(Request $request, Service $service)
    {
        $data = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:3650'],
        ]);

        if ($service->status === Service::STATUS_TERMINATED) {
            return back()->withErrors(['service' => __('Terminated services cannot be extended.')]);
        }

        $base = $service->expires_at && $service->expires_at->isFuture()
            ? $service->expires_at
            : now();

        $service->update(['expires_at' => $base->copy()->addDays((int) $data['days'])]);

        ActivityLog::record('service.extended', $service, ['days' => (int) $data['days']]);

        return back()->with('status', __('Service extended by :days day(s).', ['days' => (int) $data['days']]));
    }

    public function terminate(Service $service, ProvisioningService $provisioning)
    {
        abort_unless(auth()->user()->hasRole('admin'), 403);

        if (! $provisioning->terminateServer($service)) {
            return back()->withErrors(['service' => __('Terminate failed on the panel. Check server logs.')]);
        }

        ActivityLog::record('service.terminated', $service);

        return back()->with('status', __('Service terminated.'));
    }

    public function retry(Service $service, ProvisioningService $provisioning)
    {
        abort_unless(auth()->user()->hasRole('admin'), 403);

        if (! $provisioning->createServer($service->fresh())) {
            return back()->withErrors(['service' => __('Provisioning failed again. Check server logs.')]);
        }

        ActivityLog::record('service.provision_retried', $service);

        return back()->with('status', __('Provisioning retried.'));
    }

    public function sync(Service $service, ProvisioningService $provisioning)
    {
        $ok = $provisioning->syncFromPanel($service->fresh());

        return back()->with('status', $ok ? __('Synced from panel.') : __('Nothing to sync.'));
    }
}
