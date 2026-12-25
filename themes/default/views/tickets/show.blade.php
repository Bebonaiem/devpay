@extends('account')

@section('title', __('Ticket').' #'.$ticket->id)

@section('acc')
<section class="section" style="padding-top:24px">
    <nav class="crumbs" aria-label="Breadcrumb">
        <a href="{{ route('tickets.index') }}">{{ __('Support') }}</a>
        <span class="sep">/</span>
        <span class="cur mono">#{{ $ticket->id }}</span>
    </nav>

    <div class="page-head">
        <div class="ph-main">
            <div class="row-flex" style="margin-bottom:8px;gap:8px">
                <span class="pill {{ $ticket->status === 'closed' ? '' : ($ticket->status === 'answered' ? 'ok' : 'warn') }}">{{ ucfirst($ticket->status) }}</span>
                <span class="pill">{{ __('Priority: :p', ['p' => __($ticket->priority)]) }}</span>
                @if($ticket->department)<span class="pill">{{ __($ticket->department) }}</span>@endif
            </div>
            <h1><span class="mono faint" style="font-size:.72em">#{{ $ticket->id }}</span> {{ $ticket->subject }}</h1>
            <p class="sub">{{ __('Opened') }} {{ $ticket->created_at->format('Y-m-d H:i') }}</p>
        </div>
        <div class="ph-actions">
            @if($ticket->service)
                <a class="btn ghost" href="{{ route('services.show', $ticket->service) }}">@include('partials.icon', ['name' => 'server']) {{ $ticket->service->product->name() }}</a>
            @endif
            @if($ticket->status !== 'closed')
                <form method="POST" action="{{ route('tickets.close', $ticket) }}">@csrf
                    <button class="btn danger sm" type="submit" data-confirm="{{ __('Are you sure you want to close this ticket?') }}">{{ __('Close ticket') }}</button>
                </form>
            @endif
        </div>
    </div>

    <div class="thread">
        @foreach($ticket->replies as $reply)
            <div class="msg @if($reply->user_id === auth()->id()) mine @endif" data-reveal>
                <div class="meta">
                    <strong>{{ $reply->user->name }}</strong>
                    @if($reply->user->isStaff())
                        <span class="pill ok sm">{{ __('Support Staff') }}</span>
                    @endif
                    <span class="mono" style="margin-inline-start:auto">{{ $reply->created_at->format('Y-m-d H:i') }}</span>
                </div>
                <div class="msg-body">{{ $reply->message }}</div>

                @if($reply->attachments->count())
                    <div class="attachments">
                        @foreach($reply->attachments as $att)
                            @php($url = route('tickets.attachments.show', [$ticket, $att]))
                            @if($att->canPreview())
                                <a href="{{ $url }}" target="_blank" rel="noopener">
                                    <img src="{{ $url }}" alt="{{ $att->filename }}" loading="lazy">
                                </a>
                            @else
                                <a class="chip" href="{{ $url }}" target="_blank" rel="noopener" download="{{ $att->filename }}">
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
        <div class="card composer" data-reveal>
            <form method="POST" action="{{ route('tickets.reply', $ticket) }}" enctype="multipart/form-data" data-submit-loading>
                @csrf
                <div class="field">
                    <label class="lbl" for="reply-message">{{ __('Write a reply') }}</label>
                    <textarea class="in" id="reply-message" name="message" rows="4" required placeholder="{{ __('Provide additional information or updates…') }}"></textarea>
                </div>
                <div class="row-flex" style="justify-content:space-between">
                    <div class="field" style="margin:0">
                        <label class="lbl" for="reply-attachments">{{ __('Attachments') }} <span class="faint tiny">({{ __('Max 3 files, 5MB each') }})</span></label>
                        <input class="in multi-file" id="reply-attachments" type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.txt,.log" data-max-files="3" data-max-message="{{ __('You can attach up to 3 files.') }}">
                        <div class="file-chips" data-file-chips data-remove-label="{{ __('Remove') }}"></div>
                        <p class="help" data-file-error style="color:var(--bad)" hidden></p>
                    </div>
                    <button class="btn" type="submit" style="margin-top:18px">{{ __('Send Reply') }}</button>
                </div>
            </form>
        </div>
    @else
        <div class="notice info">
            <span class="eico">@include('partials.icon', ['name' => 'info'])</span>
            <div>{{ __('This ticket is closed. Reopen it if you still need help.') }}</div>
        </div>
        <form method="POST" action="{{ route('tickets.reopen', $ticket) }}" data-submit-loading>@csrf
            <button class="btn" type="submit">{{ __('Reopen ticket') }}</button>
        </form>

        <div class="card mt-16" data-reveal>
            <div class="card-head"><h2>{{ __('Rate our support') }}</h2></div>
            @if($ticket->csat_rating)
                <p class="mut small" style="margin:0">{{ __('You rated this ticket :n / 5.', ['n' => $ticket->csat_rating]) }} @if($ticket->csat_comment) — "{{ $ticket->csat_comment }}"@endif</p>
            @else
                <form method="POST" action="{{ route('tickets.rate', $ticket) }}" data-submit-loading>
                    @csrf
                    <div class="field">
                        <label class="lbl" for="csat-rating">{{ __('Rating (1-5)') }}</label>
                        <select class="in" id="csat-rating" name="rating" style="max-width:160px">
                            <option value="5">5 — {{ __('Excellent') }}</option>
                            <option value="4">4 — {{ __('Good') }}</option>
                            <option value="3">3 — {{ __('Okay') }}</option>
                            <option value="2">2 — {{ __('Poor') }}</option>
                            <option value="1">1 — {{ __('Bad') }}</option>
                        </select>
                    </div>
                    <div class="field">
                        <label class="lbl" for="csat-comment">{{ __('Comment (optional)') }}</label>
                        <input class="in" id="csat-comment" type="text" name="comment" maxlength="500" placeholder="{{ __('Tell us how we did…') }}">
                    </div>
                    <button class="btn dark sm" type="submit">{{ __('Submit rating') }}</button>
                </form>
            @endif
        </div>
    @endif
</section>
@endsection
