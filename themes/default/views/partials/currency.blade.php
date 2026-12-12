@php($cur = \App\Models\Currency::resolveDisplayCode())
<div class="dd dd-cur" data-currency>
    <button class="dd-btn cur-btn" type="button" aria-haspopup="true" aria-expanded="false" aria-label="{{ __('Currency') }}: {{ $cur }}">
        <span class="dd-code">{{ $cur }}</span>
        <span class="chev" aria-hidden="true">@include('partials.icon', ['name' => 'chev'])</span>
    </button>
    <div class="dd-menu cur-menu" role="menu" hidden>
        <p class="dd-label">{{ __('Currency') }}</p>
        @foreach(\App\Models\Currency::query()->where('active', true)->orderBy('code')->get() as $c)
            <a role="menuitem" href="{{ route('currency.switch', $c->code) }}" class="{{ $cur === $c->code ? 'on' : '' }}">
                <span class="lang-code">{{ $c->code }}</span>
                <span class="lang-name">{{ $c->name }}</span>
                @if($cur === $c->code)<span class="check" aria-hidden="true">@include('partials.icon', ['name' => 'check'])</span>@endif
            </a>
        @endforeach
    </div>
</div>
