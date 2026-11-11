@extends('account')

@section('title', __('Cancel service'))

@section('content')
<section class="section" style="padding-top:30px">
    <p><a href="{{ route('services.show', $service) }}" class="mut">← {{ $service->product->name() }}</a></p>
    <div class="kicker">{{ __('Cancel service') }}</div>
    <h1>{{ __('Sorry to see you go.') }}</h1>

    @if($existing)
        <div class="notice info">{{ __('You already have a pending cancellation request. Our team will confirm by email.') }}</div>
    @else
        <div class="card" style="border-color:var(--amb)" data-reveal>
            <div class="kicker">{{ __('Before you go') }}</div>
            <p class="mut">{{ __('Wrong plan? Downgrading keeps your files and costs less.') }} <a href="{{ route('services.upgrade', $service) }}">{{ __('See plans') }}</a></p>
            <p class="mut">{{ __('Something broken?') }} <a href="{{ route('tickets.create') }}">{{ __('Talk to support first') }}</a></p>
        </div>

        <div class="card" data-reveal style="margin-top:20px">
            <form method="POST" action="{{ route('services.cancel.store', $service) }}">
                @csrf
                <div class="field">
                    <label class="lbl">{{ __('Why are you leaving?') }}</label>
                    <select class="in" name="reason" required>
                        @foreach(\App\Models\CancellationRequest::REASONS as $reason)
                            <option value="{{ $reason }}">{{ __("cancel.reason.{$reason}") }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label class="lbl">{{ __('Anything we should know? (optional)') }}</label>
                    <textarea class="in" name="note" rows="3"></textarea>
                </div>
                <button class="btn danger block" type="submit" onclick="return confirm('{{ __('Request cancellation? The service stays online until we confirm.') }}')">{{ __('Request cancellation') }}</button>
            </form>
        </div>
    @endif
</section>
@endsection
