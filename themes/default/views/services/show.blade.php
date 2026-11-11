@extends('account')

@section('title', __('Service').' #'.$service->id)

@section('content')
<section class="section" style="padding-top:30px">
    <p><a href="{{ route('services.index') }}" class="mut">← {{ __('My Services') }}</a></p>
    <div class="hero-grid" style="margin-top:10px">
        <div>
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px">
                <span class="led {{ $service->status === 'active' ? 'ok' : ($service->status === 'suspended' ? 'bad' : 'off') }}"></span>
                <span class="pill {{ $service->status === 'active' ? 'ok' : ($service->status === 'suspended' ? 'bad' : '') }}">{{ ucfirst($service->status) }}</span>
                @if($service->status === 'active' && $service->expires_at)
                    <span class="pill" style="background:rgba(255,178,36,.12);color:var(--amb)">{{ __('Expires in :days days', ['days' => max(0, (int) now()->diffInDays($service->expires_at, false))]) }}</span>
                @endif
            </div>

            <h1 style="margin:4px 0 6px">{{ $service->properties['server_name'] ?? $service->product->name() }}</h1>
            <p class="mut mono" style="font-size:.85rem">
                #{{ $service->id }} · {{ $service->product->name() }} · {{ \App\Services\BillingService::cycleLabel($service->cycle) }}
            </p>

            @if($service->status === 'suspended')
                <div class="notice warning" style="margin-top:14px">{{ __('Suspended for non-payment. Your files are kept through the grace period — pay to resume instantly.') }}</div>
            @endif

            @php($conn = $service->properties['connection'] ?? (! empty($service->properties['ip']) && ! empty($service->properties['port']) ? $service->properties['ip'].':'.$service->properties['port'] : null))
            @if($conn)
                <div class="card hot" style="margin-top:18px;padding:16px 20px" data-reveal>
                    <div class="kicker" style="margin-bottom:6px">{{ __('Server Connection Address') }}</div>
                    <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
                        <code class="addr mono" id="server-conn-str" style="font-size:1.15rem;padding:6px 14px;letter-spacing:.5px">{{ $conn }}</code>
                        <button class="btn sm" type="button" id="copy-conn-btn" onclick="copyConnAddress()">
                            @include('partials.icon', ['name' => 'link']) <span id="copy-btn-txt">{{ __('Copy Address') }}</span>
                        </button>
                    </div>
                </div>
            @endif

            <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:20px">
                @if(! empty($panelUrl))
                    <a class="btn" href="{{ $panelUrl }}" target="_blank" rel="noopener">@include('partials.icon', ['name' => 'monitor']) {{ __('Open control panel') }}</a>
                @endif
                <form method="POST" action="{{ route('services.renew', $service) }}">@csrf<button class="btn ghost" type="submit">{{ __('Renew plan') }}</button></form>
                <a class="btn ghost" href="{{ route('services.upgrade', $service) }}">{{ __('Upgrade plan') }}</a>
                @if($service->ptero_server_id)
                    <form method="POST" action="{{ route('services.reinstall', $service) }}">@csrf<button class="btn danger" type="submit" onclick="return confirm('{{ __('Reinstall wipes the server completely. Continue?') }}')">{{ __('Reinstall') }}</button></form>
                @endif
            </div>

            @if($service->isActive() && ($service->ptero_server_id || ! empty($service->properties['ptero_identifier'])))
                <div class="card" style="margin-top:16px;padding:14px 18px" data-reveal>
                    <div class="kicker" style="margin-bottom:10px">{{ __('Server Power Controls') }}</div>
                    <div style="display:flex;gap:10px;flex-wrap:wrap">
                        <form method="POST" action="{{ route('services.power', $service) }}" style="display:inline">
                            @csrf
                            <input type="hidden" name="signal" value="start">
                            <button class="btn sm" type="submit" style="background:rgba(52,211,153,.15);color:#34d399;border:1px solid rgba(52,211,153,.3)">
                                ▶ {{ __('Start') }}
                            </button>
                        </form>
                        <form method="POST" action="{{ route('services.power', $service) }}" style="display:inline">
                            @csrf
                            <input type="hidden" name="signal" value="restart">
                            <button class="btn sm" type="submit" style="background:rgba(255,178,36,.15);color:#fbbf24;border:1px solid rgba(255,178,36,.3)">
                                ⟳ {{ __('Restart') }}
                            </button>
                        </form>
                        <form method="POST" action="{{ route('services.power', $service) }}" style="display:inline">
                            @csrf
                            <input type="hidden" name="signal" value="stop">
                            <button class="btn sm" type="submit" style="background:rgba(239,68,68,.15);color:#f87171;border:1px solid rgba(239,68,68,.3)" onclick="return confirm('{{ __('Stop this server?') }}')">
                                ⏹ {{ __('Stop') }}
                            </button>
                        </form>
                    </div>
                </div>
            @endif

            @if($service->ptero_server_id)
                <div class="card" style="margin-top:18px;background:rgba(255,255,255,.02);border-color:var(--line)" data-reveal>
                    <div class="kicker">{{ __('Control Panel Credentials') }}</div>
                    <p class="mut" style="font-size:.85rem;margin:0">
                        {{ __('Panel username:') }} <strong class="mono" style="color:var(--txt)">{{ auth()->user()->email }}</strong>.<br>
                        {{ __('If this is your first server, check your email for the password setup link, or use "Forgot Password" on the control panel.') }}
                    </p>
                </div>
            @endif

            @if(! in_array($service->status, ['terminated', 'pending'], true))
                <p style="margin-top:16px"><a href="{{ route('services.cancel', $service) }}" class="mut" style="font-size:.85rem">{{ __('Cancel service…') }}</a></p>
            @endif
        </div>

        <div class="card" data-reveal>
            <div class="kicker">{{ __('Specifications & Hardware') }}</div>
            <dl class="spec">
                <div><dt>{{ __('Expires') }}</dt><dd class="mono">{{ $service->expires_at?->format('Y-m-d H:i') ?? '—' }}</dd></div>
                <div><dt>{{ __('Identifier') }}</dt><dd class="mono">{{ $service->properties['ptero_identifier'] ?? ($service->ptero_server_id ? '#'.$service->ptero_server_id : '—') }}</dd></div>
                <div><dt>RAM</dt><dd class="mono">{{ $service->properties['memory'] ?? '—' }} MB</dd></div>
                <div><dt>CPU</dt><dd class="mono">{{ $service->properties['cpu'] ?? '—' }}%</dd></div>
                <div><dt>SSD Disk</dt><dd class="mono">{{ $service->properties['disk'] ?? '—' }} MB</dd></div>
                <div><dt>{{ __('Databases') }}</dt><dd class="mono">{{ $service->properties['databases'] ?? 0 }}</dd></div>
                <div><dt>{{ __('Backups') }}</dt><dd class="mono">{{ $service->properties['backups'] ?? 0 }}</dd></div>
                @foreach($service->serviceConfigs as $cfg)
                    <div><dt>{{ $cfg->label }}</dt><dd>{{ $cfg->value }} <small class="mut">(+{{ \App\Services\BillingService::money((float) $cfg->price) }}/{{ __('cycle') }})</small></dd></div>
                @endforeach
            </dl>
        </div>
    </div>

    <h2 style="margin-top:36px">{{ __('Invoices') }}</h2>
    <div class="tblwrap" data-reveal>
        <table class="tbl">
            <thead><tr><th>#</th><th>{{ __('Type') }}</th><th>{{ __('Total') }}</th><th>{{ __('Status') }}</th><th>{{ __('Due Date') }}</th><th></th></tr></thead>
            <tbody>
            @forelse($service->invoices as $invoice)
                <tr>
                    <td data-th="#" class="mono">{{ $invoice->displayNumber() }}</td>
                    <td data-th="{{ __('Type') }}">{{ ucfirst($invoice->type) }}</td>
                    <td data-th="{{ __('Total') }}" class="mono" style="font-size:1rem">{{ \App\Services\BillingService::money((float) $invoice->total) }}</td>
                    <td data-th="{{ __('Status') }}"><span class="pill {{ $invoice->isPayable() ? ($invoice->status === 'overdue' ? 'bad' : 'warn') : 'ok' }}">{{ $invoice->status }}</span></td>
                    <td data-th="{{ __('Due Date') }}" class="mono">{{ $invoice->due_date?->format('Y-m-d') ?? '—' }}</td>
                    <td class="no-th">
                        @if($invoice->isPayable())
                            <a class="btn sm" href="{{ route('invoices.show', $invoice) }}">{{ __('Pay') }}</a>
                        @else
                            <a class="btn dark sm" href="{{ route('invoices.show', $invoice) }}">{{ __('View') }}</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align:center;padding:30px;color:var(--dim)">{{ __('No invoices recorded for this service.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>

<script>
function copyConnAddress() {
    var el = document.getElementById('server-conn-str');
    var txt = document.getElementById('copy-btn-txt');
    if (!el) return;
    navigator.clipboard.writeText(el.textContent.trim()).then(function () {
        if (txt) {
            var orig = txt.textContent;
            txt.textContent = '{{ __("Copied!") }}';
            setTimeout(function () { txt.textContent = orig; }, 2000);
        }
    });
}
</script>
@endsection
