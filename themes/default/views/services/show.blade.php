@extends('account')

@section('title', __('Service').' #'.$service->id)

@section('acc')
<section class="section" style="padding-top:22px">
    <nav class="crumbs" aria-label="Breadcrumb">
        <a href="{{ route('dashboard') }}">{{ __('Dashboard') }}</a>
        <span class="sep">/</span>
        <a href="{{ route('services.index') }}">{{ __('My Services') }}</a>
        <span class="sep">/</span>
        <span class="cur mono">#{{ $service->id }}</span>
    </nav>

    <div class="page-head">
        <div class="ph-main">
            <div class="row-flex" style="margin-bottom:8px;gap:8px">
                <span class="pill {{ $service->status === 'active' ? 'ok' : ($service->status === 'suspended' ? 'bad' : '') }}">{{ ucfirst($service->status) }}</span>
                @if($service->isActive() && $service->expires_at)
                    <span class="pill warn">{{ __('Expires in :days days', ['days' => max(0, (int) now()->diffInDays($service->expires_at, false))]) }}</span>
                @endif
            </div>
            <h1>{{ $service->properties['server_name'] ?? $service->product->name() }}</h1>
            <p class="sub mono" style="font-size:.85rem">#{{ $service->id }} · {{ $service->product->name() }} · {{ \App\Services\BillingService::cycleLabel($service->cycle) }}</p>
        </div>
        <div class="ph-actions">
            @if(! empty($panelUrl))
                <a class="btn" href="{{ $panelUrl }}" target="_blank" rel="noopener">@include('partials.icon', ['name' => 'monitor']) {{ __('Open control panel') }}</a>
            @endif
            <a class="btn ghost" href="{{ route('services.upgrade', $service) }}">{{ __('Upgrade plan') }}</a>
            <form method="POST" action="{{ route('services.renew', $service) }}">@csrf<button class="btn ghost" type="submit">{{ __('Renew plan') }}</button></form>
        </div>
    </div>

    @if($service->status === 'suspended')
        <div class="notice warning" role="alert">
            <span class="eico">@include('partials.icon', ['name' => 'alert'])</span>
            <div>{{ __('Suspended for non-payment. Your files are kept through the grace period — pay to resume instantly.') }}</div>
        </div>
    @endif

    @php($conn = $service->properties['connection'] ?? (! empty($service->properties['ip']) && ! empty($service->properties['port']) ? $service->properties['ip'].':'.$service->properties['port'] : null))

    <div class="service-layout">
        <div class="stack">
            @if($conn)
                <div class="card hot" data-reveal>
                    <div class="card-head">
                        <div>
                            <div class="kicker" style="margin-bottom:2px">{{ __('Server Connection Address') }}</div>
                            <div class="small mut">{{ __('Paste this in your game client.') }}</div>
                        </div>
                    </div>
                    <div class="conn-row">
                        <code class="addr mono" id="server-conn-str">{{ $conn }}</code>
                        <button class="btn sm copy-btn" type="button" data-copy-target="#server-conn-str" data-copied-text="{{ __('Copied!') }}">
                            @include('partials.icon', ['name' => 'copy']) <span data-copy-label>{{ __('Copy Address') }}</span>
                        </button>
                    </div>
                </div>
            @endif

            @if($service->isActive() && ($service->ptero_server_id || ! empty($service->properties['ptero_identifier'])))
                <div class="card" data-reveal>
                    <div class="card-head">
                        <h3>{{ __('Server Power Controls') }}</h3>
                        <span class="faint tiny">{{ __('Instant actions') }}</span>
                    </div>
                    <div class="row-flex">
                        <form method="POST" action="{{ route('services.power', $service) }}">
                            @csrf
                            <input type="hidden" name="signal" value="start">
                            <button class="btn ok sm" type="submit">@include('partials.icon', ['name' => 'play']) {{ __('Start') }}</button>
                        </form>
                        <form method="POST" action="{{ route('services.power', $service) }}">
                            @csrf
                            <input type="hidden" name="signal" value="restart">
                            <button class="btn ghost sm" type="submit">@include('partials.icon', ['name' => 'restart']) {{ __('Restart') }}</button>
                        </form>
                        <form method="POST" action="{{ route('services.power', $service) }}">
                            @csrf
                            <input type="hidden" name="signal" value="stop">
                            <button class="btn danger sm" type="submit" data-confirm="{{ __('Stop this server?') }}">@include('partials.icon', ['name' => 'stop']) {{ __('Stop') }}</button>
                        </form>
                    </div>
                </div>
            @endif

            <div class="card" data-reveal>
                <div class="card-head">
                    <h3>{{ __('Invoices') }}</h3>
                    <a class="small" href="{{ route('invoices.index') }}">{{ __('All invoices') }}</a>
                </div>
                @if($service->invoices->count())
                    <div class="tblwrap" style="border:0;box-shadow:none;background:transparent">
                        <table class="tbl">
                            <thead><tr><th>#</th><th>{{ __('Type') }}</th><th>{{ __('Total') }}</th><th>{{ __('Status') }}</th><th>{{ __('Due Date') }}</th><th></th></tr></thead>
                            <tbody>
                            @foreach($service->invoices->sortByDesc('id') as $invoice)
                                <tr>
                                    <td data-th="#" class="mono">{{ $invoice->displayNumber() }}</td>
                                    <td data-th="{{ __('Type') }}">{{ ucfirst($invoice->type) }}</td>
                                    <td data-th="{{ __('Total') }}" class="mono">{{ \App\Services\BillingService::money((float) $invoice->total) }}</td>
                                    <td data-th="{{ __('Status') }}"><span class="pill {{ $invoice->status === 'paid' ? 'ok' : ($invoice->isPayable() ? ($invoice->status === 'overdue' ? 'bad' : 'warn') : '') }}">{{ __($invoice->status) }}</span></td>
                                    <td data-th="{{ __('Due Date') }}" class="mono faint">{{ $invoice->due_date?->format('Y-m-d') ?? '—' }}</td>
                                    <td class="no-th">
                                        <a class="btn {{ $invoice->isPayable() ? '' : 'dark' }} sm" href="{{ route('invoices.show', $invoice) }}">{{ $invoice->isPayable() ? __('Pay') : __('View') }}</a>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="mut small" style="margin:0">{{ __('No invoices recorded for this service.') }}</p>
                @endif
            </div>

            @if(! in_array($service->status, ['terminated', 'pending'], true))
                <div class="card danger-zone" data-reveal>
                    <div class="grow">
                        <strong>{{ __('Danger zone') }}</strong>
                        <div class="small mut">{{ __('Reinstalling wipes the server. Cancelling stops the renewal at the end of the cycle.') }}</div>
                    </div>
                    @if($service->ptero_server_id)
                        <form method="POST" action="{{ route('services.reinstall', $service) }}">@csrf
                            <button class="btn danger sm" type="submit" data-confirm="{{ __('Reinstall wipes the server completely. Continue?') }}">{{ __('Reinstall') }}</button>
                        </form>
                    @endif
                    <a class="btn ghost sm" href="{{ route('services.cancel', $service) }}">{{ __('Cancel service…') }}</a>
                </div>
            @endif
        </div>

        <aside class="stack">
            <div class="card" data-reveal>
                <div class="card-head"><h3>{{ __('Specifications') }}</h3></div>
                <dl class="spec" style="margin:0">
                    <div><dt>{{ __('Expires') }}</dt><dd class="mono">{{ $service->expires_at?->format('Y-m-d') ?? '—' }}</dd></div>
                    <div><dt>{{ __('Identifier') }}</dt><dd class="mono">{{ $service->properties['ptero_identifier'] ?? ($service->ptero_server_id ? '#'.$service->ptero_server_id : '—') }}</dd></div>
                    <div><dt>RAM</dt><dd class="mono">{{ $service->properties['memory'] ?? '—' }} MB</dd></div>
                    <div><dt>CPU</dt><dd class="mono">{{ $service->properties['cpu'] ?? '—' }}%</dd></div>
                    <div><dt>SSD</dt><dd class="mono">{{ $service->properties['disk'] ?? '—' }} MB</dd></div>
                    <div><dt>{{ __('Databases') }}</dt><dd class="mono">{{ $service->properties['databases'] ?? 0 }}</dd></div>
                    <div><dt>{{ __('Backups') }}</dt><dd class="mono">{{ $service->properties['backups'] ?? 0 }}</dd></div>
                    @foreach($service->serviceConfigs as $cfg)
                        <div><dt>{{ $cfg->label }}</dt><dd>{{ $cfg->value }} <small class="faint">(+{{ \App\Services\BillingService::money((float) $cfg->price) }})</small></dd></div>
                    @endforeach
                </dl>
            </div>

            @if($service->ptero_server_id)
                <div class="card" data-reveal>
                    <div class="card-head"><h3>{{ __('Control Panel Credentials') }}</h3></div>
                    <p class="mut small" style="margin:0 0 10px">{{ __('Panel username:') }} <strong class="mono" style="color:var(--txt)">{{ auth()->user()->email }}</strong></p>
                    <p class="faint tiny" style="margin:0">{{ __('If this is your first server, check your email for the password setup link, or use "Forgot Password" on the control panel.') }}</p>
                </div>
            @endif
        </aside>
    </div>
</section>
@endsection
