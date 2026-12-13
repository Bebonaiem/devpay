@extends('admin.layout')
@section('title', __('Failed jobs'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('System') }}</div>
        <h1>{{ __('Failed jobs') }}</h1>
        <p class="sub">{{ __('Jobs that exhausted their retries. Retry pushes them back onto the queue; Forget removes the record only.') }}</p>
    </div>
</div>
<div class="card flat">
<table>
    <thead><tr><th scope="col">#</th><th scope="col">{{ __('Job') }}</th><th scope="col">{{ __('Queue') }}</th><th scope="col">{{ __('Exception') }}</th><th scope="col">{{ __('Failed at') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
    @forelse($jobs as $job)
        <tr>
            <td class="mono mut">#{{ $job->id }}</td>
            <td class="mono">{{ $job->job_class }}</td>
            <td class="mono mut">{{ $job->queue }}</td>
            <td class="mut" style="max-width:420px">{{ $job->exception_head }}</td>
            <td class="mono mut">{{ \Illuminate\Support\Carbon::parse($job->failed_at)->format('Y-m-d H:i') }}</td>
            <td>
                <form class="inline" method="POST" action="{{ route('admin.failed-jobs.retry', $job->id) }}" data-submit-loading>@csrf
                    <button class="btn secondary sm" type="submit">{{ __('Retry') }}</button>
                </form>
                <form class="inline" method="POST" action="{{ route('admin.failed-jobs.destroy', $job->id) }}" data-confirm="{{ __('Forget this failed job?') }}" data-submit-loading>@csrf @method('DELETE')
                    <button class="btn danger sm" type="submit">{{ __('Forget') }}</button>
                </form>
            </td>
        </tr>
    @empty
        <tr><td colspan="6" class="mut">{{ __('No failed jobs. The queue is healthy.') }}</td></tr>
    @endforelse
</tbody></table>
</div>
{{ $jobs->links() }}
@endsection
