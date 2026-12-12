{{--
    Card network badge. Usage: @include('partials.card-brand', ['brand' => $card->brand])
    Decorative (the brand name is spelled out next to it), so aria-hidden.
    Simplified marks drawn per network; unknown brands get a generic card.
--}}
@php($b = strtolower(trim((string) ($brand ?? ''))))
@php($b = match ($b) { 'american express', 'american_express' => 'amex', 'master card' => 'mastercard', 'diners club', 'diners_club' => 'diners', default => $b })
@if($b === 'visa')
    <svg class="card-brand" width="38" height="24" viewBox="0 0 38 24" aria-hidden="true" focusable="false" style="vertical-align:-5px;margin-inline-end:4px">
        <rect width="38" height="24" rx="4" fill="#1A1F71"/>
        <text x="19" y="16.5" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="10" font-weight="800" font-style="italic" fill="#FFFFFF" letter-spacing="1">VISA</text>
    </svg>
@elseif($b === 'mastercard')
    <svg class="card-brand" width="38" height="24" viewBox="0 0 38 24" aria-hidden="true" focusable="false" style="vertical-align:-5px;margin-inline-end:4px">
        <rect width="38" height="24" rx="4" fill="#FFFFFF"/>
        <circle cx="15" cy="12" r="8" fill="#EB001B"/>
        <path d="M19 5.6a8 8 0 0 1 0 12.8 8 8 0 0 1 0-12.8Z" fill="#FF5F00"/>
        <circle cx="23" cy="12" r="8" fill="#F79E1B" fill-opacity="0.85"/>
    </svg>
@elseif($b === 'amex')
    <svg class="card-brand" width="38" height="24" viewBox="0 0 38 24" aria-hidden="true" focusable="false" style="vertical-align:-5px;margin-inline-end:4px">
        <rect width="38" height="24" rx="4" fill="#2E77BC"/>
        <text x="19" y="15.5" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="8.5" font-weight="800" fill="#FFFFFF" letter-spacing="1.5">AMEX</text>
    </svg>
@elseif($b === 'discover')
    <svg class="card-brand" width="38" height="24" viewBox="0 0 38 24" aria-hidden="true" focusable="false" style="vertical-align:-5px;margin-inline-end:4px">
        <rect width="38" height="24" rx="4" fill="#FFFFFF"/>
        <text x="13" y="14.5" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="4.8" font-weight="800" fill="#111111" letter-spacing="0.2">DISCOVER</text>
        <circle cx="31" cy="12" r="5.5" fill="#F48120"/>
    </svg>
@elseif($b === 'diners')
    <svg class="card-brand" width="38" height="24" viewBox="0 0 38 24" aria-hidden="true" focusable="false" style="vertical-align:-5px;margin-inline-end:4px">
        <rect width="38" height="24" rx="4" fill="#FFFFFF"/>
        <circle cx="9" cy="12" r="7" fill="#0079BE"/>
        <path d="M9 5a7 7 0 0 1 0 14Z" fill="#FFFFFF"/>
        <text x="25" y="14.5" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="5.5" font-weight="800" fill="#004C97" letter-spacing="0.4">DINERS</text>
    </svg>
@elseif($b === 'jcb')
    <svg class="card-brand" width="38" height="24" viewBox="0 0 38 24" aria-hidden="true" focusable="false" style="vertical-align:-5px;margin-inline-end:4px">
        <rect width="38" height="24" rx="4" fill="#0B4EA2"/>
        <rect x="13" width="12" height="24" fill="#009B4D"/>
        <rect x="25" width="13" height="24" fill="#E31E24"/>
        <text x="19" y="15.5" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="8" font-weight="800" fill="#FFFFFF" letter-spacing="1">JCB</text>
    </svg>
@elseif($b === 'unionpay')
    <svg class="card-brand" width="38" height="24" viewBox="0 0 38 24" aria-hidden="true" focusable="false" style="vertical-align:-5px;margin-inline-end:4px">
        <rect width="38" height="24" rx="4" fill="#FFFFFF"/>
        <path d="M-2 15 8 -2h7L5 15Z" fill="#DE2833"/>
        <path d="M4 26 14 9h7L11 26Z" fill="#004B8D"/>
        <path d="M10 26 20 9h7L17 26Z" fill="#009A44"/>
        <path d="M16 26 26 9h7L23 26Z" fill="#004B8D" fill-opacity="0.55"/>
    </svg>
@else
    <svg class="card-brand" width="38" height="24" viewBox="0 0 38 24" aria-hidden="true" focusable="false" style="vertical-align:-5px;margin-inline-end:4px">
        <rect x="1.5" y="4" width="35" height="16" rx="3" fill="none" stroke="#9AA4B8" stroke-width="1.6"/>
        <path d="M1.5 9.5h35" stroke="#9AA4B8" stroke-width="1.6"/>
        <path d="M5 15h7" stroke="#9AA4B8" stroke-width="1.6" stroke-linecap="round"/>
    </svg>
@endif
