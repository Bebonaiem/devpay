@extends('account')

@section('title', __('Saved cards'))

@section('content')
<section class="section" style="padding-top:30px">
    <div class="kicker">{{ __('Saved cards') }}</div>
    <h1>{{ __('One-click renewals.') }}</h1>
    <p class="mut">{{ __('Save a card once — renewals charge it automatically.') }}</p>
    @if(request('saved'))
        <div class="notice success">{{ __('Card saved.') }}</div>
    @endif
    <div class="grid" style="margin-top:20px">
        <div class="card" data-reveal>
            <div class="kicker">{{ __('Status') }}</div>
            <p style="font-size:1.05rem">
                @if($user->stripe_pm_id)
                    <span class="led ok"></span>{{ __('A card is saved for auto-renewal.') }}
                @else
                    <span class="led off"></span>{{ __('No card saved.') }}
                @endif
            </p>
            <form method="POST" action="{{ route('wallet.cards.save') }}">
                @csrf
                <button class="btn block" type="submit">{{ __('Save / update card') }}</button>
            </form>
        </div>
    <div class="card" data-reveal>
        <div class="kicker">{{ __('API tokens') }}</div>
        <p class="mut" style="font-size:.9rem">{{ __('Create tokens to connect Discord bots or external apps.') }}</p>
        <form method="POST" action="{{ route('api-tokens.store') }}" class="frow">
            @csrf
            <input class="in" type="text" name="name" placeholder="My bot" required>
            <button class="btn dark" type="submit" style="white-space:nowrap">{{ __('Create token') }}</button>
        </form>
        @if($tokens->count())
            <hr class="hr">
            <div class="kicker">{{ __('Your tokens') }}</div>
            @foreach($tokens as $token)
                <div class="svc">
                    <div class="grow">
                        <div class="nm" style="font-size:.92rem">{{ $token->name }}</div>
                        <div class="sub">{{ __('Created') }} {{ $token->created_at->format('Y-m-d H:i') }} · {{ __('Last used') }} {{ $token->last_used_at?->format('Y-m-d H:i') ?? '—' }}</div>
                    </div>
                    <form method="POST" action="{{ route('wallet.tokens.destroy', $token->id) }}" onsubmit="return confirm('Revoke this token?')">@csrf @method('DELETE')
                        <button class="btn danger sm" type="submit">{{ __('Revoke') }}</button>
                    </form>
                </div>
            @endforeach
        @endif
    </div>
    </div>
</section>
@endsection
