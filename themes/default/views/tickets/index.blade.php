@extends('account')

@section('title', __('Support'))

@section('content')
<section class="section" style="padding-top:30px">
    <div class="kicker">{{ __('Support') }}</div>
    <h1>{{ __('Stuck? Talk to a human.') }}</h1>
    <p style="margin-top:14px"><a class="btn" href="{{ route('tickets.create') }}">+ {{ __('New ticket') }}</a></p>
    <div class="tblwrap" style="margin-top:18px" data-reveal>
        <table class="tbl">
            <thead><tr><th>#</th><th>{{ __('Subject') }}</th><th>{{ __('Status') }}</th><th>{{ __('Updated') }}</th><th></th></tr></thead>
            <tbody>
            @forelse($tickets as $ticket)
                <tr>
                    <td data-th="#" class="mono">#{{ $ticket->id }}</td>
                    <td data-th="{{ __('Subject') }}"><strong>{{ $ticket->subject }}</strong><div class="sub mono" style="font-size:.75rem;color:var(--dim)">{{ $ticket->priority }}</div></td>
                    <td data-th="{{ __('Status') }}"><span class="pill {{ $ticket->status === 'closed' ? 'bad' : ($ticket->status === 'answered' ? 'ok' : 'warn') }}">{{ $ticket->status }}</span></td>
                    <td data-th="{{ __('Updated') }}" class="mono">{{ $ticket->updated_at->format('Y-m-d H:i') }}</td>
                    <td class="no-th"><a class="btn dark sm" href="{{ route('tickets.show', $ticket) }}">{{ __('View') }}</a></td>
                </tr>
            @empty
                <tr><td colspan="5" class="no-th"><div class="empty">{{ __('Nothing here yet.') }} <a href="{{ route('tickets.create') }}">{{ __('New ticket') }}</a></div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $tickets->links() }}
</section>
@endsection
