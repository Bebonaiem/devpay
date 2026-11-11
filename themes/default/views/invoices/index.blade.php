@extends('account')

@section('title', __('Invoices'))

@section('content')
<section class="section" style="padding-top:30px">
    <div class="kicker">{{ __('Invoices') }}</div>
    <h1>{{ __('What you owe, what you paid.') }}</h1>
    <p class="mut">{{ __('Unpaid rows have a Pay button. Paid rows keep their receipt.') }}</p>
    <div class="tblwrap" style="margin-top:20px" data-reveal>
        <table class="tbl">
            <thead><tr><th>#</th><th>{{ __('Type') }}</th><th>{{ __('Total') }}</th><th>{{ __('Status') }}</th><th>{{ __('Due') }}</th><th></th></tr></thead>
            <tbody>
            @forelse($invoices as $invoice)
                <tr>
                    <td data-th="#" class="mono">{{ $invoice->displayNumber() }}</td>
                    <td data-th="{{ __('Type') }}">{{ $invoice->type }}</td>
                    <td data-th="{{ __('Total') }}" class="mono" style="font-size:1.02rem">{{ \App\Services\BillingService::money((float) $invoice->total) }}</td>
                    <td data-th="{{ __('Status') }}"><span class="pill {{ $invoice->isPayable() ? ($invoice->status === 'overdue' ? 'bad' : 'warn') : '' }}">{{ $invoice->status }}</span></td>
                    <td data-th="{{ __('Due') }}" class="mono">{{ $invoice->due_date?->format('Y-m-d') ?? '—' }}</td>
                    <td class="no-th">
                        @if($invoice->isPayable())
                            <a class="btn sm" href="{{ route('invoices.show', $invoice) }}">{{ __('Pay') }}</a>
                        @else
                            <a class="btn dark sm" href="{{ route('invoices.show', $invoice) }}">{{ __('View') }}</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="no-th"><div class="empty">{{ __('Nothing here yet.') }} <a href="{{ route('shop.index') }}">{{ __('Browse plans') }}</a></div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $invoices->links() }}
</section>
@endsection
