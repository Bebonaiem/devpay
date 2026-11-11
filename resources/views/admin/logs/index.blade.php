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
    <tr><th>#</th><th>{{ __('Actor') }}</th><th>{{ __('Action') }}</th><th>{{ __('Subject') }}</th><th>{{ __('IP') }}</th><th>{{ __('Time') }}</th></tr>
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
</table>
</div>
{{ $logs->links() }}
@endsection
