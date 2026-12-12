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
        // Claim the decision under a row lock so two staff cannot both
        // approve; if the panel termination fails, nothing is decided.
        $ok = DB::transaction(function () use ($cancellation, $provisioning) {
            $locked = CancellationRequest::query()->whereKey($cancellation->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'pending', 422);

            if (! $provisioning->terminateServer($locked->service)) {
                return false;
            }

            $locked->update(['status' => 'approved', 'decided_at' => now()]);
            $cancellation->forceFill(['status' => 'approved', 'decided_at' => now()]);

            return true;
        });

        if (! $ok) {
            return back()->withErrors(['cancellation' => __('Termination failed on the panel; request left pending.')]);
        }

        $notifications->send('cancellation.decided', $cancellation->user, [
            'service' => $cancellation->service, 'decision' => 'approved',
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
