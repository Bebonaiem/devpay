@extends('admin.layout')
@section('title', __('Cron statistics'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('System') }}</div>
        <h1>{{ __('Cron statistics') }}</h1>
        <p class="sub">{{ __('Monitor scheduled billing tasks, heartbeat health, execution durations, and run any task manually.') }}</p>
    </div>
</div>

<div class="kpis">
    <div class="kpi brand">
        <div class="lbl">{{ __('Scheduled tasks') }}</div>
        <div class="val">{{ $summary['tasks'] }}</div>
    </div>
    <div class="kpi {{ $summary['healthy'] ? 'ok' : 'warn' }}">
        <div class="lbl">{{ __('Scheduler heartbeat') }}</div>
        <div class="val" style="font-size:1.15rem">{{ $summary['heartbeat'] ? $summary['heartbeat']->format('Y-m-d H:i') : __('Never') }}</div>
        <div class="hint">{{ $summary['healthy'] ? __('Running smoothly') : __('Waiting for schedule:run') }}</div>
    </div>
    <div class="kpi">
        <div class="lbl">{{ __('Runs (24h)') }}</div>
        <div class="val">{{ $summary['runs_24h'] }}</div>
    </div>
    <div class="kpi {{ $summary['fails_24h'] > 0 ? 'bad' : 'ok' }}">
        <div class="lbl">{{ __('Failures (24h)') }}</div>
        <div class="val">{{ $summary['fails_24h'] }}</div>
    </div>
</div>

<div class="card flat">
    <h2>{{ __('Registered tasks') }}</h2>
    <table>
        <thead>
            <tr>
                <th scope="col">{{ __('Command') }}</th>
                <th scope="col">{{ __('Schedule') }}</th>
                <th scope="col">{{ __('Next run') }}</th>
                <th scope="col">{{ __('Last run') }}</th>
                <th scope="col">{{ __('OK / Fail') }}</th>
                <th scope="col">{{ __('Duration') }}</th>
                <th scope="col">{{ __('Actions') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($tasks as $task)
                <tr>
                    <td>
                        <code class="mono">{{ $task['command'] }}</code>
                        <div class="mut" style="font-size:.78rem;margin-top:4px">{{ __($task['description']) }}</div>
                        @if($task['last_status'] === 'failed' && $task['last_output'])
                            <div style="color:var(--bad);font-size:.78rem;margin-top:4px;overflow-wrap:anywhere">{{ $task['last_output'] }}</div>
                        @endif
                    </td>
                    <td class="mono">{{ $task['expression'] }}</td>
                    <td class="mono mut">{{ $task['next_run']?->format('Y-m-d H:i') ?? '—' }}</td>
                    <td>
                        @if($task['last_run'])
                            <div class="mono mut">{{ $task['last_run']->format('Y-m-d H:i') }}</div>
                            <span class="badge {{ $task['last_status'] === 'ok' ? 'active' : 'closed' }}" style="margin-top:4px">{{ $task['last_status'] === 'ok' ? __('ok') : __('failed') }}</span>
                        @else
                            <span class="mut">—</span>
                        @endif
                    </td>
                    <td class="mono"><span style="color:var(--ok)">{{ $task['ok_count'] }}</span> / <span style="color:{{ $task['fail_count'] > 0 ? 'var(--bad)' : 'var(--mut)' }}">{{ $task['fail_count'] }}</span></td>
                    <td class="mono mut">{{ $task['last_duration_ms'] !== null ? $task['last_duration_ms'].' ms' : '—' }}</td>
                    <td>
                        <form class="inline" method="POST" action="{{ route('admin.cron.run') }}" data-confirm="{{ __('Run :cmd right now?', ['cmd' => $task['command']]) }}" data-submit-loading>
                            @csrf
                            <input type="hidden" name="command" value="{{ $task['command'] }}">
                            <button class="btn secondary" type="submit">{{ __('Run now') }}</button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

<div class="card flat">
    <h2>{{ __('Recent executions') }}</h2>
    <table>
        <thead>
            <tr>
                <th scope="col">{{ __('Time') }}</th>
                <th scope="col">{{ __('Command') }}</th>
                <th scope="col">{{ __('Status') }}</th>
                <th scope="col">{{ __('Duration') }}</th>
                <th scope="col">{{ __('Output') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($history as $run)
                <tr>
                    <td class="mono mut">{{ $run->ran_at?->format('Y-m-d H:i:s') }}</td>
                    <td class="mono">{{ $run->command }}</td>
                    <td><span class="badge {{ $run->status === 'ok' ? 'active' : 'closed' }}">{{ $run->status === 'ok' ? __('ok') : __('failed') }}</span></td>
                    <td class="mono mut">{{ $run->duration_ms }} ms</td>
                    <td class="mut mono" style="font-size:.78rem;overflow-wrap:anywhere">{{ \Illuminate\Support\Str::limit($run->output ?? '—', 140) }}</td>
                </tr>
            @empty
                <tr><td colspan="5"><div class="empty">{{ __('No cron executions recorded yet.') }}</div></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
