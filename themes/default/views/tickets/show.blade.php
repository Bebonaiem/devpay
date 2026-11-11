@extends('account')

@section('title', __('Ticket').' #'.$ticket->id)

@section('content')
<section class="section" style="padding-top:30px">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px">
        <p style="margin:0"><a href="{{ route('tickets.index') }}" class="mut">← {{ __('Support') }}</a></p>
        @if($ticket->status !== 'closed')
            <form method="POST" action="{{ route('tickets.close', $ticket) }}">
                @csrf
                <button class="btn danger sm" type="submit" onclick="return confirm('{{ __('Are you sure you want to close this ticket?') }}')">
                    {{ __('Close ticket') }}
                </button>
            </form>
        @endif
    </div>

    <div style="display:flex;align-items:center;gap:10px;margin-top:14px;flex-wrap:wrap">
        <span class="pill {{ $ticket->status === 'closed' ? 'bad' : ($ticket->status === 'answered' ? 'ok' : 'warn') }}">{{ ucfirst($ticket->status) }}</span>
        @if($ticket->department)
            <span class="pill" style="background:rgba(255,255,255,.05);color:var(--mut)">{{ ucfirst($ticket->department) }}</span>
        @endif
        <span class="pill" style="background:rgba(255,255,255,.05);color:var(--mut)">{{ __('Priority: :p', ['p' => ucfirst($ticket->priority)]) }}</span>
        @if($ticket->service)
            <a href="{{ route('services.show', $ticket->service) }}" class="pill" style="background:rgba(255,178,36,.1);color:var(--amb)">
                @include('partials.icon', ['name' => 'monitor']) {{ $ticket->service->product->name() }} #{{ $ticket->service->id }}
            </a>
        @endif
    </div>

    <h1 style="margin-top:10px"><span class="mono">#{{ $ticket->id }}</span> {{ $ticket->subject }}</h1>

    <div class="thread">
        @foreach($ticket->replies as $reply)
            <div class="msg @if($reply->user_id === auth()->id()) mine @endif" data-reveal>
                <div class="meta" style="display:flex;justify-content:space-between;align-items:center">
                    <span>
                        <strong>{{ $reply->user->name }}</strong>
                        @if($reply->user->isStaff())
                            <span class="pill ok sm" style="font-size:.7rem;padding:1px 6px;margin-inline-start:6px">{{ __('Support Staff') }}</span>
                        @endif
                    </span>
                    <span class="mono" style="font-size:.78rem;color:var(--dim)">{{ $reply->created_at->format('Y-m-d H:i') }}</span>
                </div>
                <div style="margin-top:8px;white-space:pre-wrap">{{ $reply->message }}</div>

                @if($reply->attachments->count())
                    <div style="margin-top:12px;padding-top:10px;border-top:1px solid rgba(255,255,255,.08);display:flex;gap:10px;flex-wrap:wrap">
                        @foreach($reply->attachments as $att)
                            @if($att->canPreview())
                                <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($att->path) }}" target="_blank" rel="noopener" style="display:inline-block">
                                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($att->path) }}" alt="{{ $att->filename }}" style="max-height:100px;border-radius:6px;border:1px solid var(--line2)">
                                </a>
                            @else
                                <a class="chip" href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($att->path) }}" target="_blank" rel="noopener" download="{{ $att->filename }}">
                                    @include('partials.icon', ['name' => 'link']) {{ $att->filename }}
                                </a>
                            @endif
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    @if($ticket->status !== 'closed')
        <div class="card" data-reveal style="margin-top:20px">
            <form method="POST" action="{{ route('tickets.reply', $ticket) }}" enctype="multipart/form-data">
                @csrf
                <div class="field">
                    <label class="lbl">{{ __('Write a reply') }}</label>
                    <textarea class="in" name="message" rows="4" required placeholder="{{ __('Provide additional information or updates…') }}"></textarea>
                </div>
                <div class="field" style="margin-top:12px">
                    <label class="lbl">{{ __('Attachments') }} <small class="mut">({{ __('Max 3 files, 5MB each') }})</small></label>
                    <input class="in" type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.txt,.log">
                </div>
                <button class="btn" type="submit" style="margin-top:14px">{{ __('Send Reply') }}</button>
            </form>
        </div>
    @else
        <div class="notice info" style="margin-top:20px">
            {{ __('This ticket is closed. Open a new ticket if you need further assistance.') }}
        </div>
    @endif
</section>
@endsection
