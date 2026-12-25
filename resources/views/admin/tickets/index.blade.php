@extends('admin.layout')
@section('title', __('Tickets'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('Support') }}</div>
        <h1>{{ __('Tickets') }}</h1>
        <p class="sub">{{ __('Filter by assignee, department, priority, status, or search inside reply messages.') }}</p>
    </div>
</div>

<div class="kpis">
    <div class="kpi brand"><div class="lbl">{{ __('Open tickets') }}</div><div class="val">{{ $stats['open'] }}</div></div>
    <div class="kpi {{ $stats['unassigned'] > 0 ? 'warn' : 'ok' }}"><div class="lbl">{{ __('Unassigned') }}</div><div class="val">{{ $stats['unassigned'] }}</div></div>
    <div class="kpi ok"><div class="lbl">{{ __('Avg first response') }}</div><div class="val" style="font-size:1.3rem">{{ $stats['avg_sla_min'] !== null ? $stats['avg_sla_min'].' min' : '—' }}</div></div>
    <div class="kpi"><div class="lbl">{{ __('Avg CSAT') }}</div><div class="val" style="font-size:1.3rem">{{ $stats['avg_csat'] !== null ? $stats['avg_csat'].' / 5' : '—' }}</div><div class="hint">{{ $stats['csat_count'] }} {{ __('ratings') }}</div></div>
</div>

<div class="card flat">
    <div class="toolbar" style="padding:16px 20px 0">
        <form class="search" method="GET" action="{{ route('admin.tickets.index') }}" style="max-width:100%;flex-wrap:wrap">
            <input name="q" value="{{ request('q') }}" placeholder="{{ __('Search id, subject, client, or reply text…') }}" aria-label="{{ __('Search tickets') }}" style="flex:1;min-width:180px">
            <select name="status" aria-label="{{ __('Status') }}" style="width:auto;margin:0">
                <option value="">{{ __('All statuses') }}</option>
                @foreach(['open', 'answered', 'client-reply', 'closed'] as $st)
                    <option value="{{ $st }}" @selected(request('status') === $st)>{{ __($st) }}</option>
                @endforeach
            </select>
            <select name="priority" aria-label="{{ __('Priority') }}" style="width:auto;margin:0">
                <option value="">{{ __('All priorities') }}</option>
                @foreach(['low', 'medium', 'high'] as $pr)
                    <option value="{{ $pr }}" @selected(request('priority') === $pr)>{{ __($pr) }}</option>
                @endforeach
            </select>
            <select name="department" aria-label="{{ __('Department') }}" style="width:auto;margin:0">
                <option value="">{{ __('All departments') }}</option>
                @foreach(\App\Models\Ticket::DEPARTMENTS as $dep)
                    <option value="{{ $dep }}" @selected(request('department') === $dep)>{{ __($dep) }}</option>
                @endforeach
            </select>
            <select name="assigned_to" aria-label="{{ __('Assignee') }}" style="width:auto;margin:0">
                <option value="">{{ __('All assignees') }}</option>
                <option value="unassigned" @selected(request('assigned_to') === 'unassigned')>{{ __('Unassigned') }}</option>
                @foreach($staff as $member)
                    <option value="{{ $member->id }}" @selected((string) request('assigned_to') === (string) $member->id)>{{ $member->name }}</option>
                @endforeach
            </select>
            <button class="btn secondary" type="submit">{{ __('Filter') }}</button>
        </form>
    </div>
<table>
    <thead><tr><th scope="col">#</th><th scope="col">{{ __('Client') }}</th><th scope="col">{{ __('Subject') }}</th><th scope="col">{{ __('Assignee') }}</th><th scope="col">{{ __('Priority') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('SLA') }}</th><th scope="col">{{ __('CSAT') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
    @forelse($tickets as $t)
        <tr>
            <td class="mono">#{{ $t->id }}</td>
            <td>{{ $t->user->name }}</td>
            <td class="rowlink"><a href="{{ route('admin.tickets.show', $t) }}">{{ $t->subject }}</a>@if($t->department)<br><small class="mut">{{ __($t->department) }}</small>@endif</td>
            <td class="mut">{{ $t->assignee?->name ?? '—' }}</td>
            <td><span class="badge {{ $t->priority === 'high' ? 'overdue' : '' }}">{{ __($t->priority) }}</span></td>
            <td><span class="badge {{ $t->status }}">{{ __($t->status) }}</span></td>
            <td class="mono mut">{{ $t->firstResponseMinutes() !== null ? $t->firstResponseMinutes().'m' : '—' }}</td>
            <td class="mono">{{ $t->csat_rating ? $t->csat_rating.'/5' : '—' }}</td>
            <td><a href="{{ route('admin.tickets.show', $t) }}">{{ __('Open') }}</a></td>
        </tr>
    @empty
        <tr><td colspan="9"><div class="empty">{{ __('No tickets match your filters.') }}</div></td></tr>
    @endforelse
</tbody></table>
</div>
{{ $tickets->links() }}
@endsection
