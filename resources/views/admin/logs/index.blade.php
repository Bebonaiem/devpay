@extends('admin.layout')
@section('title', __('Activity log'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('System') }}</div>
        <h1>{{ __('Activity log') }}</h1>
        <p class="sub">{{ __('Who did what, from where — newest first.') }}</p>
    </div>
</div>
<div class="card flat">
<table>
    <thead><tr><th scope="col">#</th><th scope="col">{{ __('Actor') }}</th><th scope="col">{{ __('Action') }}</th><th scope="col">{{ __('Subject') }}</th><th scope="col">{{ __('IP') }}</th><th scope="col">{{ __('Time') }}</th></tr></thead><tbody>
    @foreach($logs as $log)
        <tr>
            <td class="mono mut">#{{ $log->id }}</td>
            <td>{{ $log->actor?->name ?? __('system') }}</td>
            <td class="mono">{{ $log->action }}</td>
            <td class="mut">{{ $log->subject_type ? class_basename($log->subject_type).'#'.$log->subject_id : '—' }}</td>
            <td class="mono mut">{{ $log->ip }}</td>
            <td class="mono mut">{{ $log->created_at->format('Y-m-d H:i') }}</td>
        </tr>
    @endforeach
</tbody></table>
</div>
{{ $logs->links() }}

<h2 style="margin:28px 0 12px">{{ __('Email log') }}</h2>
<div class="card flat">
<table>
    <thead><tr><th scope="col">#</th><th scope="col">{{ __('To') }}</th><th scope="col">{{ __('Subject') }}</th><th scope="col">{{ __('Event') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Time') }}</th></tr></thead><tbody>
    @forelse($emailLogs as $log)
        <tr>
            <td class="mono mut">#{{ $log->id }}</td>
            <td>{{ $log->to_email }}</td>
            <td class="mut">{{ $log->subject ?? '—' }}@if($log->error) <span style="color:var(--bad)">({{ $log->error }})</span>@endif</td>
            <td class="mono">{{ $log->event ?? '—' }}</td>
            <td><span class="badge {{ $log->status === 'sent' ? 'active' : 'closed' }}">{{ $log->status }}</span></td>
            <td class="mono mut">{{ $log->created_at->format('Y-m-d H:i') }}</td>
        </tr>
    @empty
        <tr><td colspan="6" class="mut">{{ __('No emails logged yet.') }}</td></tr>
    @endforelse
</tbody></table>
</div>
{{ $emailLogs->links() }}
@endsection
