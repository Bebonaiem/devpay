@extends('admin.layout')
@section('title', __('Ticket').' #'.$ticket->id)
@section('content')
<div class="phead">
    <div>
        <div class="crumbs"><a href="{{ route('admin.tickets.index') }}">{{ __('Tickets') }}</a> / #{{ $ticket->id }}</div>
        <h1>#{{ $ticket->id }} {{ $ticket->subject }} <span class="badge {{ $ticket->status }}">{{ __($ticket->status) }}</span></h1>
        <p class="sub">
            <a href="{{ route('admin.users.show', $ticket->user) }}">{{ $ticket->user->name }}</a> ({{ $ticket->user->email }}) ·
            {{ __('priority :p', ['p' => $ticket->priority]) }}
            @if($ticket->department) · <span class="badge">{{ __($ticket->department) }}</span> @endif
            @if($ticket->service)
                · <a href="{{ route('admin.services.show', $ticket->service) }}">{{ __('Service') }} #{{ $ticket->service->id }} ({{ $ticket->service->product->name() }})</a>
            @endif
        </p>
    </div>
    <div class="actions" style="align-items:center">
        <form class="inline" method="POST" action="{{ route('admin.tickets.assign', $ticket) }}" style="display:flex;gap:6px;align-items:center">
            @csrf
            <select name="assigned_to" aria-label="{{ __('Assignee') }}" style="margin:0;width:auto">
                <option value="">{{ __('Unassigned') }}</option>
                @foreach($staff as $member)
                    <option value="{{ $member->id }}" @selected((int) $ticket->assigned_to === (int) $member->id)>{{ $member->name }}</option>
                @endforeach
            </select>
            <button class="btn secondary" type="submit">{{ __('Assign') }}</button>
        </form>
        @if($ticket->status !== 'closed')
            <form class="inline" method="POST" action="{{ route('admin.tickets.close', $ticket) }}">@csrf<button class="btn secondary" type="submit">{{ __('Close ticket') }}</button></form>
        @endif
    </div>
</div>
@if($ticket->firstResponseMinutes() !== null || $ticket->csat_rating)
    <dl class="def">
        <div><dt>{{ __('First response time') }}</dt><dd class="mono">{{ $ticket->firstResponseMinutes() !== null ? $ticket->firstResponseMinutes().' min' : '—' }}</dd></div>
        <div><dt>{{ __('Assigned to') }}</dt><dd>{{ $ticket->assignee?->name ?? __('Unassigned') }}</dd></div>
        <div><dt>{{ __('CSAT rating') }}</dt><dd class="mono">{{ $ticket->csat_rating ? $ticket->csat_rating.' / 5' : '—' }}@if($ticket->csat_comment) <small class="mut">({{ $ticket->csat_comment }})</small>@endif</dd></div>
    </dl>
@endif
<div class="card">
    @foreach($ticket->replies as $reply)
        <div class="card" style="background:var(--bg1);margin-bottom:12px">
            <div style="display:flex;justify-content:space-between;align-items:center">
                <strong>{{ $reply->user->name }}</strong>
                @if($reply->is_internal)<span class="badge pending">{{ __('Internal note') }}</span>@endif
                <small class="mut mono">{{ $reply->created_at->format('Y-m-d H:i') }}</small>
            </div>
            <p style="margin:8px 0 0;white-space:pre-wrap">{{ $reply->message }}</p>

            @if($reply->attachments->count())
                <div style="margin-top:10px;padding-top:8px;border-top:1px solid rgba(255,255,255,.08);display:flex;gap:10px;flex-wrap:wrap">
                    @foreach($reply->attachments as $att)
                        @if($att->canPreview())
                            <a href="{{ route('tickets.attachments.show', [$ticket, $att]) }}" target="_blank" rel="noopener">
                                <img src="{{ route('tickets.attachments.show', [$ticket, $att]) }}" alt="{{ $att->filename }}" style="max-height:80px;border-radius:4px;border:1px solid var(--line2)">
                            </a>
                        @else
                            <a class="chip" href="{{ route('tickets.attachments.show', [$ticket, $att]) }}" target="_blank" rel="noopener" download="{{ $att->filename }}">
                                📎 {{ $att->filename }} ({{ round($att->filesize / 1024, 1) }} KB)
                            </a>
                        @endif
                    @endforeach
                </div>
            @endif
        </div>
    @endforeach
    @if($ticket->status !== 'closed')
        <form method="POST" action="{{ route('admin.tickets.reply', $ticket) }}" enctype="multipart/form-data">@csrf
            @if($canned->count())
                <select id="canned-select" style="margin-bottom:8px" aria-label="{{ __('Insert canned reply…') }}">
                    <option value="">{{ __('Insert canned reply…') }}</option>
                    @foreach($canned as $c)<option value="{{ $c->id }}" data-body="{{ $c->body }}">{{ $c->title }}</option>@endforeach
                </select>
                <script>
                (function () {
                    var sel = document.getElementById('canned-select');
                    var box = sel ? sel.closest('form').querySelector('textarea') : null;
                    if (sel && box) sel.addEventListener('change', function () {
                        var opt = sel.options[sel.selectedIndex];
                        if (opt && opt.dataset.body) box.value = (box.value ? box.value + "\n\n" : '') + opt.dataset.body;
                    });
                })();
                </script>
            @endif
            <textarea name="message" rows="4" required aria-label="{{ __('Reply') }}" placeholder="{{ __('Write the reply the customer will get by email too…') }}"></textarea>
            <div style="margin:10px 0">
                <label for="admin-attachments" style="font-size:.85rem;color:var(--mut)">{{ __('Attachments') }} <small>({{ __('Optional, max 3 files') }})</small></label>
                <input id="admin-attachments" class="multi-file" type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.txt,.log" style="display:block;margin-top:4px" data-max-files="3" data-max-message="{{ __('You can attach up to 3 files.') }}">
                <div class="file-chips" data-file-chips data-remove-label="{{ __('Remove') }}"></div>
                <p data-file-error style="color:var(--bad);font-size:.82rem;margin:6px 0 0" hidden></p>
            </div>
            <div style="margin-bottom:12px">
                <label><input type="checkbox" name="internal" value="1"> {{ __('Internal note (customer will not see this)') }}</label>
            </div>
            <button class="btn" type="submit">{{ __('Reply') }}</button>
        </form>
    @endif
</div>
@endsection
