@extends('admin.layout')
@section('title', __('Activity log'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('System') }}</div>
        <h1>{{ __('Activity log') }}</h1>
        <p class="sub">{{ __('Audit trail with search, actor/action/date filters, and expandable metadata.') }}</p>
    </div>
    <div class="actions">
        <a class="btn secondary" href="{{ route('admin.email-logs.index') }}">{{ __('Email logs') }}</a>
    </div>
</div>

<div class="card flat">
    <div class="toolbar" style="padding:16px 20px 0">
        <form class="search" method="GET" action="{{ route('admin.logs.index') }}" style="max-width:100%;flex-wrap:wrap">
            <input name="q" value="{{ request('q') }}" placeholder="{{ __('Search action, IP, actor, or meta…') }}" aria-label="{{ __('Search audit logs') }}" style="flex:1;min-width:180px">
            <select name="action" aria-label="{{ __('Action') }}" style="width:auto;margin:0">
                <option value="">{{ __('All actions') }}</option>
                @foreach($actions as $act)
                    <option value="{{ $act }}" @selected(request('action') === $act)>{{ $act }}</option>
                @endforeach
            </select>
            <select name="actor_id" aria-label="{{ __('Actor') }}" style="width:auto;margin:0">
                <option value="">{{ __('All actors') }}</option>
                @foreach($actors as $actor)
                    <option value="{{ $actor->id }}" @selected((string) request('actor_id') === (string) $actor->id)>{{ $actor->name }}</option>
                @endforeach
            </select>
            <input type="date" name="from" value="{{ request('from') }}" aria-label="{{ __('From date') }}" style="width:auto;margin:0">
            <input type="date" name="to" value="{{ request('to') }}" aria-label="{{ __('To date') }}" style="width:auto;margin:0">
            <button class="btn secondary" type="submit">{{ __('Filter') }}</button>
        </form>
    </div>
    <table>
        <thead>
            <tr>
                <th scope="col">#</th>
                <th scope="col">{{ __('Actor') }}</th>
                <th scope="col">{{ __('Action') }}</th>
                <th scope="col">{{ __('Subject') }}</th>
                <th scope="col">{{ __('IP') }}</th>
                <th scope="col">{{ __('Time') }}</th>
                <th scope="col">{{ __('Details') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($logs as $log)
                <tr>
                    <td class="mono mut">#{{ $log->id }}</td>
                    <td>{{ $log->actor?->name ?? __('system') }}</td>
                    <td class="mono">{{ $log->action }}</td>
                    <td class="mut">{{ $log->subject_type ? class_basename($log->subject_type).'#'.$log->subject_id : '—' }}</td>
                    <td class="mono mut">{{ $log->ip }}</td>
                    <td class="mono mut">{{ $log->created_at->format('Y-m-d H:i') }}</td>
                    <td>
                        @if(!empty($log->meta))
                            <details>
                                <summary style="cursor:pointer;color:var(--amb);font-size:.82rem">{{ __('View meta') }}</summary>
                                <pre class="mono" style="margin:6px 0 0;padding:8px;background:rgba(0,0,0,.35);border-radius:8px;font-size:.75rem;white-space:pre-wrap;max-width:340px;overflow-wrap:anywhere">{{ json_encode($log->meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                            </details>
                        @else
                            <span class="mut">—</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><div class="empty">{{ __('No audit entries match your filters.') }}</div></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
{{ $logs->links() }}
@endsection
