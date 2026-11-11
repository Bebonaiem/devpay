@extends('account')

@section('title', __('New ticket'))

@section('content')
<section class="section" style="padding-top:30px">
    <div class="kicker">{{ __('Support') }}</div>
    <h1>{{ __('Describe it, we will take it from there.') }}</h1>
    <p class="mut">{{ __('Our team responds as fast as possible. Select your service for faster troubleshooting.') }}</p>

    <div class="card" style="margin-top:20px;max-width:44rem" data-reveal>
        <form method="POST" action="{{ route('tickets.store') }}" enctype="multipart/form-data">
            @csrf
            <div class="field">
                <label class="lbl">{{ __('Subject') }}</label>
                <input class="in" type="text" name="subject" required value="{{ old('subject') }}" placeholder="{{ __('Server lags when 10+ players join') }}">
            </div>

            <div class="grid2" style="display:grid;grid-template-columns:1fr 1fr;gap:16px">
                <div class="field">
                    <label class="lbl">{{ __('Department') }}</label>
                    <select class="in" name="department">
                        <option value="technical" @selected(old('department') === 'technical')>{{ __('Technical Support') }}</option>
                        <option value="billing" @selected(old('department') === 'billing')>{{ __('Billing & Payments') }}</option>
                        <option value="sales" @selected(old('department') === 'sales')>{{ __('Sales & Inquiries') }}</option>
                        <option value="other" @selected(old('department') === 'other')>{{ __('General / Other') }}</option>
                    </select>
                </div>
                <div class="field">
                    <label class="lbl">{{ __('Priority') }}</label>
                    <select class="in" name="priority">
                        <option value="low" @selected(old('priority') === 'low')>{{ __('Low') }}</option>
                        <option value="medium" @selected(old('priority', 'medium') === 'medium')>{{ __('Medium') }}</option>
                        <option value="high" @selected(old('priority') === 'high')>{{ __('High') }}</option>
                    </select>
                </div>
            </div>

            @if(isset($services) && $services->count())
                <div class="field" style="margin-top:14px">
                    <label class="lbl">{{ __('Related Service') }} <small class="mut">({{ __('Optional') }})</small></label>
                    <select class="in" name="service_id">
                        <option value="">{{ __('None / General Question') }}</option>
                        @foreach($services as $svc)
                            <option value="{{ $svc->id }}" @selected(old('service_id') == $svc->id)>
                                #{{ $svc->id }} — {{ $svc->properties['server_name'] ?? $svc->product->name() }} ({{ $svc->product->name() }})
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="field" style="margin-top:14px">
                <label class="lbl">{{ __('Message') }}</label>
                <textarea class="in" name="message" rows="5" required placeholder="{{ __('What happened, when did it start, and what steps have you taken?') }}">{{ old('message') }}</textarea>
            </div>

            <div class="field" style="margin-top:14px">
                <label class="lbl">{{ __('Attachments') }} <small class="mut">({{ __('Max 3 files, 5MB each: png, jpg, webp, pdf, txt, log') }})</small></label>
                <input class="in" type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.txt,.log">
            </div>

            <button class="btn block lg" type="submit" style="margin-top:18px">{{ __('Submit Ticket') }}</button>
        </form>
    </div>
</section>
@endsection
