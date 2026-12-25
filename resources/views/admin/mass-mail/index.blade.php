@extends('admin.layout')
@section('title', __('Mass mail'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('Marketing') }}</div>
        <h1>{{ __('Mass mail') }}</h1>
        <p class="sub">{{ __('Send maintenance notices or promotional announcements to your verified customers.') }}</p>
    </div>
</div>

<div class="kpis">
    <div class="kpi brand"><div class="lbl">{{ __('All verified clients') }}</div><div class="val">{{ $counts['all_verified'] }}</div></div>
    <div class="kpi ok"><div class="lbl">{{ __('Clients with active services') }}</div><div class="val">{{ $counts['active_services'] }}</div></div>
</div>

<div class="card" style="max-width:760px">
    <h2>{{ __('Compose broadcast') }}</h2>
    <form method="POST" action="{{ route('admin.mass-mail.send') }}" data-confirm="{{ __('Send this email broadcast to all matching recipients now?') }}" data-submit-loading>
        @csrf
        <div class="grid2">
            <div>
                <label for="mm-audience">{{ __('Audience') }}</label>
                <select id="mm-audience" name="audience">
                    <option value="all_verified">{{ __('All verified clients') }} ({{ $counts['all_verified'] }})</option>
                    <option value="active_services">{{ __('Clients with active services') }} ({{ $counts['active_services'] }})</option>
                    <option value="product">{{ __('Clients of a specific product') }}</option>
                </select>
            </div>
            <div>
                <label for="mm-product">{{ __('Product (when filtered)') }}</label>
                <select id="mm-product" name="product_id">
                    <option value="">— {{ __('Select') }} —</option>
                    @foreach($products as $p)
                        <option value="{{ $p->id }}">{{ $p->name() }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <label for="mm-subject">{{ __('Email subject') }}</label>
        <input id="mm-subject" name="subject" required maxlength="255" placeholder="{{ __('e.g. Scheduled maintenance notice') }}">
        <label for="mm-title">{{ __('Heading inside email') }}</label>
        <input id="mm-title" name="title" required maxlength="255" placeholder="{{ __('e.g. Maintenance window this Friday') }}">
        <label for="mm-body">{{ __('Message body') }}</label>
        <textarea id="mm-body" name="body" rows="6" required placeholder="{{ __('Each paragraph becomes a line in the branded email template.') }}"></textarea>
        <div class="grid2">
            <div>
                <label for="mm-btn-label">{{ __('Button label (optional)') }}</label>
                <input id="mm-btn-label" name="action_label" maxlength="80" placeholder="{{ __('View status') }}">
            </div>
            <div>
                <label for="mm-btn-url">{{ __('Button URL (optional)') }}</label>
                <input id="mm-btn-url" type="url" name="action_url" maxlength="1000" placeholder="https://…">
            </div>
        </div>
        <button class="btn" type="submit">{{ __('Send broadcast') }}</button>
    </form>
</div>

<div class="card flat">
    <h2>{{ __('Recent broadcasts') }}</h2>
    <table>
        <thead><tr><th scope="col">{{ __('Date') }}</th><th scope="col">{{ __('Subject') }}</th><th scope="col">{{ __('Audience') }}</th><th scope="col">{{ __('Sent / Failed') }}</th><th scope="col">{{ __('By') }}</th></tr></thead>
        <tbody>
            @forelse($history as $log)
                @php($meta = (array) ($log->meta ?? []))
                <tr>
                    <td class="mono mut">{{ $log->created_at?->format('Y-m-d H:i') }}</td>
                    <td>{{ $meta['subject'] ?? '—' }}</td>
                    <td><span class="badge">{{ $meta['audience'] ?? '—' }}</span></td>
                    <td class="mono">{{ $meta['sent'] ?? 0 }} / {{ $meta['failed'] ?? 0 }}</td>
                    <td>{{ $log->actor?->name ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="5"><div class="empty">{{ __('No broadcasts sent yet.') }}</div></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
