@extends('account')

@section('title', __('Notifications'))

@section('content')
<div class="kicker">{{ __('Notifications') }}</div>
<h1>{{ __('What should we tell you?') }}</h1>
<p class="mut">{{ __('Uncheck anything you do not want. Disabled events never notify you.') }}</p>
<form method="POST" action="{{ route('notifications.update') }}" style="margin-top:18px">
    @csrf
    <div class="tblwrap">
    <table class="tbl">
        <thead><tr><th>{{ __('Event') }}</th><th>{{ __('Email') }}</th><th>{{ __('Discord / Telegram') }}</th></tr></thead>
        <tbody>
        @foreach($templates as $i => $t)
            @php $pref = $prefs->get($t->event); @endphp
            <tr>
                <td data-th="{{ __('Event') }}"><b>{{ $t->name }}</b><br><small class="mut mono">{{ $t->event }}</small></td>
                <td data-th="{{ __('Email') }}"><input type="hidden" name="prefs[{{ $i }}][event]" value="{{ $t->event }}"><input type="checkbox" name="prefs[{{ $i }}][mail]" value="1" @checked(old("prefs.{$i}.mail", $pref?->mail_enabled ?? true))></td>
                <td data-th="{{ __('Discord / Telegram') }}"><input type="checkbox" name="prefs[{{ $i }}][channels]" value="1" @checked(old("prefs.{$i}.channels", $pref?->channels_enabled ?? true))></td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    <button class="btn block lg" type="submit" style="margin-top:16px">{{ __('Save preferences') }}</button>
</form>
@endsection
