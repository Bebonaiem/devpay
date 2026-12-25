@extends('admin.layout')
@section('title', __('Edit template'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs"><a href="{{ route('admin.notifications.index') }}">{{ __('Notification templates') }}</a> / {{ $template->event }}</div>
        <h1>{{ $template->name }}</h1>
        <p class="sub mono">{{ $template->event }}</p>
    </div>
</div>
<div class="card" style="max-width:680px">
<form method="POST" action="{{ route('admin.notifications.update', $template) }}">
    @csrf @method('PUT')
    <div><label for="f-subject">{{ __('Subject override (blank = default)') }}</label><input id="f-subject" name="subject" maxlength="500" value="{{ old('subject', $template->subject) }}"></div>
    <div><label for="f-body">{{ __('Extra body paragraph (blank = none)') }}</label><textarea id="f-body" name="body" rows="3" maxlength="5000">{{ old('body', $template->body) }}</textarea></div>
    <p class="mut" style="font-size:.85rem">{{ __('Placeholders: :name :site :invoice_id :total :service_id :order_id :ticket_id :amount :code :date :decision :count') }}</p>
    <div style="display:flex;gap:20px;flex-wrap:wrap;margin:10px 0 14px">
        <label><input type="checkbox" name="mail_enabled" value="1" @checked(old('mail_enabled', $template->mail_enabled))> {{ __('Send email') }}</label>
        <label><input type="checkbox" name="channels_enabled" value="1" @checked(old('channels_enabled', $template->channels_enabled))> {{ __('Send Discord / Telegram') }}</label>
        <label><input type="checkbox" name="active" value="1" @checked(old('active', $template->active))> {{ __('Active') }}</label>
    </div>
    <button class="btn" type="submit">{{ __('Save template') }}</button>
</form>
</div>
@endsection
