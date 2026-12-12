@extends('account')

@section('title', __('Cancel service'))

@section('acc')
<section class="section" style="padding-top:24px">
    <nav class="crumbs" aria-label="Breadcrumb">
        <a href="{{ route('services.index') }}">{{ __('My Services') }}</a>
        <span class="sep">/</span>
        <a href="{{ route('services.show', $service) }}">{{ $service->properties['server_name'] ?? $service->product->name() }}</a>
        <span class="sep">/</span>
        <span class="cur">{{ __('Cancel service') }}</span>
    </nav>

    <div class="page-head">
        <div class="ph-main">
            <div class="kicker">{{ __('Cancel service') }}</div>
            <h1>{{ __('Sorry to see you go.') }}</h1>
            <p class="sub">{{ $service->product->name() }} · <span class="mono">#{{ $service->id }}</span> · {{ __('Expires') }} {{ $service->expires_at?->format('Y-m-d') ?? '—' }}</p>
        </div>
    </div>

    @if($existing)
        <div class="notice info" role="status">
            <span class="eico">@include('partials.icon', ['name' => 'info'])</span>
            <div>{{ __('You already have a pending cancellation request. Our team will confirm by email.') }}</div>
        </div>
        <div class="mt-16">
            <a class="btn ghost" href="{{ route('services.show', $service) }}">{{ __('Back to service') }}</a>
        </div>
    @else
        <div class="grid-2">
            <div class="stack">
                <div class="card" data-reveal>
                    <div class="card-head"><h2>{{ __('Before you go') }}</h2></div>
                    <div class="list-row">
                        <span class="eico" style="color:var(--amb)">@include('partials.icon', ['name' => 'spark'])</span>
                        <div class="lr-main">
                            <div class="lr-title" style="font-size:.92rem">{{ __('Wrong plan?') }}</div>
                            <div class="lr-sub">{{ __('Downgrading keeps your files and costs less.') }}</div>
                        </div>
                        <a class="btn ghost sm" href="{{ route('services.upgrade', $service) }}">{{ __('See plans') }}</a>
                    </div>
                    <div class="list-row">
                        <span class="eico" style="color:var(--info)">@include('partials.icon', ['name' => 'ticket'])</span>
                        <div class="lr-main">
                            <div class="lr-title" style="font-size:.92rem">{{ __('Something broken?') }}</div>
                            <div class="lr-sub">{{ __('Talk to support first — most issues are fixed in minutes.') }}</div>
                        </div>
                        <a class="btn ghost sm" href="{{ route('tickets.create') }}">{{ __('Support') }}</a>
                    </div>
                </div>

                <div class="card" data-reveal>
                    <form method="POST" action="{{ route('services.cancel.store', $service) }}" data-submit-loading>
                        @csrf
                        <div class="field">
                            <label class="lbl" for="reason">{{ __('Why are you leaving?') }}<span class="req">*</span></label>
                            <select class="in" id="reason" name="reason" required>
                                @foreach(\App\Models\CancellationRequest::REASONS as $reason)
                                    <option value="{{ $reason }}">{{ \App\Models\CancellationRequest::reasonLabel($reason) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field">
                            <label class="lbl" for="note">{{ __('Anything we should know? (optional)') }}</label>
                            <textarea class="in" id="note" name="note" rows="3" placeholder="{{ __('What could we do better?') }}"></textarea>
                        </div>
                        <button class="btn danger block" type="submit" data-confirm="{{ __('Request cancellation? The service stays online until we confirm.') }}">{{ __('Request cancellation') }}</button>
                        <p class="faint tiny" style="margin:10px 0 0;text-align:center">{{ __('The service stays online until the request is approved.') }}</p>
                    </form>
                </div>
            </div>

            <aside class="card flat" data-reveal>
                <div class="card-head"><h2>{{ __('What happens next') }}</h2></div>
                <ol class="timeline-list">
                    <li><strong>{{ __('We review the request') }}</strong><span class="mut small">{{ __('Usually within one business day.') }}</span></li>
                    <li><strong>{{ __('Service stops at renewal') }}</strong><span class="mut small">{{ __('Your files stay available until the paid period ends.') }}</span></li>
                    <li><strong>{{ __('Final invoice is closed') }}</strong><span class="mut small">{{ __('No further charges after the cancellation is confirmed.') }}</span></li>
                </ol>
            </aside>
        </div>
    @endif
</section>
@endsection
