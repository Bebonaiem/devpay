@extends('layout')

@section('title', __('Home'))

@section('content')
@foreach($announcements as $a)
    <div class="announce-bar" data-reveal><span class="led {{ $a->type === 'error' ? 'bad' : ($a->type === 'warning' ? 'warn' : 'ok') }}"></span><span><strong>{{ $a->title() }}</strong>@if($a->body()) — {{ $a->body() }}@endif</span>@auth<form method="POST" action="{{ route('announcements.dismiss', $a) }}" style="display:inline">@csrf<button class="btn ghost sm icon" type="submit" aria-label="{{ __('Dismiss announcement') }}">×</button></form>@else<button type="button" aria-label="{{ __('Dismiss announcement') }}" onclick="this.parentElement.remove()">×</button>@endauth</div>
@endforeach

<section class="hero-v2">
    <div class="hero-grid">
        <div>
            <span class="hero-badge"><span class="led ok"></span>{{ __('Game hosting, minus the waiting') }}</span>
            <h1>{{ __('Game servers in minutes') }}<span class="grad-text">.</span></h1>
            <p class="lead">{{ __('Pick a plan, pay with Stripe, your server starts automatically.') }} {{ __('No tickets. No setup queues. Just play.') }}</p>
            <div class="hero-cta">
                <a class="btn lg" href="{{ route('shop.index') }}">{{ __('Browse plans') }}</a>
                <a class="btn ghost lg" href="{{ route('status') }}">{{ __('Server status') }}</a>
            </div>
            <p class="micro-trust"><span class="ok">✓</span> {{ __('No credit card required to look around.') }} <span class="mut">·</span> {{ __('Cancel-safe grace period') }}</p>
            <div class="hero-stats">
                <div class="hstat" data-reveal><b dir="ltr">~2<em>min</em></b><span>{{ __('avg. setup time') }}</span></div>
                <div class="hstat d1" data-reveal><b>6</b><span>{{ __('billing cycles') }}</span></div>
                <div class="hstat d2" data-reveal><b>24/7</b><span>{{ __('panel access') }}</span></div>
            </div>
        </div>
        <div>
            <div class="console" aria-hidden="true" data-reveal>
                <div class="console-bar" dir="ltr"><span class="dot" style="background:#f04452"></span><span class="dot" style="background:#ffb224"></span><span class="dot" style="background:#3ddc84"></span><span class="t">deploy — node-02</span></div>
                <div class="console-body" dir="ltr"><span class="g">$</span> devliopay order --plan survival-4gb
<span class="y">→</span> invoice #1042 paid (stripe …4242)
<span class="y">→</span> provisioning on node-02 …
<span class="g">✓</span> server <b>survival-01</b> online
<span class="g">$</span> <span class="cursor"></span></div>
                <div class="console-foot"><span class="led ok"></span>{{ __('Demo preview') }}<span class="sp" style="flex:1"></span><span class="mono">Pterodactyl</span></div>
            </div>
            <div class="trust-strip" data-reveal>
                <span class="trust-chip"><span class="led ok"></span>NVMe STORAGE</span>
                <span class="trust-chip"><span class="led ok"></span>DDOS PROTECTION</span>
                <span class="trust-chip"><span class="led ok"></span>STRIPE CHECKOUT</span>
                <span class="trust-chip"><span class="led ok"></span>PTERODACTYL PANEL</span>
            </div>
        </div>
    </div>
</section>

<div class="marquee" aria-hidden="true">
    <div class="marquee-in">
        @foreach(range(1, 2) as $r)
            @foreach([['Minecraft', 'minecraft.webp'], ['Rust', 'rust.jpg'], ['ARK', 'ark.jpg'], ['FiveM', 'fivem.png'], ['Palworld', 'palworld.jpg'], ['CS2', 'cs2.jpg'], ['Valheim', 'valheim.jpg'], ['DayZ', 'dayz.jpg']] as [$g, $img])
                <span class="chip"><img class="glogo" src="{{ $theme->asset('img/games/'.$img) }}" alt="" loading="lazy">{{ $g }}</span>
            @endforeach
        @endforeach
    </div>
</div>

