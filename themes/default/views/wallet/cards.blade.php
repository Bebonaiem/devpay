@extends('account')

@section('title', __('Saved cards'))

@section('acc')
<section class="section" style="padding-top:26px">
    <div class="page-head">
        <div class="ph-main">
            <div class="kicker">{{ __('Saved cards') }}</div>
            <h1>{{ __('One-click renewals.') }}</h1>
            <p class="sub">{{ __('Save a card once — renewals charge it automatically. You can remove it anytime from the panel.') }}</p>
        </div>
    </div>

    @if(request('saved'))
        <div class="notice success" role="status">
            <span class="eico">@include('partials.icon', ['name' => 'check-circle'])</span>
            <div>{{ __('Card saved.') }}</div>
        </div>
    @endif

    <div class="grid-2" style="margin-top:18px">
        <div class="card" data-reveal>
            <div class="card-head">
                <h2>{{ __('Saved cards') }}</h2>
                @if($cards->count())
                    <span class="pill ok">{{ __('Active') }}</span>
                @else
                    <span class="pill">{{ __('Not set') }}</span>
                @endif
            </div>
            @if($cards->count())
                <p class="mut small">{{ __('A card is saved for auto-renewal. Renewal invoices are charged automatically when they are due.') }}</p>
                @foreach($cards as $card)
                    <div class="list-row" style="padding:11px 0">
                        <div class="lr-main">
                            <div class="lr-title" style="font-size:.9rem">
                                @include('partials.card-brand', ['brand' => $card->brand]) {{ $card->brandLabel() }}
                                @if($card->is_default)
                                    <span class="pill ok">{{ __('default') }}</span>
                                @endif
                            </div>
                            @if($card->expiryLabel())
                                <div class="lr-sub">{{ __('Expires') }} {{ $card->expiryLabel() }}</div>
                            @endif
                        </div>
                        <div class="row-flex">
                            @unless($card->is_default)
                                <form method="POST" action="{{ route('wallet.cards.default', $card) }}" data-submit-loading>@csrf
                                    <button class="btn ghost sm" type="submit">{{ __('Make default') }}</button>
                                </form>
                            @endunless
                            <form method="POST" action="{{ route('wallet.cards.destroy', $card) }}" data-submit-loading>@csrf @method('DELETE')
                                <button class="btn danger sm" type="submit" data-confirm="{{ __('Remove this card?') }}">{{ __('Remove') }}</button>
                            </form>
                        </div>
                    </div>
                @endforeach
            @else
                <p class="mut small">{{ __('No card saved. Add one to let renewals charge automatically instead of waiting for a manual payment.') }}</p>
            @endif
            <form method="POST" action="{{ route('wallet.cards.save') }}" data-submit-loading>
                @csrf
                <button class="btn {{ $cards->count() ? 'ghost' : '' }} block" type="submit">
                    @include('partials.icon', ['name' => 'card']) {{ $cards->count() ? __('Add another card') : __('Save card') }}
                </button>
            </form>
            <ul class="trust-list">
                <li>@include('partials.icon', ['name' => 'lock']) {{ __('Card details stay with Stripe — never on our servers.') }}</li>
            </ul>
        </div>

        <div class="card" data-reveal>
            <div class="card-head"><h2>{{ __('API tokens') }}</h2></div>
            <p class="mut small">{{ __('Create tokens to connect Discord bots or external apps.') }}</p>

            <form method="POST" action="{{ route('api-tokens.store') }}" data-submit-loading>
                @csrf
                <div class="field">
                    <label class="lbl" for="token-name">{{ __('Token name') }}</label>
                    <input class="in" id="token-name" type="text" name="name" placeholder="My bot" required>
                </div>
                <div class="field">
                    <label class="lbl" for="token-expires">{{ __('Expires') }}</label>
                    <select class="in" id="token-expires" name="expires">
                        <option value="never">{{ __('Never') }}</option>
                        <option value="30days">30 days</option>
                        <option value="90days">90 days</option>
                    </select>
                </div>
                <div class="field">
                    <span class="lbl">{{ __('Scopes') }}</span>
                    <div class="row-flex">
                        @foreach(['invoices:read', 'services:read', 'services:reinstall'] as $scope)
                            <label class="chip" style="cursor:pointer">
                                <input type="checkbox" name="abilities[]" value="{{ $scope }}" @checked($scope !== 'services:reinstall')>
                                <span class="mono" style="font-size:.78rem">{{ $scope }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
                <button class="btn dark" type="submit">@include('partials.icon', ['name' => 'key']) {{ __('Create token') }}</button>
            </form>

            @if($tokens->count())
                <hr class="hr">
                <div class="card-head"><h2>{{ __('Your tokens') }}</h2></div>
                @foreach($tokens as $token)
                    <div class="list-row" style="padding:11px 0">
                        <div class="lr-main">
                            <div class="lr-title" style="font-size:.9rem">{{ $token->name }}</div>
                            <div class="lr-sub">{{ __('Created') }} {{ $token->created_at->format('Y-m-d') }} · {{ __('Last used') }} {{ $token->last_used_at?->format('Y-m-d H:i') ?? __('never') }}</div>
                        </div>
                        <form method="POST" action="{{ route('wallet.tokens.destroy', $token->id) }}" data-submit-loading>@csrf @method('DELETE')
                            <button class="btn danger sm" type="submit" data-confirm="{{ __('Revoke this token?') }}">{{ __('Revoke') }}</button>
                        </form>
                    </div>
                @endforeach
            @endif
        </div>

        <div class="card" data-reveal>
            <div class="card-head"><h2>{{ __('API clients') }}</h2></div>
            <p class="mut small">{{ __('Machine credentials for bots and server-side integrations. The secret is shown once — store it in your app environment, never in code.') }}</p>

            <form method="POST" action="{{ route('api-clients.store') }}" data-submit-loading>
                @csrf
                <div class="field">
                    <label class="lbl" for="client-name">{{ __('Client name') }}</label>
                    <input class="in" id="client-name" type="text" name="name" placeholder="Monitoring bot" required>
                </div>
                <div class="field">
                    <label class="lbl" for="client-expires">{{ __('Expires') }}</label>
                    <select class="in" id="client-expires" name="expires">
                        <option value="never">{{ __('Never') }}</option>
                        <option value="30days">30 days</option>
                        <option value="90days">90 days</option>
                    </select>
                </div>
                <div class="field">
                    <span class="lbl">{{ __('Scopes') }}</span>
                    <div class="row-flex">
                        @foreach(['invoices:read', 'services:read', 'services:reinstall'] as $scope)
                            <label class="chip" style="cursor:pointer">
                                <input type="checkbox" name="abilities[]" value="{{ $scope }}" @checked($scope !== 'services:reinstall')>
                                <span class="mono" style="font-size:.78rem">{{ $scope }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
                <button class="btn dark" type="submit">@include('partials.icon', ['name' => 'key']) {{ __('Create API client') }}</button>
            </form>

            @if(($clients ?? collect())->count())
                <hr class="hr">
                <div class="card-head"><h2>{{ __('Your API clients') }}</h2></div>
                @foreach($clients as $client)
                    <div class="list-row" style="padding:11px 0">
                        <div class="lr-main">
                            <div class="lr-title" style="font-size:.9rem">{{ $client->name }} <span class="faint tiny mono">{{ $client->client_id }}</span></div>
                            <div class="lr-sub">{{ __('Created') }} {{ $client->created_at->format('Y-m-d') }} · {{ implode(' · ', $client->abilities ?? []) }}@if($client->expires_at) · {{ __('Expires') }} {{ $client->expires_at->format('Y-m-d') }}@endif · {{ __('Last used') }} {{ $client->tokens->first()?->last_used_at?->format('Y-m-d') ?? __('never') }}</div>
                        </div>
                        <div class="row-flex" style="gap:6px">
                            @unless($client->isExpired())
                                <form method="POST" action="{{ route('api-clients.rotate', $client) }}" data-submit-loading>@csrf<button class="btn ghost sm" type="submit" data-confirm="{{ __('Rotate this client secret? The current secret will stop working immediately.') }}">{{ __('Rotate secret') }}</button></form>
                            @endunless
                            <form method="POST" action="{{ route('api-clients.destroy', $client) }}" data-submit-loading>@csrf @method('DELETE')
                                <button class="btn danger sm" type="submit" data-confirm="{{ __('Revoke this API client?') }}">{{ __('Revoke') }}</button>
                            </form>
                        </div>
                    </div>
                @endforeach
            @endif
        </div>
    </div>
</section>
@endsection
