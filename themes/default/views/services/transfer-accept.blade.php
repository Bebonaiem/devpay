@extends('account')

@section('title', __('Accept transfer'))

@section('acc')
<section class="section" style="padding-top:26px">
    <div class="card" data-reveal style="max-width:560px">
        <div class="card-head"><h2>{{ __('Accept service transfer') }}</h2></div>
        <p class="mut">{{ __(':from offered you service #:id (:product). Accepting moves ownership and future billing to your account.', ['from' => $transfer->fromUser->name, 'id' => $transfer->service_id, 'product' => $transfer->service->product?->name() ?? '—']) }}</p>
        <dl class="kvlist">
            <div class="kv"><dt>{{ __('Expires') }}</dt><dd class="mono">{{ $transfer->expires_at?->format('Y-m-d') }}</dd></div>
            <div class="kv"><dt>{{ __('Status') }}</dt><dd>{{ __($transfer->service->status) }}</dd></div>
        </dl>
        <form method="POST" action="{{ route('services.transfer.accept.post', request()->route('token')) }}" data-submit-loading>@csrf
            <button class="btn block" type="submit">{{ __('Accept transfer') }}</button>
        </form>
        <a class="btn ghost block" href="{{ route('services.index') }}" style="margin-top:10px">{{ __('Decline for now') }}</a>
    </div>
</section>
@endsection