<section class="section" id="plans">
    <div class="sec-head center" data-reveal>
        <div class="kicker">{{ __('Featured plans') }}</div>
        <h2>{{ __('Start small. Scale when your players show up.') }}</h2>
        <p class="mut">{{ __('Every plan includes the full panel: console, files, databases, backups.') }}</p>
    </div>
    <div class="grid">
        @forelse($products as $product)
            <article class="card lift plan-card @if($loop->first) hot @endif" data-reveal>
                @if($loop->first)<span class="flag">{{ __('Most popular') }}</span>@endif
                @if($product->imageUrl())
                    <div class="pimg-wrap"><img class="pimg" src="{{ $product->imageUrl() }}" alt="{{ $product->name() }}" loading="lazy"></div>
                @else
                    <div class="pimg-fallback" aria-hidden="true">{{ mb_substr($product->name(), 0, 1) }}</div>
                @endif
                <h3>{{ $product->name() }}</h3>
                <p class="mut" style="font-size:.9rem">{{ \Illuminate\Support\Str::limit($product->description(), 90) }}</p>
                @if($price = $product->priceFor('monthly'))
                    <div class="price">{{ \App\Services\BillingService::money((float) $price->price, false) }} <small>{{ \App\Models\Currency::resolveDisplayCode() }} / {{ \App\Services\BillingService::cycleLabel('monthly') }}</small></div>
                @endif
                <ul class="plan-feats">
                    <li><span class="tk">✓</span>{{ __('Instant provisioning') }}</li>
                    <li><span class="tk">✓</span>{{ __('Upgrade anytime') }}</li>
                    <li><span class="tk">✓</span>{{ __('Grace period included') }}</li>
                </ul>
                <a class="btn @if(!$loop->first) ghost @endif block" href="{{ route('shop.show', $product->slug) }}">{{ __('Order now') }}</a>
            </article>
        @empty
            <div class="card" style="grid-column:1/-1">
                <div class="empty">
                    <div style="margin-bottom:6px">@include('partials.icon', ['name' => 'basket', 'class' => 'eico-lg'])</div>
                    <h3>{{ __('Plans are on the way.') }}</h3>
                    <p class="mut">{{ __('New game plans are being prepared — check back soon.') }}</p>
                    <p style="margin:14px 0 0"><a class="btn ghost sm" href="{{ route('status') }}">{{ __('Server status') }}</a></p>
                </div>
            </div>
        @endforelse
    </div>
</section>

<section class="section" style="padding-top:0">
    <div class="sec-head" data-reveal>
        <div class="kicker">{{ __('How it works') }}</div>
        <h2>{{ __('Three steps to online.') }}</h2>
    </div>
    <div class="timeline">
        <div class="tstep" data-reveal><div class="stepn">01</div><h3>{{ __('Pick a plan') }}</h3><p class="mut">{{ __('Choose RAM, CPU and disk. Daily to yearly billing — change cycles anytime.') }}</p></div>
        <div class="tstep d1" data-reveal><div class="stepn">02</div><h3>{{ __('Pay securely') }}</h3><p class="mut">{{ __('Stripe checkout, wallet credit, or a saved card. Coupons welcome.') }}</p></div>
        <div class="tstep d2" data-reveal><div class="stepn">03</div><h3>{{ __('Play') }}</h3><p class="mut">{{ __('The panel provisions your server automatically. Console access in ~2 minutes.') }}</p></div>
    </div>
</section>

<section class="section" style="padding-top:0">
    <div class="sec-head" data-reveal>
        <div class="kicker">{{ __('Why us') }}</div>
        <h2>{{ __('Hosting that respects you.') }}</h2>
    </div>
    <div class="bento">
        <div class="card feat bento-big" data-reveal><span class="n">01</span><h3>{{ __('Billing that respects you') }}</h3><p>{{ __('Daily to yearly cycles, wallet credit, coupons, and a grace period before anything stops.') }}</p></div>
        <div class="card feat" data-reveal style="grid-area:side1"><span class="n">02</span><h3>{{ __('Real control panel') }}</h3><p>{{ __('Every server runs on Pterodactyl: console, files, backups, reinstall — one click away.') }}</p></div>
        <div class="card feat" data-reveal style="grid-area:side2"><span class="n">03</span><h3>{{ __('Humans on support') }}</h3><p>{{ __('Tickets with real replies, a live status board, and maintenance notices before downtime.') }}</p></div>
    </div>
</section>

