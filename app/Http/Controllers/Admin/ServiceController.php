<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Service;
use App\Services\ProvisioningService;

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
        $provisioning->suspendServer($service);
        ActivityLog::record('service.suspended', $service);

        return back()->with('status', __('Service suspended.'));
    }

    public function unsuspend(Service $service, ProvisioningService $provisioning)
    {
        $provisioning->unsuspendServer($service);
        ActivityLog::record('service.unsuspended', $service);

        return back()->with('status', __('Service unsuspended.'));
    }

    public function terminate(Service $service, ProvisioningService $provisioning)
    {
        $provisioning->terminateServer($service);
        ActivityLog::record('service.terminated', $service);

        return back()->with('status', __('Service terminated.'));
    }

    public function retry(Service $service, ProvisioningService $provisioning)
    {
        $provisioning->createServer($service->fresh());
        ActivityLog::record('service.provision_retried', $service);

        return back()->with('status', __('Provisioning retried.'));
    }

    public function sync(Service $service, ProvisioningService $provisioning)
    {
        $ok = $provisioning->syncFromPanel($service->fresh());

        return back()->with('status', $ok ? __('Synced from panel.') : __('Nothing to sync.'));
    }
}
