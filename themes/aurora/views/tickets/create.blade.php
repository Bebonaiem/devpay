@extends('account')

@section('title', __('New ticket'))

@section('acc')
<section class="section" style="padding-top:26px">
    <nav class="crumbs" aria-label="Breadcrumb">
        <a href="{{ route('tickets.index') }}">{{ __('Support') }}</a>
        <span class="sep">/</span>
        <span class="cur">{{ __('New ticket') }}</span>
    </nav>

    <div class="page-head">
        <div class="ph-main">
            <div class="kicker">{{ __('Support') }}</div>
            <h1>{{ __('Describe it, we will take it from there.') }}</h1>
            <p class="sub">{{ __('Our team responds as fast as possible. Select your service for faster troubleshooting.') }}</p>
        </div>
    </div>

    <div class="grid-2">
        <div class="card" data-reveal>
            <form method="POST" action="{{ route('tickets.store') }}" enctype="multipart/form-data" data-submit-loading>
                @csrf
                <div class="field">
                    <label class="lbl" for="subject">{{ __('Subject') }}<span class="req">*</span></label>
                    <input class="in" id="subject" type="text" name="subject" required value="{{ old('subject') }}" placeholder="{{ __('Server lags when 10+ players join') }}">
                </div>

                <div class="form-grid">
                    <div class="field">
                        <label class="lbl" for="department">{{ __('Department') }}</label>
                        <select class="in" id="department" name="department">
                            <option value="technical" @selected(old('department') === 'technical')>{{ __('Technical Support') }}</option>
                            <option value="billing" @selected(old('department') === 'billing')>{{ __('Billing & Payments') }}</option>
                            <option value="sales" @selected(old('department') === 'sales')>{{ __('Sales & Inquiries') }}</option>
                            <option value="other" @selected(old('department') === 'other')>{{ __('General / Other') }}</option>
                        </select>
                    </div>
                    <div class="field">
                        <label class="lbl" for="priority">{{ __('Priority') }}</label>
                        <select class="in" id="priority" name="priority">
                            <option value="low" @selected(old('priority') === 'low')>{{ __('Low') }}</option>
                            <option value="medium" @selected(old('priority', 'medium') === 'medium')>{{ __('Medium') }}</option>
                            <option value="high" @selected(old('priority') === 'high')>{{ __('High') }}</option>
                        </select>
                    </div>
                </div>

                @if(isset($services) && $services->count())
                    <div class="field">
                        <label class="lbl" for="service_id">{{ __('Related Service') }} <span class="faint tiny">({{ __('Optional') }})</span></label>
                        <select class="in" id="service_id" name="service_id">
                            <option value="">{{ __('None / General Question') }}</option>
                            @foreach($services as $svc)
                                <option value="{{ $svc->id }}" @selected(old('service_id') == $svc->id)>
                                    #{{ $svc->id }} — {{ $svc->properties['server_name'] ?? $svc->product->name() }} ({{ $svc->product->name() }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div class="field">
                    <label class="lbl" for="message">{{ __('Message') }}<span class="req">*</span></label>
                    <textarea class="in" id="message" name="message" rows="5" required placeholder="{{ __('What happened, when did it start, and what steps have you taken?') }}">{{ old('message') }}</textarea>
                    <div class="help">{{ __('The more detail you give, the faster we can reproduce it.') }}</div>
                </div>

                <div class="field">
                    <label class="lbl" for="attachments">{{ __('Attachments') }} <span class="faint tiny">({{ __('Max 3 files, 5MB each: png, jpg, webp, pdf, txt, log') }})</span></label>
                    <input class="in multi-file" id="attachments" type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.txt,.log" data-max-files="3" data-max-message="{{ __('You can attach up to 3 files.') }}">
                    <div class="file-chips" data-file-chips data-remove-label="{{ __('Remove') }}"></div>
                    <p class="help" data-file-error style="color:var(--bad)" hidden></p>
                </div>

                <button class="btn lg" type="submit">{{ __('Submit Ticket') }}</button>
            </form>
        </div>

        <aside class="card flat" data-reveal>
            <div class="card-head"><h2>{{ __('Before you send') }}</h2></div>
            <ul class="check-list">
                <li>@include('partials.icon', ['name' => 'search']) {{ __('Check the status page for maintenance windows.') }}</li>
                <li>@include('partials.icon', ['name' => 'clock']) {{ __('Include timestamps — they make logs easy to find.') }}</li>
                <li>@include('partials.icon', ['name' => 'server']) {{ __('Pick the affected service when possible.') }}</li>
            </ul>
            <hr class="hr">
            <p class="faint tiny" style="margin:0">{{ __('Billing questions can also be answered from the invoice page.') }}</p>
        </aside>
    </div>
</section>
@endsection