<section class="section faq" style="padding-top:0">
    <div class="sec-head" data-reveal>
        <div class="kicker">{{ __('Questions') }}</div>
        <h2>{{ __('Before you ask') }}</h2>
    </div>
    <div class="faq-grid">
        <div>
            @forelse($faqs as $faq)
                <details data-reveal><summary>{{ $faq->question() }}</summary><p class="mut">{{ $faq->answer() }}</p></details>
            @empty
                <details data-reveal><summary>{{ __('How fast is setup?') }}</summary><p class="mut">{{ __('Payment confirmed → server created automatically, usually under two minutes.') }}</p></details>
                <details data-reveal><summary>{{ __('What happens if I miss a payment?') }}</summary><p class="mut">{{ __('You get reminders, then a short suspension — your files stay put through the grace period.') }}</p></details>
                <details data-reveal><summary>{{ __('Can I upgrade later?') }}</summary><p class="mut">{{ __('Yes — pay only the prorated difference, resources change without reinstall.') }}</p></details>
            @endforelse
        </div>
        <div class="card faq-side" data-reveal>
            <div class="kicker" style="justify-content:center">{{ __('Support') }}</div>
            <h3>{{ __('Stuck? Talk to a human.') }}</h3>
            <p class="mut">{{ __('Open a ticket — on-call humans, not bots.') }}</p>
            <p style="margin:16px 0 0"><a class="btn block" href="{{ route('tickets.create') }}">{{ __('New ticket') }}</a></p>
        </div>
    </div>
</section>

@if($testimonials->count())
    <section class="section" style="padding-top:0">
        <div class="sec-head" data-reveal>
            <div class="kicker">{{ __('Wall of love') }}</div>
            <h2>{{ __('Hosts talk. Ours brag.') }}</h2>
        </div>
        @if($testimonials->count() === 1)
            @php($t = $testimonials->first())
            <div class="card t-featured" data-reveal>
                <span class="qmark" aria-hidden="true">“</span>
                <div class="stars">@for($i = 0; $i < max(1, min(5, $t->rating)); $i++)@include('partials.icon', ['name' => 'star'])@endfor</div>
                <blockquote>“{{ $t->text() }}”</blockquote>
                <div class="who">
                    <span class="t-ava" aria-hidden="true">{{ mb_substr($t->name, 0, 1) }}@if($t->avatarUrl())<img src="{{ $t->avatarUrl() }}" alt="" loading="lazy" onerror="this.remove()">@endif</span>
                    <strong>{{ $t->name }}</strong>
                </div>
            </div>
        @else
            @php($wall = $testimonials->values())
            @php($rowA = $wall->filter(fn ($t, $i) => $i % 2 === 0)->values())
            @php($rowB = $wall->filter(fn ($t, $i) => $i % 2 === 1)->values())
            <div class="marquee t-row t-marquee" data-reveal>
                <div class="marquee-in">
                    @foreach(range(1, 2) as $r)
                        @foreach(range(1, 2) as $k)
                            @foreach($rowA as $t)
                                <div class="t-mini">
                                    <div class="t-who">
                                        <span class="t-ava" aria-hidden="true">{{ mb_substr($t->name, 0, 1) }}@if($t->avatarUrl())<img src="{{ $t->avatarUrl() }}" alt="" loading="lazy" onerror="this.remove()">@endif</span>
                                        <div><strong>{{ $t->name }}</strong><div class="stars">@for($i = 0; $i < max(1, min(5, $t->rating)); $i++)@include('partials.icon', ['name' => 'star'])@endfor</div></div>
                                    </div>
                                    <p class="quote">“{{ $t->text() }}”</p>
                                </div>
                            @endforeach
                        @endforeach
                    @endforeach
                </div>
            </div>
            <div class="marquee t-row t-marquee marquee-rev" data-reveal>
                <div class="marquee-in">
                    @foreach(range(1, 2) as $r)
                        @foreach(range(1, 2) as $k)
                            @foreach($rowB as $t)
                                <div class="t-mini">
                                    <div class="t-who">
                                        <span class="t-ava" aria-hidden="true">{{ mb_substr($t->name, 0, 1) }}@if($t->avatarUrl())<img src="{{ $t->avatarUrl() }}" alt="" loading="lazy" onerror="this.remove()">@endif</span>
                                        <div><strong>{{ $t->name }}</strong><div class="stars">@for($i = 0; $i < max(1, min(5, $t->rating)); $i++)@include('partials.icon', ['name' => 'star'])@endfor</div></div>
                                    </div>
                                    <p class="quote">“{{ $t->text() }}”</p>
                                </div>
                            @endforeach
                        @endforeach
                    @endforeach
                </div>
            </div>
        @endif
    </section>
@endif

<section data-reveal>
    <div class="cta-mega">
        <div class="kicker" style="justify-content:center">{{ __('Ready when you are') }}</div>
        <h2>{{ __('Your world is two minutes away.') }}</h2>
        <p class="mut">{{ __('No credit card required to look around.') }}</p>
        <div class="hero-cta">
            <a class="btn lg" href="{{ route('shop.index') }}">{{ __('Browse plans') }}</a>
            <a class="btn ghost lg" href="{{ route('status') }}">{{ __('Server status') }}</a>
        </div>
    </div>
</section>
@endsection
