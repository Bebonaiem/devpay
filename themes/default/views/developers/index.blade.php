@extends('account')

@section('title', __('Developers'))

@section('acc')
<section class="section" style="padding-top:26px">
    <div class="page-head">
        <div class="ph-main">
            <div class="kicker">{{ __('Developers') }}</div>
            <h1>{{ __('Wire Devliopay into your stack.') }}</h1>
            <p class="sub">{{ __('REST API with Sanctum tokens, plus signed outgoing webhooks for every billing event.') }}</p>
        </div>
    </div>

    @if(session('endpoint_secret'))
        <div class="notice info" role="status">
            <span class="eico">@include('partials.icon', ['name' => 'key'])</span>
            <div>
                <strong>{{ __('Signing secret (shown once):') }}</strong>
                <code class="addr">{{ session('endpoint_secret') }}</code>
            </div>
        </div>
    @endif

    <div class="grid-2">
        <div class="card" data-reveal>
            <div class="card-head">
                <h2>{{ __('Outgoing webhooks') }}</h2>
                <span class="faint tiny">{{ $endpoints->count() }}</span>
            </div>

            @forelse($endpoints as $ep)
                <div class="list-row">
                    <span class="led {{ $ep->active ? ($ep->last_status === 'failed' ? 'bad' : 'ok') : 'off' }}"></span>
                    <div class="lr-main">
                        <div class="lr-title" style="font-size:.92rem">{{ $ep->name }}</div>
                        <div class="lr-sub mono">{{ $ep->url }}</div>
                        <div class="lr-sub">{{ implode(', ', $ep->events ?? []) }} · {{ __('last: :s', ['s' => $ep->last_status ?? '—']) }}</div>
                        @if($ep->deliveries->isNotEmpty())
                            <div class="lr-sub">{{ __('Recent deliveries') }}: {{ $ep->deliveries->map(fn ($d) => ($d->success ? '✓' : '✗').' '.$d->event.' ('.($d->status_code ?? '—').') '.$d->created_at->format('Y-m-d H:i'))->implode(' · ') }}</div>
                        @endif
                    </div>
                    <div class="row-flex" style="gap:6px;flex-wrap:nowrap">
                        <form method="POST" action="{{ route('developers.webhooks.test', $ep) }}" data-submit-loading>@csrf<button class="btn ghost sm" type="submit">{{ __('Send test') }}</button></form>
                        <form method="POST" action="{{ route('developers.webhooks.toggle', $ep) }}">@csrf<button class="btn dark sm" type="submit">{{ $ep->active ? __('Pause') : __('Resume') }}</button></form>
                        <form method="POST" action="{{ route('developers.webhooks.destroy', $ep) }}">@csrf @method('DELETE')<button class="btn danger sm" type="submit" data-confirm="{{ __('Delete?') }}">{{ __('Delete') }}</button></form>
                    </div>
                </div>
            @empty
                <p class="mut small" style="margin:0 0 6px">{{ __('No endpoints yet. Add one below.') }}</p>
            @endforelse

            <hr class="hr">
            <div class="card-head"><h2>{{ __('Add endpoint') }}</h2></div>
            <form method="POST" action="{{ route('developers.webhooks.store') }}" data-submit-loading>
                @csrf
                <div class="field">
                    <label class="lbl" for="ep-name">{{ __('Name') }}</label>
                    <input class="in" id="ep-name" type="text" name="name" required placeholder="My Discord bridge">
                </div>
                <div class="field">
                    <label class="lbl" for="ep-url">{{ __('URL (https)') }}</label>
                    <input class="in mono" id="ep-url" type="url" name="url" required placeholder="https://example.com/hooks/devliopay">
                </div>
                <div class="field">
                    <span class="lbl">{{ __('Events') }}</span>
                    <div class="row-flex">
                        @foreach($events as $ev)
                            <label class="chip" style="cursor:pointer">
                                <input type="checkbox" name="events[]" value="{{ $ev }}">
                                <span class="mono" style="font-size:.76rem">{{ $ev }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
                <button class="btn dark" type="submit">{{ __('Create endpoint') }}</button>
            </form>
        </div>

        <div class="stack">
            <div class="card" data-reveal>
                <div class="card-head"><h2>{{ __('API tokens') }}</h2></div>
                @forelse($tokens as $token)
                    <div class="list-row" style="padding:10px 0">
                        <span class="eico faint">@include('partials.icon', ['name' => 'key'])</span>
                        <div class="lr-main">
                            <div class="lr-title" style="font-size:.9rem">{{ $token->name }}</div>
                            <div class="lr-sub">{{ $token->created_at->format('Y-m-d') }}</div>
                        </div>
                    </div>
                @empty
                    <p class="mut small" style="margin:0">{{ __('No tokens yet.') }}</p>
                @endforelse
                <a class="btn ghost sm mt-16" href="{{ route('wallet.cards') }}">{{ __('Manage tokens') }}</a>
            </div>

            <div class="card" data-reveal>
                <div class="card-head"><h2>{{ __('Verify signatures') }}</h2></div>
                <p class="mut small">{{ __('Every delivery carries X-Devliopay-Signature: HMAC-SHA256 of the raw body with your endpoint secret.') }}</p>
                <pre class="code-block" dir="ltr"><code>hash_equals(
  $_SERVER['HTTP_X_DEVLIOPAY_SIGNATURE'],
  hash_hmac('sha256', $body, $secret)
)</code></pre>
            </div>

            <div class="card" data-reveal>
                <div class="card-head"><h2>{{ __('REST API quickstart') }}</h2></div>
                <pre class="code-block" dir="ltr"><code>GET  /api/v1/services
GET  /api/v1/services/{id}
POST /api/v1/services/{id}/reinstall
GET  /api/v1/invoices

Authorization: Bearer &lt;token&gt;</code></pre>
            </div>
        </div>
    </div>
</section>
@endsection
