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
                <h3>{{ __('Auto-renew card') }}</h3>
                @if($user->stripe_pm_id)
                    <span class="pill ok">{{ __('Active') }}</span>
                @else
                    <span class="pill">{{ __('Not set') }}</span>
                @endif
            </div>
            <p class="mut small">
                @if($user->stripe_pm_id)
                    {{ __('A card is saved for auto-renewal. Renewal invoices are charged automatically when they are due.') }}
                @else
                    {{ __('No card saved. Add one to let renewals charge automatically instead of waiting for a manual payment.') }}
                @endif
            </p>
            <form method="POST" action="{{ route('wallet.cards.save') }}" data-submit-loading>
                @csrf
                <button class="btn {{ $user->stripe_pm_id ? 'ghost' : '' }} block" type="submit">
                    @include('partials.icon', ['name' => 'card']) {{ $user->stripe_pm_id ? __('Replace card') : __('Save card') }}
                </button>
            </form>
            <ul class="trust-list">
                <li>@include('partials.icon', ['name' => 'lock']) {{ __('Card details stay with Stripe — never on our servers.') }}</li>
            </ul>
        </div>

        <div class="card" data-reveal>
            <div class="card-head"><h3>{{ __('API tokens') }}</h3></div>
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
                <div class="card-head"><h3>{{ __('Your tokens') }}</h3></div>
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
    </div>
</section>
@endsection
