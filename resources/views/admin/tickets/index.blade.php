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
    <thead><tr><th scope="col">#</th><th scope="col">{{ __('Client') }}</th><th scope="col">{{ __('Subject') }}</th><th scope="col">{{ __('Priority') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Updated') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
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
</tbody></table>
</div>
{{ $tickets->links() }}
@endsection
