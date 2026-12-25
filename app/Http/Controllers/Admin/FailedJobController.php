<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class FailedJobController extends Controller
{
    public function index(Request $request): View
    {
        $this->guardAdmin($request);

        $jobs = DB::table('failed_jobs')->orderByDesc('id')->paginate(25);

        $jobs->getCollection()->transform(function ($row) {
            $payload = json_decode((string) $row->payload, true);
            $row->job_class = isset($payload['displayName']) ? class_basename((string) $payload['displayName']) : '—';
            $row->exception_head = Str::limit(Str::before((string) $row->exception, "\n"), 160);

            return $row;
        });

        return view('admin.failed-jobs.index', compact('jobs'));
    }

    public function retry(Request $request, int $id): RedirectResponse
    {
        $this->guardAdmin($request);

        $row = DB::table('failed_jobs')->where('id', $id)->first();

        if (! $row) {
            return back()->withErrors(['failed_job' => __('Failed job not found.')]);
        }

        // queue:retry looks jobs up through the configured failer,
        // which is uuid-based by default — retry by uuid when the
        // numeric id does not resolve, otherwise by id.
        $failer = app('queue.failer');
        $key = $failer->find($id) ? $id : ($row->uuid ?? $id);

        $exit = Artisan::call('queue:retry', ['id' => [(string) $key]]);

        if ($exit !== 0) {
            return back()->withErrors(['failed_job' => __('Retry failed. Check the queue worker logs.')]);
        }

        ActivityLog::record('failed_job.retried', null, ['id' => $id]);

        return back()->with('status', __('Job queued for retry.'));
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->guardAdmin($request);

        if (! $this->exists($id)) {
            return back()->withErrors(['failed_job' => __('Failed job not found.')]);
        }

        DB::table('failed_jobs')->where('id', $id)->delete();

        ActivityLog::record('failed_job.forgotten', null, ['id' => $id]);

        return back()->with('status', __('Failed job deleted.'));
    }

    protected function exists(int $id): bool
    {
        return DB::table('failed_jobs')->where('id', $id)->exists();
    }

    protected function guardAdmin(Request $request): void
    {
        abort_unless($request->user()?->hasRole('admin'), 403);
    }
}
