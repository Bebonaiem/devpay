@extends('account')

@section('title', __('Support'))

@section('acc')
<section class="section" style="padding-top:26px">
    <div class="page-head">
        <div class="ph-main">
            <div class="kicker">{{ __('Support') }}</div>
            <h1>{{ __('Stuck? Talk to a human.') }}</h1>
            <p class="sub">{{ __('On-call humans, not bots. Most tickets get a reply the same day.') }}</p>
        </div>
        <div class="ph-actions">
            <a class="btn" href="{{ route('tickets.create') }}">@include('partials.icon', ['name' => 'plus']) {{ __('New ticket') }}</a>
        </div>
    </div>

    @if($tickets->count())
        <div class="card" style="padding:4px 20px" data-reveal>
            @foreach($tickets as $ticket)
                <div class="list-row">
                    <div class="lr-main">
                        <a class="lr-title" href="{{ route('tickets.show', $ticket) }}" style="color:var(--txt)">
                            <span class="mono faint">#{{ $ticket->id }}</span> {{ $ticket->subject }}
                        </a>
                        <div class="lr-sub">{{ __($ticket->department ?? 'general') }} · {{ __('Updated') }} {{ $ticket->updated_at->format('Y-m-d H:i') }}</div>
                    </div>
                    <span class="pill {{ $ticket->priority === 'high' ? 'bad' : ($ticket->priority === 'low' ? '' : 'warn') }} hide-sm">{{ __($ticket->priority) }}</span>
                    <span class="pill {{ $ticket->status === 'closed' ? '' : ($ticket->status === 'answered' ? 'ok' : 'warn') }}">{{ __($ticket->status) }}</span>
                    <a class="btn dark sm" href="{{ route('tickets.show', $ticket) }}">{{ __('View') }}</a>
                </div>
            @endforeach
        </div>
        {{ $tickets->links() }}
    @else
        <div class="empty-state" data-reveal>
            <span class="es-ico">@include('partials.icon', ['name' => 'ticket'])</span>
            <h3>{{ __('Nothing here yet.') }}</h3>
            <p>{{ __('When you open a ticket, the conversation and its history live here.') }}</p>
            <div class="es-actions"><a class="btn" href="{{ route('tickets.create') }}">{{ __('New ticket') }}</a></div>
        </div>
    @endif
</section>
@endsection
