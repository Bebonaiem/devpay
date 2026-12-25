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
            @foreach(($serviceActions ?? []) as $action)
                @if(($action['type'] ?? '') === 'button' && !empty($action['url']))
                    <a class="btn" href="{{ $action['url'] }}" target="_blank" rel="noopener">@include('partials.icon', ['name' => $action['icon'] ?? 'monitor']) {{ __($action['label'] ?? '') }}</a>
                @endif
            @endforeach
            @if(empty($serviceActions) && ! empty($panelUrl))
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

            @php($powerActions = collect($serviceActions ?? [])->where('type', 'power')->values())
            @if($powerActions->isEmpty() && $service->isActive() && ($service->ptero_server_id || ! empty($service->properties['ptero_identifier'])))
                @php($powerActions = collect([
                    ['type' => 'power', 'label' => 'Start', 'signal' => 'start', 'icon' => 'play'],
                    ['type' => 'power', 'label' => 'Restart', 'signal' => 'restart', 'icon' => 'restart'],
                    ['type' => 'power', 'label' => 'Stop', 'signal' => 'stop', 'icon' => 'stop', 'danger' => true],
                ]))
            @endif
            @if($powerActions->isNotEmpty())
                <div class="card" data-reveal>
                    <div class="card-head">
                        <h2>{{ __('Server Power Controls') }}</h2>
                        <span class="faint tiny">{{ __('Instant actions') }}</span>
                    </div>
                    <div class="row-flex">
                        @foreach($powerActions as $action)
                            @php($signal = $action['signal'] ?? '')
                            <form method="POST" action="{{ route('services.power', $service) }}">
                                @csrf
                                <input type="hidden" name="signal" value="{{ $signal }}">
                                <button class="btn {{ $signal === 'start' ? 'ok sm' : (in_array($signal, ['stop', 'kill'], true) ? 'danger sm' : 'ghost sm') }}" type="submit" @if(!empty($action['danger']) || in_array($signal, ['stop', 'kill'], true)) data-confirm="{{ __('Stop this server?') }}" @endif>@include('partials.icon', ['name' => $action['icon'] ?? 'power']) {{ __($action['label'] ?? '') }}</button>
                            </form>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="card" data-reveal>
                <div class="card-head">
                    <h2>{{ __('Invoices') }}</h2>
                    <a class="small" href="{{ route('invoices.index') }}">{{ __('All invoices') }}</a>
                </div>
                @php($invoiceList = $serviceInvoices ?? $service->invoices->sortByDesc('id'))
                @if($invoiceList->count())
                    <div class="tblwrap" style="border:0;box-shadow:none;background:transparent">
                        <table class="tbl">
                            <thead><tr><th>#</th><th>{{ __('Type') }}</th><th>{{ __('Total') }}</th><th>{{ __('Status') }}</th><th>{{ __('Due Date') }}</th><th></th></tr></thead>
                            <tbody>
                            @foreach($invoiceList as $invoice)
                                <tr>
                                    <td data-th="#" class="mono">{{ $invoice->displayNumber() }}</td>
                                    <td data-th="{{ __('Type') }}">{{ ucfirst($invoice->type) }}</td>
                                    <td data-th="{{ __('Total') }}" class="mono">{{ \App\Services\BillingService::moneyIn((float) $invoice->total, (string) $invoice->currency) }}</td>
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

            @if(in_array($service->status, ['active', 'suspended'], true))
                <div class="card" data-reveal>
                    <div class="card-head"><h2>{{ __('Auto-renewal') }}</h2></div>
                    <p class="mut small">{{ $service->auto_renew ? __('Renewal invoices are charged automatically to your saved card when due.') : __('Renewal invoices will wait for manual payment — nothing is charged automatically.') }}</p>
                    <form method="POST" action="{{ route('services.auto-renew.toggle', $service) }}" data-submit-loading>@csrf
                        <button class="btn ghost" type="submit">{{ $service->auto_renew ? __('Turn off auto-renew') : __('Turn on auto-renew') }}</button>
                    </form>
                </div>
            @endif

            @if(in_array($service->status, ['active', 'suspended'], true))
                <div class="card" data-reveal>
                    <div class="card-head"><h2>{{ __('Change billing cycle') }}</h2></div>
                    <p class="mut small">{{ __('Applies from the next renewal. Any pending renewal invoice keeps its amount.') }}</p>
                    <form method="POST" action="{{ route('services.cycle', $service) }}" data-submit-loading>@csrf
                        <div class="field">
                            <label class="lbl" for="cycle-select">{{ __('Billing cycle') }}</label>
                            <select class="in" id="cycle-select" name="cycle">
                                @foreach(array_keys(config('devliopay.cycles', [])) as $cycleCode)
                                    @if($service->product->priceFor($cycleCode))
                                        <option value="{{ $cycleCode }}" @selected($service->cycle === $cycleCode)>{{ \App\Services\BillingService::cycleLabel($cycleCode) }}</option>
                                    @endif
                                @endforeach
                            </select>
                        </div>
                        <button class="btn ghost" type="submit">{{ __('Change billing cycle') }}</button>
                    </form>
                </div>
            @endif

            @if($service->status !== 'terminated')
                <div class="card" data-reveal>
                    <div class="card-head"><h2>{{ __('Server name') }}</h2></div>
                    <form method="POST" action="{{ route('services.rename', $service) }}" data-submit-loading>@csrf
                        <div class="field">
                            <label class="lbl" for="rename-name">{{ __('Name') }}</label>
                            <input id="rename-name" class="in" type="text" name="name" maxlength="100" required value="{{ old('name', $service->properties['server_name'] ?? '') }}" placeholder="{{ $service->properties['server_name'] ?? $service->product->name() }}">
                        </div>
                        <button class="btn ghost" type="submit">{{ __('Save name') }}</button>
                    </form>
                </div>
            @endif

            @if($pendingTransfer ?? null)
                <div class="card" data-reveal>
                    <div class="card-head"><h2>{{ __('Pending transfer') }}</h2></div>
                    <p class="mut small">{{ $pendingTransfer->toUser->email }} · {{ __('Expires') }} {{ $pendingTransfer->expires_at->format('Y-m-d') }}</p>
                    <form method="POST" action="{{ route('services.transfer.cancel', $service) }}" data-confirm="{{ __('Cancel this transfer offer? The acceptance link will stop working.') }}" data-submit-loading>@csrf<button class="btn danger sm" type="submit">{{ __('Cancel transfer') }}</button></form>
                </div>
            @endif

            @if(in_array($service->status, ['active', 'suspended'], true))
                <div class="card" data-reveal>
                    <div class="card-head"><h2>{{ __('Transfer this service') }}</h2></div>
                    <p class="mut small">{{ __('Hand this service to another person. They get an acceptance link valid for 3 days — they will need an account with that email to accept. Billing history stays with you.') }}</p>
                    <form method="POST" action="{{ route('services.transfer.request', $service) }}" data-submit-loading>@csrf
                        <div class="field">
                            <label class="lbl" for="tf-email">{{ __('Recipient email') }}</label>
                            <div class="in-wrap">@include('partials.icon', ['name' => 'mail'])<input id="tf-email" class="in" type="email" name="email" required autocomplete="email"></div>
                        </div>
                        <button class="btn ghost" type="submit">{{ __('Send transfer offer') }}</button>
                    </form>
                </div>
            @endif

            @if($isOwner ?? ($service->user_id === auth()->id()))
                <div class="card" data-reveal>
                    <div class="card-head"><h2>{{ __('Team access (sub-users)') }}</h2></div>
                    <p class="mut small">{{ __('Grant another Devliopay account access to manage this server without sharing your password.') }}</p>
                    @forelse($service->members as $member)
                        <div class="list-row" style="padding:8px 0">
                            <div class="lr-main">
                                <div class="lr-title" style="font-size:.9rem">{{ $member->user?->name ?? '—' }}</div>
                                <div class="lr-sub mono">{{ $member->user?->email ?? '' }} · {{ implode(', ', $member->permissions ?? []) }}</div>
                            </div>
                            <form method="POST" action="{{ route('services.members.destroy', [$service, $member]) }}">
                                @csrf @method('DELETE')
                                <button class="btn danger sm" type="submit" data-confirm="{{ __('Remove this team member?') }}">{{ __('Remove') }}</button>
                            </form>
                        </div>
                    @empty
                        <p class="mut small" style="margin:0 0 12px">{{ __('No team members yet.') }}</p>
                    @endforelse
                    <form method="POST" action="{{ route('services.members.store', $service) }}" data-submit-loading>
                        @csrf
                        <div class="field">
                            <label class="lbl" for="tm-email">{{ __('Member email') }}</label>
                            <input class="in" id="tm-email" type="email" name="email" required placeholder="teammate@example.com">
                        </div>
                        <div class="row-flex" style="gap:10px;margin-bottom:12px">
                            @foreach(\App\Models\ServiceMember::PERMISSIONS as $perm)
                                <label class="chip" style="cursor:pointer">
                                    <input type="checkbox" name="permissions[]" value="{{ $perm }}" @checked($perm === 'view')>
                                    <span>{{ __($perm) }}</span>
                                </label>
                            @endforeach
                        </div>
                        <button class="btn ghost sm" type="submit">{{ __('Add member') }}</button>
                    </form>
                </div>
            @endif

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
                <div class="card-head"><h2>{{ __('Specifications') }}</h2></div>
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
                    <div class="card-head"><h2>{{ __('Control Panel Credentials') }}</h2></div>
                    <p class="mut small" style="margin:0 0 10px">{{ __('Panel username:') }} <strong class="mono" style="color:var(--txt)">{{ auth()->user()->email }}</strong></p>
                    <p class="faint tiny" style="margin:0">{{ __('If this is your first server, check your email for the password setup link, or use "Forgot Password" on the control panel.') }}</p>
                </div>
            @endif
        </aside>
    </div>
</section>
@endsection
