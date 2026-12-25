<?php

namespace App\Services\Invoice;

use App\Models\Invoice;
use App\Models\Setting;
use App\Models\TaxRule;
use Illuminate\Support\Facades\Log;

class CreateInvoiceSnapshotService
{
    /**
     * Freeze the billing party + tax rule onto the invoice at payment
     * time (Paymenter-style). The legacy meta['snapshot'] written by
     * BillingService stays as the fallback for older invoices; this
     * row is the durable, first-class copy the PDF prefers.
     */
    public function handle(Invoice $invoice): void
    {
        if (Setting::get('invoice.snapshot_enabled', '1') === '0' || $invoice->snapshotRecord) {
            return;
        }

        try {
            $snapshot = $invoice->snapshot();

            $data = [
                'name' => $snapshot['user']['name'] ?? $invoice->user?->name,
                'properties' => [
                    'user' => $snapshot['user'] ?? [],
                    'company' => [
                        'address' => Setting::get('site.company_address'),
                        'phone' => Setting::get('site.company_phone'),
                        'tax_id' => Setting::get('site.tax_id'),
                    ],
                ],
                'bill_to' => Setting::get('site.company_name', config('app.name', 'Devliopay')),
            ];

            $country = strtoupper((string) ($snapshot['user']['country'] ?? $invoice->user?->country ?? ''));

            if ($country !== '') {
                $rule = TaxRule::query()->where('country', $country)->where('active', true)->first();

                if ($rule) {
                    $data['tax_name'] = $rule->name;
                    $data['tax_rate'] = $rule->rate;
                    $data['tax_country'] = $rule->country;
                }
            }

            $invoice->snapshotRecord()->create($data);
        } catch (\Throwable $e) {
            Log::error('Invoice snapshot creation failed', ['invoice' => $invoice->id, 'error' => $e->getMessage()]);
        }
    }
}
