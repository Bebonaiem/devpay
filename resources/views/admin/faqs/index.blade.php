@extends('admin.layout')
@section('title', __('FAQs'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('Support') }}</div>
        <h1>{{ __('FAQs') }}</h1>
        <p class="sub">{{ __('Shown on the homepage — edit once, live everywhere.') }}</p>
    </div>
    @role('admin|support')<div class="actions"><a class="btn" href="{{ route('admin.faqs.create') }}">+ {{ __('New') }}</a></div>@endrole
</div>
<div class="card flat">
<table>
    <thead><tr><th scope="col">{{ __('Question') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
    @foreach($faqs as $faq)
        <tr>
            <td class="rowlink">@role('admin|support')<a href="{{ route('admin.faqs.edit', $faq) }}">{{ $faq->question() }}</a>@else{{ $faq->question() }}@endrole</td>
            <td><span class="badge {{ $faq->active ? 'active' : 'closed' }}">{{ $faq->active ? __('on') : __('off') }}</span></td>
            <td>@role('admin|support')<a href="{{ route('admin.faqs.edit', $faq) }}">{{ __('Edit') }}</a>@else<span class="mut">—</span>@endrole</td>
        </tr>
    @endforeach
</tbody></table>
</div>
{{ $faqs->links() }}
@endsection
