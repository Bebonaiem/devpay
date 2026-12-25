<?php

namespace App\Services\Invoice;

use App\Models\Invoice;
use App\Support\Locales;
use ArPHP\I18N\Arabic;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Single source for invoice PDF bytes: used by the customer download
 * endpoint and as the attachment on invoice emails, so both always
 * render identical documents.
 */
class InvoicePdfService
{
    public function filename(Invoice $invoice): string
    {
        return "invoice-{$invoice->displayNumber()}.pdf";
    }

    /** Render the invoice PDF and return its raw bytes. */
    public function render(Invoice $invoice): string
    {
        $invoice->loadMissing('user', 'order.items.product', 'service.product', 'payments');

        $html = view('invoices.pdf', compact('invoice'))->render();

        // DomPDF does not shape Arabic (letters render reversed and
        // disconnected). For RTL locales, pre-shape Arabic runs into
        // presentation forms in visual order with ArPHP, then render
        // the (already visual) HTML left-to-right.
        if (Locales::isRtl(app()->getLocale())) {
            $arabic = new Arabic;
            $html = preg_replace_callback(
                '/((?:[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{08A0}-\x{08FF}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]+)(?:\s+(?1))*)/u',
                fn ($matches) => $arabic->utf8Glyphs($matches[0], 50, hindo: false),
                $html
            ) ?? $html;
        }

        return Pdf::loadHTML($html)->output();
    }
}
