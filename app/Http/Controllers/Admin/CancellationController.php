<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CancellationRequest;
use App\Services\NotificationService;
use App\Services\ProvisioningService;
use Illuminate\Support\Facades\DB;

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
        // Claim the decision state first so two staff cannot both approve,
        // without holding a DB row lock while calling the remote panel.
        $service = DB::transaction(function () use ($cancellation) {
            $locked = CancellationRequest::query()->whereKey($cancellation->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'pending', 422);

            $locked->update(['status' => 'processing']);

            return $locked->service;
        });

        if (! $service || ! $provisioning->terminateServer($service)) {
            $cancellation->newQuery()->whereKey($cancellation->id)->where('status', 'processing')->update(['status' => 'pending']);

            return back()->withErrors(['cancellation' => __('Termination failed on the panel; request left pending.')]);
        }

        $cancellation->forceFill(['status' => 'approved', 'decided_at' => now()])->save();

        $notifications->send('cancellation.decided', $cancellation->user, [
            'service' => $service, 'decision' => 'approved',
        ]);

        ActivityLog::record('cancellation.approved', $cancellation);

        return back()->with('status', __('Cancellation approved and service terminated.'));
    }

    public function reject(CancellationRequest $cancellation, NotificationService $notifications)
    {
        DB::transaction(function () use ($cancellation) {
            $locked = CancellationRequest::query()->whereKey($cancellation->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'pending', 422);
            $locked->update(['status' => 'rejected', 'decided_at' => now()]);
            $cancellation->forceFill(['status' => 'rejected', 'decided_at' => now()]);
        });

        $notifications->send('cancellation.decided', $cancellation->user, [
            'service' => $cancellation->service, 'decision' => 'rejected',
        ]);

        ActivityLog::record('cancellation.rejected', $cancellation);

        return back()->with('status', __('Cancellation rejected.'));
    }
}
