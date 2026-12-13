@php
    $pdfLocale = app()->getLocale();
@endphp
<!DOCTYPE html>
{{-- Arabic text is shaped + visually reordered by ArPHP in the controller
     (DomPDF has no Arabic shaping), so the document itself stays LTR. --}}
<html lang="{{ $pdfLocale }}" dir="ltr">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>{{ __('Invoice') }} {{ $invoice->displayNumber() }}</title>
    <style>
        @page {
            margin: 36px 42px 42px 42px;
        }
        body {
            font-family: 'DejaVu Sans', 'Helvetica Neue', Helvetica, Arial, sans-serif;
            color: #1e293b;
            font-size: 13px;
            line-height: 1.5;
            margin: 0;
            padding: 0;
        }
        .header-tbl, .meta-tbl, .items-tbl, .totals-tbl, .footer-tbl {
            width: 100%;
            border-collapse: collapse;
        }
        .brand-title {
            font-size: 24px;
            font-weight: bold;
            color: #0f172a;
            margin: 0 0 4px 0;
            letter-spacing: -0.5px;
        }
        .brand-tag {
            display: inline-block;
            background: #ffb224;
            color: #241503;
            font-size: 11px;
            font-weight: bold;
            padding: 2px 7px;
            border-radius: 4px;
            text-transform: uppercase;
        }
        .company-info {
            color: #64748b;
            font-size: 11px;
            line-height: 1.4;
            margin-top: 6px;
        }
        .invoice-title {
            font-size: 28px;
            font-weight: bold;
            color: #0f172a;
            text-align: right;
            margin: 0;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        .invoice-num {
            font-size: 14px;
            color: #64748b;
            text-align: right;
            font-family: 'DejaVu Sans Mono', monospace;
            margin-top: 2px;
        }
        .status-badge {
            display: inline-block;
            padding: 5px 14px;
            font-size: 12px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 1px;
            border-radius: 6px;
            margin-top: 6px;
        }
        .status-paid {
            background-color: #d1fae5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }
        .status-pending {
            background-color: #fef3c7;
            color: #92400e;
            border: 1px solid #fde68a;
        }
        .status-overdue {
            background-color: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }
        .status-cancelled, .status-refunded {
            background-color: #f1f5f9;
            color: #475569;
            border: 1px solid #e2e8f0;
        }
        .divider {
            height: 2px;
            background-color: #e2e8f0;
            margin: 22px 0 20px 0;
            border: 0;
        }
        .section-heading {
            font-size: 11px;
            font-weight: bold;
            text-transform: uppercase;
            color: #94a3b8;
            letter-spacing: 0.8px;
            margin-bottom: 6px;
        }
        .card-box {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 12px 14px;
        }
        .client-name {
            font-size: 14px;
            font-weight: bold;
            color: #0f172a;
        }
        .client-detail {
            color: #475569;
            font-size: 12px;
            margin-top: 2px;
        }
        .items-tbl {
            margin-top: 24px;
        }
        .items-tbl th {
            background-color: #0f172a;
            color: #ffffff;
            font-size: 11px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 10px 12px;
            text-align: left;
        }
        .items-tbl th.text-right {
            text-align: right;
        }
        .items-tbl td {
            padding: 12px 12px;
            border-bottom: 1px solid #e2e8f0;
            color: #334155;
            font-size: 12px;
        }
        .items-tbl tr:nth-child(even) td {
            background-color: #f8fafc;
        }
        .item-title {
            font-weight: bold;
            color: #0f172a;
            font-size: 13px;
        }
        .item-sub {
            color: #64748b;
            font-size: 11px;
            margin-top: 3px;
        }
        .totals-tbl td {
            padding: 6px 12px;
            font-size: 12px;
        }
        .totals-tbl .grand-total td {
            font-size: 15px;
            font-weight: bold;
            color: #0f172a;
            background-color: #f1f5f9;
            border-top: 2px solid #cbd5e1;
            padding-top: 10px;
            padding-bottom: 10px;
        }
        .payment-box {
            margin-top: 24px;
            padding: 12px 16px;
            background-color: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-radius: 6px;
            color: #166534;
            font-size: 11px;
        }
        .footer-note {
            margin-top: 36px;
            padding-top: 14px;
            border-top: 1px dashed #cbd5e1;
            color: #94a3b8;
            font-size: 11px;
            text-align: center;
        }
    </style>
</head>
<body>

@php
    $snapRow = $invoice->snapshotRecord;
    $snapProps = $snapRow->properties ?? [];
    $companyName = $snapRow->bill_to ?? \App\Models\Setting::get('site.company_name', config('app.name', 'Devliopay'));
    $companyAddress = $snapProps['company']['address'] ?? \App\Models\Setting::get('site.company_address');
    $companyPhone = $snapProps['company']['phone'] ?? \App\Models\Setting::get('site.company_phone');
    $companyTaxId = $snapProps['company']['tax_id'] ?? \App\Models\Setting::get('site.tax_id');
    $statusClass = 'status-' . strtolower($invoice->status);
    $snapshot = $invoice->snapshot();
    $customerName = $snapRow->name ?? $snapshot['user']['name'] ?? $invoice->user->name;
    $customerEmail = $snapshot['user']['email'] ?? $invoice->user->email;
    $customerCountry = $snapshot['user']['country'] ?? $invoice->user->country;
@endphp

<!-- Header -->
<table class="header-tbl">
    <tr>
        <td style="vertical-align: top; width: 55%;">
            <div class="brand-title">{{ $companyName }}</div>
            <span class="brand-tag">{{ __('Hosting & Cloud Services') }}</span>
            <div class="company-info">
                @if($companyAddress)
                    {!! nl2br(e($companyAddress)) !!}<br>
                @endif
                @if($companyPhone)
                    {{ $companyPhone }}<br>
                @endif
                @if($companyTaxId)
                    <strong>{{ __('Tax / VAT ID') }}:</strong> {{ $companyTaxId }}<br>
                @endif
                {{ config('app.url') }}
            </div>
        </td>
        <td style="vertical-align: top; width: 45%; text-align: right;">
            <div class="invoice-title">{{ __('Invoice') }}</div>
            <div class="invoice-num">{{ $invoice->displayNumber() }}</div>
            <div style="margin-top: 4px;">
                <span class="status-badge {{ $statusClass }}">
                    {{ __($invoice->status) }}
                </span>
            </div>
            <div style="margin-top: 8px; color: #475569; font-size: 11px;">
                <strong>{{ __('Date') }}:</strong> {{ $invoice->created_at?->translatedFormat('M d, Y') }}<br>
                @if($invoice->due_date)
                    <strong>{{ __('Due Date') }}:</strong> {{ $invoice->due_date->translatedFormat('M d, Y') }}<br>
                @endif
                @if($invoice->paid_at)
                    <strong>{{ __('Paid Date') }}:</strong> {{ $invoice->paid_at->translatedFormat('M d, Y H:i') }}<br>
                @endif
            </div>
        </td>
    </tr>
</table>

<hr class="divider">

<!-- Bill To & Metadata -->
<table class="meta-tbl">
    <tr>
        <td style="vertical-align: top; width: 50%; padding-right: 12px;">
            <div class="section-heading">{{ __('Billed To') }}</div>
            <div class="card-box">
                <div class="client-name">{{ $customerName }}</div>
                <div class="client-detail">{{ $customerEmail }}</div>
                @if($customerCountry)
                    <div class="client-detail">{{ __('Country') }}: {{ $customerCountry }}</div>
                @endif
                <div class="client-detail" style="color: #94a3b8; font-size: 10px; margin-top: 4px;">{{ __('Customer ID') }}: #{{ $invoice->user_id }}</div>
            </div>
        </td>
        <td style="vertical-align: top; width: 50%; padding-left: 12px;">
            <div class="section-heading">{{ __('Payment Information') }}</div>
            <div class="card-box">
                <div style="font-size: 12px; color: #334155;">
                    <strong>{{ __('Type') }}:</strong> {{ __($invoice->type) }} {{ __('Invoice') }}<br>
                    <strong>{{ __('Currency') }}:</strong> {{ $invoice->currency }}<br>
                    <strong>{{ __('Payment Method') }}:</strong> {{ $invoice->gateway ? ucfirst($invoice->gateway) : __('Credit Card / Wallet') }}<br>
                    @if($invoice->gateway_ref)
                        <strong style="font-size: 10px; color: #64748b;">{{ __('Ref') }}:</strong> <span style="font-family: 'DejaVu Sans Mono', monospace; font-size: 10px;">{{ $invoice->gateway_ref }}</span>
                    @endif
                </div>
            </div>
        </td>
    </tr>
</table>

<!-- Line Items -->
<table class="items-tbl">
    <thead>
        <tr>
            <th style="width: 58%;">{{ __('Description') }}</th>
            <th style="width: 17%; text-align: center;">{{ __('Billing Cycle') }}</th>
            <th style="width: 25%;" class="text-right">{{ __('Amount') }} ({{ $invoice->currency }})</th>
        </tr>
    </thead>
    <tbody>
        @if($invoice->order && $invoice->order->items->count())
            @foreach($invoice->order->items as $item)
                <tr>
                    <td>
                        <div class="item-title">{{ $item->product ? $item->product->name() : ('Item #' . $item->id) }}</div>
                        @if(!empty($item->meta['options']))
                            <div class="item-sub">
                                @foreach($item->meta['options'] as $opt)
                                    + {{ $opt['label'] }}: {{ $opt['value'] }}@if(!$loop->last), @endif
                                @endforeach
                            </div>
                        @endif
                    </td>
                    <td style="text-align: center; color: #64748b;">
                        {{ \App\Services\BillingService::cycleLabel($item->cycle) }}
                    </td>
                    <td style="text-align: right; font-family: 'DejaVu Sans Mono', monospace; font-weight: bold;">
                        {{ number_format((float) $item->price, 2) }}
                    </td>
                </tr>
            @endforeach
        @elseif($invoice->service && $invoice->service->product)
            <tr>
                <td>
                    <div class="item-title">{{ $invoice->service->product->name() }} — {{ __('Renewal') }}</div>
                    <div class="item-sub">
                        {{ __('Service #:id', ['id' => $invoice->service->id]) }}
                        @if(!empty($invoice->service->properties['connection']))
                            ({{ $invoice->service->properties['connection'] }})
                        @endif
                    </div>
                </td>
                <td style="text-align: center; color: #64748b;">
                    {{ \App\Services\BillingService::cycleLabel($invoice->service->cycle) }}
                </td>
                <td style="text-align: right; font-family: 'DejaVu Sans Mono', monospace; font-weight: bold;">
                    {{ number_format((float) $invoice->subtotal, 2) }}
                </td>
            </tr>
        @else
            <tr>
                <td>
                    <div class="item-title">{{ __($invoice->type) }} {{ __('Service #:id', ['id' => $invoice->service_id ?? $invoice->id]) }}</div>
                    <div class="item-sub">{{ __('Hosting & Cloud Infrastructure Services') }}</div>
                </td>
                <td style="text-align: center; color: #64748b;">—</td>
                <td style="text-align: right; font-family: 'DejaVu Sans Mono', monospace; font-weight: bold;">
                    {{ number_format((float) $invoice->subtotal, 2) }}
                </td>
            </tr>
        @endif
    </tbody>
</table>

<!-- Totals -->
<table style="width: 100%; margin-top: 14px;">
    <tr>
        <td style="width: 50%; vertical-align: top;">
            @if($invoice->status === 'paid')
                <div class="payment-box">
                    <strong>{{ __('Payment Confirmed') }}</strong><br>
                    {{ __('Paid in full on :date via :gateway.', ['date' => $invoice->paid_at?->format('Y-m-d H:i') ?? '—', 'gateway' => $invoice->gateway ? ucfirst($invoice->gateway) : __('Online Payment')]) }}
                    @if($invoice->payments->count())
                        @foreach($invoice->payments as $p)
                            <div style="font-size: 10px; color: #15803d; margin-top: 3px;">
                                {{ __('Txn ID: :txn (:amount :currency)', ['txn' => $p->txn_id, 'amount' => $p->amount, 'currency' => $invoice->currency]) }}
                            </div>
                        @endforeach
                    @endif
                </div>
            @endif
        </td>
        <td style="width: 50%; vertical-align: top;">
            <table class="totals-tbl" style="width: 100%; border-collapse: collapse;">
                <tr>
                    <td style="color: #64748b; text-align: right;">{{ __('Subtotal') }}:</td>
                    <td style="text-align: right; width: 110px; font-family: 'DejaVu Sans Mono', monospace;">
                        {{ number_format((float) $invoice->subtotal, 2) }}
                    </td>
                </tr>
                @if($invoice->setup_fee > 0)
                    <tr>
                        <td style="color: #64748b; text-align: right;">{{ __('Setup Fee') }}:</td>
                        <td style="text-align: right; font-family: 'DejaVu Sans Mono', monospace;">
                            +{{ number_format((float) $invoice->setup_fee, 2) }}
                        </td>
                    </tr>
                @endif
                @if($invoice->discount > 0)
                    <tr>
                        <td style="color: #16a34a; text-align: right;">{{ __('Discount') }}:</td>
                        <td style="text-align: right; color: #16a34a; font-family: 'DejaVu Sans Mono', monospace;">
                            -{{ number_format((float) $invoice->discount, 2) }}
                        </td>
                    </tr>
                @endif
                @if($invoice->tax > 0)
                    <tr>
                        <td style="color: #64748b; text-align: right;">{{ __('Tax / VAT') }}:</td>
                        <td style="text-align: right; font-family: 'DejaVu Sans Mono', monospace;">
                            +{{ number_format((float) $invoice->tax, 2) }}
                        </td>
                    </tr>
                @endif
                <tr class="grand-total">
                    <td style="text-align: right; font-weight: bold;">{{ __('Total Due') }}:</td>
                    <td style="text-align: right; font-family: 'DejaVu Sans Mono', monospace; font-size: 15px; color: #0f172a;">
                        {{ number_format((float) $invoice->total, 2) }} {{ $invoice->currency }}
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>

<!-- Footer Note -->
<div class="footer-note">
    {{ __('Thank you for choosing :company. If you have any questions concerning this invoice, please submit a support ticket via our client portal. All services are governed by our Terms of Service. Generated on :date UTC.', ['company' => $companyName, 'date' => now()->format('Y-m-d H:i:s')]) }}
</div>

</body>
</html>
