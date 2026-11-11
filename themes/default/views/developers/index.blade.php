@extends('account')

@section('title', __('Developers'))

@section('content')
<section class="section" style="padding-top:30px">
    <div class="kicker">{{ __('Developers') }}</div>
    <h1>{{ __('Wire Devliopay into your stack.') }}</h1>
    <p class="mut">{{ __('REST API with Sanctum tokens, plus signed outgoing webhooks for every billing event.') }}</p>

    @if(session('endpoint_secret'))
        <div class="notice info">{{ __('Signing secret (shown once):') }} <code class="addr">{{ session('endpoint_secret') }}</code></div>
    @endif

    <div class="dash">
        <div class="w big" data-reveal>
            <div class="kicker">{{ __('Outgoing webhooks') }}</div>
            @forelse($endpoints as $ep)
                <div class="svc">
                    <span class="led {{ $ep->active ? ($ep->last_status === 'failed' ? 'bad' : 'ok') : 'off' }}"></span>
                    <div class="grow">
                        <div class="nm" style="font-size:.92rem">{{ $ep->name }}</div>
                        <div class="sub">{{ $ep->url }}</div>
                        <div class="sub">{{ implode(', ', $ep->events ?? []) }} · {{ __('last: :s', ['s' => $ep->last_status ?? '—']) }}</div>
                    </div>
                    <form method="POST" action="{{ route('developers.webhooks.toggle', $ep) }}">@csrf<button class="btn dark sm" type="submit">{{ $ep->active ? __('Pause') : __('Resume') }}</button></form>
                    <form method="POST" action="{{ route('developers.webhooks.destroy', $ep) }}" onsubmit="return confirm('{{ __('Delete?') }}')">@csrf @method('DELETE')<button class="btn danger sm" type="submit">{{ __('Delete') }}</button></form>
                </div>
            @empty
                <p class="mut">{{ __('No endpoints yet. Add one below.') }}</p>
            @endforelse
            <hr class="hr">
            <form method="POST" action="{{ route('developers.webhooks.store') }}">
                @csrf
                <div class="field"><label class="lbl">{{ __('Name') }}</label><input class="in" type="text" name="name" required placeholder="My Discord bridge"></div>
                <div class="field"><label class="lbl">{{ __('URL (https)') }}</label><input class="in mono" type="url" name="url" required placeholder="https://example.com/hooks/devliopay"></div>
                <div class="field"><label class="lbl">{{ __('Events') }}</label>
                    <div style="display:flex;gap:8px;flex-wrap:wrap">
                        @foreach($events as $ev)
                            <label class="check" style="margin:0"><input type="checkbox" name="events[]" value="{{ $ev }}"> <span class="mono" style="font-size:.8rem">{{ $ev }}</span></label>
                        @endforeach
                    </div>
                </div>
                <button class="btn" type="submit">{{ __('Create endpoint') }}</button>
            </form>
        </div>
        <div class="w" data-reveal>
            <div class="kicker">{{ __('API tokens') }}</div>
            @foreach($tokens as $token)
                <div class="svc">
                    <div class="grow"><div class="nm" style="font-size:.9rem">{{ $token->name }}</div><div class="sub">{{ $token->created_at->format('Y-m-d') }}</div></div>
                </div>
            @endforeach
            <p class="mut" style="font-size:.85rem">{{ __('Manage tokens under Wallet → Saved cards.') }}</p>
            <hr class="hr">
            <div class="kicker">{{ __('Verify signatures') }}</div>
            <p class="mut" style="font-size:.82rem">{{ __('Every delivery carries X-Devliopay-Signature: HMAC-SHA256 of the raw body with your endpoint secret.') }}</p>
            <p class="mono" style="font-size:.75rem">hash_equals(<br>&nbsp;&nbsp;$_SERVER['HTTP_X_DEVLIOPAY_SIGNATURE'],<br>&nbsp;&nbsp;hash_hmac('sha256', $body, $secret)<br>)</p>
        </div>
        <div class="w full" data-reveal>
            <div class="kicker">{{ __('REST API quickstart') }}</div>
            <div class="mono" style="font-size:.82rem;line-height:2">
                GET /api/v1/services — {{ __('list your services') }}<br>
                GET /api/v1/services/{id} — {{ __('service detail') }}<br>
                POST /api/v1/services/{id}/reinstall — {{ __('reinstall') }}<br>
                GET /api/v1/invoices — {{ __('list your invoices') }}<br>
                <br>
                Authorization: Bearer &lt;token&gt;
            </div>
        </div>
    </div>
</section>
@endsection
