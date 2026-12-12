@extends('admin.layout')
@section('title', __('Tickets'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('Support') }}</div>
        <h1>{{ __('Tickets') }}</h1>
        <p class="sub">{{ __('Oldest unanswered first — that is the queue that matters.') }}</p>
    </div>
</div>
<div class="card flat">
<table>
    <tr><th>#</th><th>{{ __('Client') }}</th><th>{{ __('Subject') }}</th><th>{{ __('Priority') }}</th><th>{{ __('Status') }}</th><th>{{ __('Updated') }}</th><th></th></tr>
    @foreach($tickets as $t)
        <tr>
            <td class="mono">#{{ $t->id }}</td>
            <td>{{ $t->user->name }}</td>
            <td class="rowlink"><a href="{{ route('admin.tickets.show', $t) }}">{{ $t->subject }}</a></td>
            <td><span class="badge {{ $t->priority === 'high' ? 'overdue' : '' }}">{{ __($t->priority) }}</span></td>
            <td><span class="badge {{ $t->status }}">{{ __($t->status) }}</span></td>
            <td class="mono mut">{{ $t->updated_at->format('Y-m-d H:i') }}</td>
            <td><a href="{{ route('admin.tickets.show', $t) }}">{{ __('Open') }}</a></td>
        </tr>
    @endforeach
</table>
</div>
{{ $tickets->links() }}
@endsection
