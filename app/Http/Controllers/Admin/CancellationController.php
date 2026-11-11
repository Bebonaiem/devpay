<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CancellationRequest;
use App\Services\NotificationService;
use App\Services\ProvisioningService;

class CancellationController extends Controller
{
    public function index()
    {
        $requests = CancellationRequest::query()->with(['user', 'service.product'])
            ->latest()->paginate(20);

        return view('admin.cancellations.index', compact('requests'));
    }

    public function approve(CancellationRequest $cancellation, ProvisioningService $provisioning, NotificationService $notifications)
    {
        abort_unless($cancellation->status === 'pending', 422);

        $provisioning->terminateServer($cancellation->service);
        $cancellation->update(['status' => 'approved', 'decided_at' => now()]);

        $notifications->send('cancellation.decided', $cancellation->user, [
            'service' => $cancellation->service, 'decision' => 'approved',
        ]);

        ActivityLog::record('cancellation.approved', $cancellation);

        return back()->with('status', __('Cancellation approved and service terminated.'));
    }

    public function reject(CancellationRequest $cancellation, NotificationService $notifications)
    {
        abort_unless($cancellation->status === 'pending', 422);

        $cancellation->update(['status' => 'rejected', 'decided_at' => now()]);

        $notifications->send('cancellation.decided', $cancellation->user, [
            'service' => $cancellation->service, 'decision' => 'rejected',
        ]);

        ActivityLog::record('cancellation.rejected', $cancellation);

        return back()->with('status', __('Cancellation rejected.'));
    }
}
