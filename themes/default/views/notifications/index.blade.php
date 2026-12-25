@extends('account')

@section('title', __('Notifications'))

@section('acc')
<section class="section" style="padding-top:26px">
    <div class="page-head">
        <div class="ph-main">
            <div class="kicker">{{ __('Notifications') }}</div>
            <h1>{{ __('What should we tell you?') }}</h1>
            <p class="sub">{{ __('Switch off anything you do not want. Disabled events never notify you.') }}</p>
        </div>
    </div>

    <form method="POST" action="{{ route('notifications.update') }}" data-submit-loading>
        @csrf
        <div class="card" style="padding:4px 20px" data-reveal>
            @foreach($templates as $i => $t)
                @php($pref = $prefs->get($t->event))
                <div class="pref-row">
                    <div class="grow">
                        <div class="lr-title">{{ $t->name }}</div>
                        <div class="lr-sub mono">{{ $t->event }}</div>
                    </div>
                    <input type="hidden" name="prefs[{{ $i }}][event]" value="{{ $t->event }}">
                    <label class="switch compact">
                        <input type="checkbox" name="prefs[{{ $i }}][mail]" value="1" @checked(old("prefs.{$i}.mail", $pref?->mail_enabled ?? true))>
                        <span class="sw-text"><strong>{{ __('Email') }}</strong></span>
                    </label>
                    <label class="switch compact">
                        <input type="checkbox" name="prefs[{{ $i }}][channels]" value="1" @checked(old("prefs.{$i}.channels", $pref?->channels_enabled ?? true))>
                        <span class="sw-text"><strong>{{ __('Discord / Telegram') }}</strong></span>
                    </label>
                </div>
            @endforeach
        </div>
        <button class="btn mt-16" type="submit">{{ __('Save preferences') }}</button>
    </form>
</section>
@endsection
