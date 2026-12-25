@extends('account')

@section('title', __('Profile'))

@section('acc')
<section class="section" style="padding-top:26px">
    <div class="page-head">
        <div class="ph-main">
            <div class="kicker">{{ __('Profile') }}</div>
            <h1>{{ __('Your account details.') }}</h1>
            <p class="sub">{{ __('Update your name, country, preferred language, or password.') }}</p>
        </div>
    </div>

    <div class="grid-2">
        <div class="card" data-reveal>
            <div class="card-head"><h2>{{ __('Personal info') }}</h2></div>
            <form method="POST" action="{{ route('profile.update') }}" data-submit-loading>
                @csrf @method('PUT')
                <div class="form-grid">
                    <div class="field">
                        <label class="lbl" for="prof-first">{{ __('First name') }}</label>
                        <input id="prof-first" class="in" type="text" name="first_name" value="{{ old('first_name', $user->first_name) }}" required autocomplete="given-name">
                    </div>
                    <div class="field">
                        <label class="lbl" for="prof-last">{{ __('Last name') }}</label>
                        <input id="prof-last" class="in" type="text" name="last_name" value="{{ old('last_name', $user->last_name) }}" required autocomplete="family-name">
                    </div>
                </div>
                <div class="field">
                    <label class="lbl" for="prof-email">{{ __('Email') }}</label>
                    <div class="in-wrap">
                        @include('partials.icon', ['name' => 'mail'])
                        <input id="prof-email" class="in" type="email" value="{{ $user->email }}" disabled>
                    </div>
                    <div class="help">{{ __('You can change your email from') }} <a href="{{ route('security.index') }}">{{ __('Security') }}</a>.</div>
                </div>
                <div class="form-grid">
                    <div class="field">
                        <label class="lbl" for="prof-country">{{ __('Country') }}</label>
                        <select id="prof-country" class="in" name="country">
                            <option value="">— {{ __('Select') }} —</option>
                            @foreach($countries as $code => $name)
                                <option value="{{ $code }}" @selected(old('country', $user->country) === $code)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label class="lbl" for="prof-lang">{{ __('Language') }}</label>
                        <select id="prof-lang" class="in" name="lang">
                            @foreach($locales as $code => $meta)
                                <option value="{{ $code }}" @selected(old('lang', $user->lang) === $code)>{{ $meta['name'] }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <button class="btn" type="submit">{{ __('Save') }}</button>
            </form>
        </div>

        <div class="card" data-reveal>
            <div class="card-head"><h2>{{ __('Change password') }}</h2></div>
            <form method="POST" action="{{ route('profile.password') }}" data-submit-loading>
                @csrf @method('PUT')
                @unless($user->canSkipPasswordConfirmation())
                <div class="field">
                    <label class="lbl" for="prof-cur-pass">{{ __('Current password') }}</label>
                    <div class="in-wrap has-action">
                        <input id="prof-cur-pass" class="in" type="password" name="current_password" required autocomplete="current-password">
                        <button class="in-action" type="button" data-pw-toggle="prof-cur-pass" aria-label="{{ __('Show password') }}">@include('partials.icon', ['name' => 'eye'])</button>
                    </div>
                </div>
                @endunless
                <div class="field">
                    <label class="lbl" for="prof-new-pass">{{ __('New password') }}</label>
                    <div class="in-wrap has-action">
                        <input id="prof-new-pass" class="in" type="password" name="password" required autocomplete="new-password">
                        <button class="in-action" type="button" data-pw-toggle="prof-new-pass" aria-label="{{ __('Show password') }}">@include('partials.icon', ['name' => 'eye'])</button>
                    </div>
                    <div class="help">{{ __('At least 8 characters. Mix letters, numbers and symbols.') }}</div>
                </div>
                <div class="field">
                    <label class="lbl" for="prof-conf-pass">{{ __('Confirm password') }}</label>
                    <div class="in-wrap has-action">
                        <input id="prof-conf-pass" class="in" type="password" name="password_confirmation" required autocomplete="new-password">
                        <button class="in-action" type="button" data-pw-toggle="prof-conf-pass" aria-label="{{ __('Show password') }}">@include('partials.icon', ['name' => 'eye'])</button>
                    </div>
                </div>
                <button class="btn dark" type="submit">{{ __('Change password') }}</button>
            </form>

            <hr class="hr">
            <div class="row-flex" style="justify-content:space-between">
                <div>
                    <strong class="small">{{ __('Two-factor authentication') }}</strong>
                    <div class="faint tiny">{{ $user->hasTwoFactor() ? __('Enabled') : __('Off — add a second lock') }}</div>
                </div>
                <a class="btn ghost sm" href="{{ route('security.index') }}">{{ __('Security') }}</a>
            </div>
        </div>
    </div>
</section>
@endsection
