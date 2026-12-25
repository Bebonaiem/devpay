@extends('admin.layout')
@section('title', __('Email logs'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('System') }}</div>
        <h1>{{ __('Email logs') }}</h1>
        <p class="sub">{{ __('Track every outgoing email, delivery status, and SMTP error.') }}</p>
    </div>
</div>

<div class="kpis">
    <div class="kpi brand"><div class="lbl">{{ __('Total emails') }}</div><div class="val">{{ $stats['total'] }}</div></div>
    <div class="kpi ok"><div class="lbl">{{ __('Sent') }}</div><div class="val">{{ $stats['sent'] }}</div></div>
    <div class="kpi {{ $stats['failed'] > 0 ? 'bad' : 'ok' }}"><div class="lbl">{{ __('Failed') }}</div><div class="val">{{ $stats['failed'] }}</div></div>
    <div class="kpi"><div class="lbl">{{ __('Last 24h') }}</div><div class="val">{{ $stats['last_24h'] }}</div></div>
</div>

<div class="card flat">
    <div class="toolbar" style="padding:16px 20px 0">
        <form class="search" method="GET" action="{{ route('admin.email-logs.index') }}" style="max-width:720px;flex-wrap:wrap">
            <input name="q" value="{{ request('q') }}" placeholder="{{ __('Search recipient, subject, event, or error…') }}" aria-label="{{ __('Search email logs') }}" style="flex:1;min-width:200px">
            <select name="status" aria-label="{{ __('Status') }}" style="width:auto;margin:0">
                <option value="">{{ __('All statuses') }}</option>
                <option value="sent" @selected(request('status') === 'sent')>{{ __('sent') }}</option>
                <option value="failed" @selected(request('status') === 'failed')>{{ __('failed') }}</option>
            </select>
            <select name="event" aria-label="{{ __('Event') }}" style="width:auto;margin:0">
                <option value="">{{ __('All events') }}</option>
                @foreach($events as $ev)
                    <option value="{{ $ev }}" @selected(request('event') === $ev)>{{ $ev }}</option>
                @endforeach
            </select>
            <button class="btn secondary" type="submit">{{ __('Filter') }}</button>
        </form>
        <span class="count">{{ __(':n found', ['n' => $logs->total()]) }}</span>
    </div>
    <table>
        <thead>
            <tr>
                <th scope="col">#</th>
                <th scope="col">{{ __('To') }}</th>
                <th scope="col">{{ __('Subject') }}</th>
                <th scope="col">{{ __('Event') }}</th>
                <th scope="col">{{ __('Status') }}</th>
                <th scope="col">{{ __('Time') }}</th>
                <th scope="col">{{ __('Actions') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($logs as $log)
                <tr>
                    <td class="mono mut">#{{ $log->id }}</td>
                    <td>
                        <div class="mono">{{ $log->to_email }}</div>
                        @if($log->user)
                            <small class="mut"><a href="{{ route('admin.users.show', $log->user) }}">{{ $log->user->name }}</a></small>
                        @endif
                    </td>
                    <td style="overflow-wrap:anywhere">
                        {{ $log->subject ?? '—' }}
                        @if($log->error)
                            <div class="small" style="color:var(--bad);margin-top:4px">{{ $log->error }}</div>
                        @endif
                    </td>
                    <td class="mono">{{ $log->event ?? '—' }}</td>
                    <td><span class="badge {{ $log->status === 'sent' ? 'active' : 'closed' }}">{{ __($log->status) }}</span></td>
                    <td class="mono mut">{{ $log->created_at?->format('Y-m-d H:i') }}</td>
                    <td>
                        <form class="inline" method="POST" action="{{ route('admin.email-logs.destroy', $log) }}" data-confirm="{{ __('Delete this email log entry?') }}">
                            @csrf @method('DELETE')
                            <button class="btn danger" type="submit">{{ __('Delete') }}</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><div class="empty">{{ __('No emails logged yet.') }}</div></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
{{ $logs->links() }}
@endsection
