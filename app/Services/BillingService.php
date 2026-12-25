<?php

namespace App\Services;

use App\Events\InvoicePaid;
use App\Models\Coupon;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Referral;
use App\Models\Service;
use App\Models\ServiceConfig;
use App\Models\Setting;
use App\Models\TaxRule;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Invoice\CreateInvoiceSnapshotService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Pricing, orders, invoices and payment fulfillment.
 *
 * Prices are defined in the base currency (config/devliopay.php), but
 * every invoice is FROZEN in its own currency at creation time: amounts
 * are converted at the current rate, stored on the invoice in that
 * currency, and the base amounts + rate are kept in meta['fx'] for
 * audit/reporting. From then on the invoice, the wallet debit, the
 * gateway charge and the PDF all speak the invoice currency only.
 */
class BillingService
{
    public function __construct(
        protected WalletService $wallet,
        protected ProvisioningService $provisioning,
        protected NotificationService $notifications,
        protected OutgoingWebhookService $webhooks,
    ) {}

    public static function cycleDays(string $cycle): int
    {
        return (int) (config('devliopay.cycles.'.$cycle) ?? 30);
    }

    /**
     * Convert base-denominated amounts into $code at today's rate and
     * freeze them for an invoice. An unknown code (or the base itself)
     * yields identity amounts in the base currency, so callers can
     * always trust the returned 'currency'. The rate lookup honors
     * deactivated currency rows: an existing service keeps billing in
     * its currency at that row's rate.
     *
     * @param  array{subtotal: float, setup_fee: float, discount: float, tax: float}  $baseAmounts
     * @return array{subtotal: float, setup_fee: float, discount: float, tax: float, total: float, currency: string, fx: array{rate: float, base_currency: string, base: array<string, float>}}
     */
    protected function freezeAmounts(array $baseAmounts, string $code): array
    {
        $code = strtoupper(trim($code));
        $baseCode = Currency::baseCode();
        $rate = Currency::rateFor($code);

        if (($code === '' || $code === $baseCode || $rate === null || $rate <= 0)) {
            $code = $baseCode;
            $rate = 1.0;
        }

        $exp = Currency::exponent($code);
        $convert = fn (float $v) => round($v * $rate, $exp);

        $base = [
            'subtotal' => round((float) $baseAmounts['subtotal'], 2),
            'setup_fee' => round((float) $baseAmounts['setup_fee'], 2),
            'discount' => round((float) $baseAmounts['discount'], 2),
            'tax' => round((float) $baseAmounts['tax'], 2),
        ];

        $frozen = [
            'subtotal' => $convert($base['subtotal']),
            'setup_fee' => $convert($base['setup_fee']),
            'discount' => $convert($base['discount']),
            'tax' => $convert($base['tax']),
        ];
        $frozen['total'] = round(max(0.0, $frozen['subtotal'] + $frozen['setup_fee'] - $frozen['discount'] + $frozen['tax']), $exp);
        $frozen['currency'] = $code;
        $frozen['fx'] = [
            'rate' => $rate,
            'base_currency' => $baseCode,
            'base' => $base + ['total' => round($base['subtotal'] + $base['setup_fee'] - $base['discount'] + $base['tax'], 2)],
        ];

        return $frozen;
    }

    /** Currency for a NEW customer invoice: an active explicit code, else the resolved display code. */
    protected function newInvoiceCurrency(string $code = ''): string
    {
        $code = strtoupper(trim($code));

        if ($code !== '' && $code !== Currency::baseCode() && ! Currency::cachedActive()->has($code)) {
            $code = '';
        }

        return $code !== '' ? $code : Currency::resolveDisplayCode();
    }

    /** Currency an existing service keeps billing in. */
    protected function serviceCurrency(Service $service): string
    {
        $code = strtoupper(trim((string) ($service->currency ?? '')));

        return $code !== '' ? $code : Currency::baseCode();
    }

    public static function cycleLabel(string $cycle, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return (string) (config("devliopay.cycle_labels.{$cycle}.{$locale}") ?? $cycle);
    }

    /**
     * Price the chosen config options of one product.
     *
     * @param  array<int, array{option_id: int, value: mixed}>  $options
     * @return array{price: float, setup: float, details: array<int, array{option_id: int, label: string, value: string, price: float, setup: float}>}
     */
    public function priceOptions(Product $product, array $options, bool $includeSetupFee = true): array
    {
        $price = 0;
        $setup = 0;
        $details = [];

        $available = $product->configOptions->keyBy('id');

        foreach ($options as $chosen) {
            $option = $available->get((int) ($chosen['option_id'] ?? 0));

            abort_if(! $option, 422, 'Invalid option for product.');

            $raw = $chosen['value'] ?? null;
            $blank = $raw === null || $raw === '' || $raw === false;

            // Blank choice on an optional option = not chosen.
            if ($blank && ! $option->required) {
                continue;
            }

            $priced = $option->priceFor($raw);
            $price += $priced['price'];

            if ($includeSetupFee) {
                $setup += $priced['setup'];
            }

            $details[] = [
                'option_id' => $option->id,
                'label' => $option->name() ?? ('#'.$option->id),
                'value' => $priced['label'],
                'price' => $priced['price'],
                'setup' => $includeSetupFee ? $priced['setup'] : 0,
            ];
        }

        // Required options must all be present with a real choice.
        $byOption = collect($options)->keyBy(fn ($o) => (int) ($o['option_id'] ?? 0));

        foreach ($product->configOptions as $option) {
            $chosen = $byOption->get($option->id);
            $raw = $chosen['value'] ?? null;
            $blank = $raw === null || $raw === '' || $raw === false;

            if ($option->required && $blank) {
                abort(422, __(':name is required.', ['name' => $option->name() ?? 'Option']));
            }
        }

        return ['price' => round($price, 2), 'setup' => round($setup, 2), 'details' => $details];
    }

    /**
     * @param  array<int, array{product_id: int, cycle: string, meta?: array, options?: array}>  $lines
     * @return array{subtotal: float, setup_fee: float, discount: float, tax: float, total: float, coupon: ?Coupon}
     */
    public function quote(array $lines, ?string $couponCode = null, ?string $country = null, bool $includeSetupFee = true): array
    {
        $priced = [];
        $subtotal = 0;
        $setupFee = 0;

        $ids = collect($lines)->pluck('product_id')->unique()->values()->all();
        $products = Product::with(['prices', 'configOptions'])->whereIn('id', $ids)->get()->keyBy('id');

        foreach ($lines as $line) {
            $product = $products->get($line['product_id']);

            abort_if(! $product, 404, 'Product not found.');
            $price = $product->priceFor($line['cycle']);

            abort_if(! $price, 422, 'Invalid billing cycle for product.');
            abort_unless($product->active, 422, 'Product is not available.');

            $linePrice = (float) $price->price;
            $lineSetup = $includeSetupFee ? (float) $product->setup_fee : 0;

            $opts = $this->priceOptions($product, $line['options'] ?? [], $includeSetupFee);
            $linePrice += $opts['price'];
            $lineSetup += $opts['setup'];

            $subtotal += $linePrice;
            $priced[] = ['product_id' => $product->id, 'price' => $linePrice];

            if ($includeSetupFee) {
                $setupFee += $lineSetup;
            }
        }

        $coupon = null;
        $discount = 0;

        if ($couponCode) {
            $coupon = Coupon::query()->where('code', $couponCode)->first();

            if ($coupon && $coupon->isUsable()) {
                $discount = $coupon->discountFor($priced, $subtotal);
            } else {
                $coupon = null;
            }
        }

        $tax = 0;

        if ($country) {
            $rule = TaxRule::query()->where('country', strtoupper($country))->where('active', true)->first();

            if ($rule) {
                $tax = round(($subtotal + $setupFee - $discount) * ((float) $rule->rate / 100), 2);
            }
        }

        return [
            'subtotal' => round($subtotal, 2),
            'setup_fee' => round($setupFee, 2),
            'discount' => round($discount, 2),
            'tax' => $tax,
            'total' => round($subtotal + $setupFee - $discount + $tax, 2),
            'coupon' => $coupon,
        ];
    }

    /**
     * The quote is computed in base currency, then frozen into the
     * invoice currency (explicit $currency when active, otherwise the
     * visitor's resolved display currency) at today's rate. Order and
     * invoice amounts are stored in that currency from the start.
     *
     * @param  array<int, array{product_id: int, cycle: string, meta?: array}>  $lines
     */
    public function createOrder(User $user, array $lines, ?string $couponCode = null, string $currency = ''): Order
    {
        $currency = $this->newInvoiceCurrency($currency);

        $quote = $this->quote($lines, $couponCode, $user->country);
        $frozen = $this->freezeAmounts($quote, $currency);
        $currency = $frozen['currency'];

        if ($quote['coupon'] && $quote['coupon']->hasExceededMaxUsesPerUser($user->id)) {
            abort(422, 'This coupon has reached its usage limit for your account.');
        }

        return DB::transaction(function () use ($user, $lines, $quote, $frozen, $currency) {
            $order = Order::query()->create([
                'user_id' => $user->id,
                'status' => Order::STATUS_PENDING,
                'subtotal' => $frozen['subtotal'],
                'setup_fee' => $frozen['setup_fee'],
                'discount' => $frozen['discount'],
                'tax' => $frozen['tax'],
                'total' => $frozen['total'],
                'currency' => $currency,
                'coupon_id' => $quote['coupon']?->id,
            ]);

            $ids = collect($lines)->pluck('product_id')->unique()->values()->all();
            $products = Product::with(['prices', 'configOptions'])->whereIn('id', $ids)->get()->keyBy('id');

            foreach (collect($lines)->groupBy('product_id') as $pid => $group) {
                $tracked = $products->get($pid);

                if ($tracked && $tracked->stock !== null && $tracked->stock < $group->count()) {
                    abort(422, __('Not enough stock for :product.', ['product' => $tracked->name()]));
                }
            }

            foreach ($lines as $line) {
                $product = $products->get($line['product_id']);
                abort_if(! $product, 404, 'Product not found.');
                $basePrice = $product->priceFor($line['cycle'] ?? '');
                abort_if(! $basePrice, 422, 'Invalid billing cycle for product.');
                $opts = $this->priceOptions($product, $line['options'] ?? [], true);

                $itemExp = Currency::exponent($currency);
                $itemRate = $frozen['fx']['rate'];

                OrderItem::query()->create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'cycle' => $line['cycle'],
                    'price' => round(((float) $basePrice->price + $opts['price']) * $itemRate, $itemExp),
                    'setup_fee' => round(((float) $product->setup_fee + $opts['setup']) * $itemRate, $itemExp),
                    'meta' => array_merge($line['meta'] ?? [], $opts['details'] ? ['options' => $opts['details']] : []),
                ]);
            }

            $this->createInvoice($user, [
                'order_id' => $order->id,
                'type' => Invoice::TYPE_ORDER,
                'subtotal' => $frozen['subtotal'],
                'setup_fee' => $frozen['setup_fee'],
                'discount' => $frozen['discount'],
                'tax' => $frozen['tax'],
                'total' => $frozen['total'],
                'currency' => $currency,
                'coupon_id' => $order->coupon_id,
                'due_date' => now()->addDay(),
                'meta' => ['fx' => $frozen['fx']],
            ]);

            return $order;
        });
    }

    /** @param array<string, mixed> $attrs */
    public function createInvoice(User $user, array $attrs): Invoice
    {
        // Retry on a duplicate number (concurrent requests in the same second).
        for ($attempt = 0; $attempt < 5; $attempt++) {
            try {
                $invoice = Invoice::query()->create(array_merge([
                    'user_id' => $user->id,
                    'status' => Invoice::STATUS_PENDING,
                    'currency' => config('devliopay.base_currency'),
                    'number' => $attrs['number'] ?? Invoice::nextNumber(),
                ], $attrs));

                break;
            } catch (UniqueConstraintViolationException) {
                unset($attrs['number']);

                if ($attempt === 4) {
                    throw new \RuntimeException('Could not generate a unique invoice number.');
                }
            }
        }

        $payload = [
            'invoice_id' => $invoice->id,
            'type' => $invoice->type,
            'total' => (float) $invoice->total,
            'currency' => $invoice->currency,
        ];

        if (DB::transactionLevel() > 0) {
            DB::afterCommit(fn () => $this->webhooks->dispatch('invoice.created', $payload, $invoice->user_id));
        } else {
            $this->webhooks->dispatch('invoice.created', $payload, $invoice->user_id);
        }

        // Customer-facing "invoice ready" email. Sent immediately
        // rather than afterCommit: the email is self-contained (links
        // only, no PDF render), so it is safe inside the caller's
        // transaction, and failures are swallowed by NotificationService.
        $this->notifications->send('invoice.created', $invoice->user, ['invoice' => $invoice]);

        return $invoice;
    }

    public function createRenewalInvoice(Service $service): Invoice
    {
        $service->loadMissing('product.prices', 'user', 'coupon', 'serviceConfigs');

        $quote = $this->quote(
            [['product_id' => $service->product_id, 'cycle' => $service->cycle]],
            null,
            $service->user->country,
            false
        );

        $subtotal = $quote['subtotal'] + (float) $service->serviceConfigs->sum('price');

        $discount = 0;
        $couponId = null;
        $coupon = $service->coupon;

        if ($coupon && $coupon->recurring && $coupon->isUsable() && ! $coupon->hasExceededMaxUsesPerUser($service->user_id)) {
            $discount = $coupon->discountFor(
                [['product_id' => $service->product_id, 'price' => $subtotal]],
                $subtotal
            );
            $couponId = $coupon->id;
        }

        $tax = 0;

        if ($service->user->country) {
            $rule = TaxRule::query()->where('country', strtoupper($service->user->country))->where('active', true)->first();

            if ($rule) {
                $tax = round(($subtotal - $discount) * ((float) $rule->rate / 100), 2);
            }
        }

        $frozen = $this->freezeAmounts([
            'subtotal' => $subtotal,
            'setup_fee' => 0,
            'discount' => $discount,
            'tax' => $tax,
        ], $this->serviceCurrency($service));

        // Serialize renewal creation per service so concurrent cron runs
        // cannot both pass the "no open renewal" check and double-invoice.
        return DB::transaction(function () use ($service, $frozen, $couponId) {
            Service::query()->whereKey($service->id)->lockForUpdate()->first();

            $existing = Invoice::query()
                ->where('service_id', $service->id)
                ->where('type', Invoice::TYPE_RENEWAL)
                ->whereIn('status', [Invoice::STATUS_PENDING, Invoice::STATUS_OVERDUE])
                ->first();

            if ($existing) {
                return $existing;
            }

            return $this->createInvoice($service->user, [
                'service_id' => $service->id,
                'type' => Invoice::TYPE_RENEWAL,
                'subtotal' => $frozen['subtotal'],
                'setup_fee' => $frozen['setup_fee'],
                'discount' => $frozen['discount'],
                'tax' => $frozen['tax'],
                'total' => $frozen['total'],
                'currency' => $frozen['currency'],
                'coupon_id' => $couponId,
                'due_date' => $service->expires_at,
                'meta' => ['fx' => $frozen['fx']],
            ]);
        });
    }

    /**
     * Upgrade a service to another product: customer pays the prorated difference.
     */
    public function createUpgradeInvoice(Service $service, Product $newProduct): Invoice
    {
        $service->loadMissing('user', 'product.prices');
        $newProduct->loadMissing('prices');

        $oldPriceModel = $service->product?->priceFor($service->cycle);
        $newPriceModel = $newProduct->priceFor($service->cycle);
        abort_if(! $oldPriceModel, 422, 'Current plan pricing is no longer available.');
        abort_if(! $newPriceModel, 422, 'Invalid billing cycle for the new plan.');

        $oldPrice = (float) $oldPriceModel->price;
        $newPrice = (float) $newPriceModel->price;

        abort_if(! $newPrice || $newPrice === $oldPrice, 422, 'New plan must differ from the current one.');

        $daysTotal = self::cycleDays($service->cycle);
        $daysLeft = max(0, (int) now()->diffInDays($service->expires_at, false));
        // Cap at one cycle: with prepaid renewals the remaining period
        // can exceed a single cycle, but an upgrade charge is still
        // just the prorated difference for the current cycle.
        $ratio = $daysTotal > 0 ? min(1.0, $daysLeft / $daysTotal) : 1;

        // Downgrades are free and apply immediately (no credit for the
        // unused remainder, matching Paymenter's plan-change flow).
        $diff = $newPrice < $oldPrice ? 0.0 : round(($newPrice - $oldPrice) * $ratio, 2);

        $frozen = $this->freezeAmounts([
            'subtotal' => $diff,
            'setup_fee' => 0,
            'discount' => 0,
            'tax' => 0,
        ], $this->serviceCurrency($service));

        $invoice = $this->createInvoice($service->user, [
            'service_id' => $service->id,
            'type' => Invoice::TYPE_UPGRADE,
            'subtotal' => $frozen['subtotal'],
            'setup_fee' => 0,
            'discount' => 0,
            'tax' => 0,
            'total' => $frozen['total'],
            'currency' => $frozen['currency'],
            'due_date' => now()->addDay(),
            'meta' => ['upgrade_to_product_id' => $newProduct->id, 'fx' => $frozen['fx']],
        ]);

        return $invoice->fresh();
    }

    /**
     * Top-up invoice denominated in $currency (default: the visitor's
     * resolved display currency). $amount is already in that currency —
     * the credit lands 1:1 in the matching wallet balance.
     */
    public function createWalletTopupInvoice(User $user, float $amount, string $currency = ''): Invoice
    {
        abort_if($amount <= 0, 422, 'Invalid top-up amount.');

        $code = $this->newInvoiceCurrency($currency);
        $exp = Currency::exponent($code);
        $amount = round($amount, $exp);
        $rate = Currency::rateFor($code) ?? 1.0;

        $baseAmount = round($rate > 0 ? $amount / $rate : $amount, 2);

        return $this->createInvoice($user, [
            'type' => Invoice::TYPE_WALLET,
            'subtotal' => $amount,
            'setup_fee' => 0,
            'discount' => 0,
            'tax' => 0,
            'total' => $amount,
            'currency' => $code,
            'due_date' => now()->addDay(),
            'meta' => ['fx' => [
                'rate' => $rate,
                'base_currency' => Currency::baseCode(),
                'base' => ['subtotal' => $baseAmount, 'setup_fee' => 0, 'discount' => 0, 'tax' => 0, 'total' => $baseAmount],
            ]],
        ]);
    }

    /**
     * Pay an invoice from wallet balance. Returns true on success.
     */
    public function payWithWallet(User $user, Invoice $invoice): bool
    {
        if (! $invoice->isPayable() || $invoice->user_id !== $user->id) {
            return false;
        }

        $paid = DB::transaction(function () use ($user, $invoice) {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->first();

            if (! $locked || ! $locked->isPayable() || $locked->user_id !== $user->id) {
                return false;
            }

            $freshUser = $user->fresh();
            $total = (float) $locked->total;

            if ($total > 0 && $this->wallet->balance($freshUser, (string) $locked->currency) < $total) {
                return false;
            }

            if ($total > 0) {
                $this->wallet->debit($freshUser, $total, WalletTransaction::REASON_PURCHASE, $locked, (string) $locked->currency);
            }

            return $locked;
        });

        if (! $paid instanceof Invoice) {
            return false;
        }

        $this->markInvoicePaid($paid, 'wallet', 'wallet-'.Str::random(10), []);

        return true;
    }

    /**
     * Apply whatever wallet balance the user has to an open invoice:
     * debits the wallet, records a wallet Payment, and reduces the
     * invoice total by the credited amount. Used by checkout and by
     * invoice "pay" so partial wallet payments behave identically.
     */
    public function applyPartialWallet(User $user, Invoice $invoice): Invoice
    {
        return DB::transaction(function () use ($user, $invoice) {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->user_id === $user->id && $locked->isPayable(), 403);

            $freshUser = $user->fresh();
            $credit = min($this->wallet->balance($freshUser, (string) $locked->currency), (float) $locked->total);

            if ($credit <= 0) {
                return $locked;
            }

            $this->wallet->debit($freshUser, $credit, WalletTransaction::REASON_PURCHASE, $locked, (string) $locked->currency);

            Payment::query()->create([
                'invoice_id' => $locked->id,
                'gateway' => 'wallet',
                'txn_id' => 'wallet-partial-'.Str::random(10),
                'amount' => $credit,
                'currency' => $locked->currency,
                'status' => 'succeeded',
                'raw' => ['partial' => true],
            ]);

            $exp = Currency::exponent((string) $locked->currency);
            $meta = $locked->meta ?? [];
            $meta['wallet_paid'] = round((float) ($meta['wallet_paid'] ?? 0) + $credit, $exp);

            $locked->update([
                'total' => round((float) $locked->total - $credit, $exp),
                'meta' => $meta,
            ]);

            return $locked->fresh();
        });
    }

    /**
     * Mark an invoice paid and run fulfillment exactly once (idempotent).
     * The state change holds a short row lock; slow provisioning and
     * notifications run after commit so the lock is never held over HTTP.
     */
    public function markInvoicePaid(Invoice $invoice, string $gateway, ?string $txnId, mixed $raw = []): Invoice
    {
        $paid = DB::transaction(function () use ($invoice, $gateway, $txnId, $raw) {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isPayable()) {
                return ['invoice' => $locked, 'fresh' => false];
            }

            // Idempotency: same gateway txn already recorded (webhook retry + success page race).
            if ($txnId && Payment::query()->where('txn_id', $txnId)->where('status', 'succeeded')->exists()) {
                return ['invoice' => $locked, 'fresh' => false];
            }

            // Freeze an invoice snapshot (Paymenter-style): customer + totals at
            // payment time, so later name/tax changes never rewrite history.
            $locked->loadMissing('user');
            $snapshot = [
                'user' => [
                    'name' => $locked->user->name ?? null,
                    'email' => $locked->user->email ?? null,
                    'country' => $locked->user->country ?? null,
                ],
                'totals' => [
                    'subtotal' => (float) $locked->subtotal,
                    'setup_fee' => (float) $locked->setup_fee,
                    'discount' => (float) $locked->discount,
                    'tax' => (float) $locked->tax,
                    'wallet_credit' => (float) ($locked->meta['wallet_paid'] ?? 0),
                    'total' => (float) $locked->total,
                    'currency' => $locked->currency,
                ],
                'paid_at' => now()->toIso8601String(),
                'gateway' => $gateway,
            ];

            $locked->update([
                'status' => Invoice::STATUS_PAID,
                'paid_at' => now(),
                'gateway' => $gateway,
                'gateway_ref' => $txnId,
                'meta' => array_merge($locked->meta ?? [], ['snapshot' => $snapshot]),
            ]);

            try {
                Payment::query()->create([
                    'invoice_id' => $locked->id,
                    'gateway' => $gateway,
                    'txn_id' => $txnId,
                    'amount' => $locked->total,
                    'currency' => $locked->currency,
                    'status' => 'succeeded',
                    'raw' => is_array($raw) ? $raw : ['raw' => (string) $raw],
                ]);
            } catch (UniqueConstraintViolationException) {
                // Lost a race with a concurrent webhook/success-page call.
                return ['invoice' => $locked->fresh(), 'fresh' => false];
            }

            if ($locked->coupon_id && $locked->type !== Invoice::TYPE_RENEWAL) {
                Coupon::query()->whereKey($locked->coupon_id)
                    ->where(fn ($q) => $q->whereNull('max_uses')->orWhereColumn('used', '<', 'max_uses'))
                    ->increment('used');
            }

            return ['invoice' => $locked, 'fresh' => true];
        });

        /** @var Invoice $locked */
        $locked = $paid['invoice'];

        if (! $paid['fresh']) {
            return $locked->fresh() ?? $locked;
        }

        $locked->loadMissing('order.items.product', 'service', 'user');

        try {
            app(CreateInvoiceSnapshotService::class)->handle($locked);
        } catch (\Throwable $e) {
            Log::error('Invoice snapshot creation failed', ['invoice' => $locked->id, 'error' => $e->getMessage()]);
        }

        try {
            match ($locked->type) {
                Invoice::TYPE_ORDER => $this->fulfillOrder($locked),
                Invoice::TYPE_RENEWAL => $this->fulfillRenewal($locked),
                Invoice::TYPE_UPGRADE => $this->fulfillUpgrade($locked),
                Invoice::TYPE_WALLET => $this->fulfillWalletTopup($locked),
                default => null,
            };
        } catch (\Throwable $e) {
            // The invoice is paid; never lose the payment because a downstream
            // step failed. billing:retry-provisioning re-runs fulfillment
            // (each fulfill* is idempotent) until it succeeds.
            Log::error('Invoice fulfillment failed (retry via billing:retry-provisioning)', [
                'invoice' => $locked->id,
                'type' => $locked->type,
                'error' => $e->getMessage(),
            ]);
        }

        try {
            $this->creditReferral($locked);
        } catch (\Throwable $e) {
            Log::error('Referral credit failed', ['invoice' => $locked->id, 'error' => $e->getMessage()]);
        }
        $this->notifications->send('invoice.paid', $locked->user, ['invoice' => $locked]);
        event(new InvoicePaid($locked));
        $this->webhooks->dispatch('invoice.paid', [
            'invoice_id' => $locked->id,
            'type' => $locked->type,
            'total' => (float) $locked->total,
            'currency' => $locked->currency,
            'gateway' => $gateway,
        ], $locked->user_id);

        return $locked->fresh();
    }

    protected function fulfillOrder(Invoice $invoice): void
    {
        $order = $invoice->order;

        if (! $order) {
            return;
        }

        $order->update(['status' => Order::STATUS_PAID]);

        // Customer-supplied meta must never override the product's panel
        // settings (nest/egg/memory/...): strip provisioning-sensitive keys.
        $sensitive = ['nest_id', 'egg_id', 'node_id', 'allocation_id', 'location_ids', 'memory', 'swap', 'disk', 'cpu', 'io', 'cpu_pinning', 'databases', 'backups', 'allocations', 'port_array', 'port_range', 'dedicated_ip', 'skip_scripts', 'start_on_completion', 'oom_killer', 'docker_image', 'startup', 'environment', 'limits', 'feature_limits'];

        $shouldNotify = false;

        foreach ($order->items as $item) {
            // Idempotent per item so a retry only creates what is missing.
            $service = Service::query()->where('order_item_id', $item->id)->first();
            $newlyCreated = false;

            if (! $service) {
                $safeMeta = array_diff_key($item->meta ?? [], array_flip($sensitive));
                $service = Service::query()->create([
                    'user_id' => $order->user_id,
                    'product_id' => $item->product_id,
                    'order_item_id' => $item->id,
                    'coupon_id' => $order->coupon?->recurring ? $order->coupon_id : null,
                    'cycle' => $item->cycle,
                    'currency' => $invoice->currency,
                    'status' => Service::STATUS_PENDING,
                    'server_type' => $item->product->server_type,
                    'server_instance_id' => $item->product->server_instance_id,
                    'properties' => array_merge(
                        $item->product->settings ?? [],
                        $safeMeta
                    ),
                    'expires_at' => now()->addDays(self::cycleDays($item->cycle)),
                ]);
                $newlyCreated = true;

                if ($item->product->stock !== null) {
                    $decremented = $item->product->newQuery()
                        ->whereKey($item->product->id)
                        ->where('stock', '>', 0)
                        ->decrement('stock');

                    if ($decremented === 1) {
                        $item->product->refresh();

                        if ((int) $item->product->stock === 0) {
                            $this->notifyProductOutOfStock($item->product);
                        }
                    }
                }
            }

            if ($newlyCreated) {
                foreach ($item->meta['options'] ?? [] as $opt) {
                    ServiceConfig::query()->create([
                        'service_id' => $service->id,
                        'config_option_id' => $opt['option_id'],
                        'label' => $opt['label'],
                        'value' => $opt['value'],
                        'price' => $opt['price'],
                        'setup_fee' => $opt['setup'] ?? 0,
                    ]);
                }
            }

            if ($newlyCreated) {
                $this->provisioning->createServer($service);
                $shouldNotify = true;
            }
        }

        if ($shouldNotify) {
            $this->notifications->send('order.provisioned', $invoice->user, ['order' => $order]);
        }
    }

    /** Alert admins (mail/chat + outgoing webhook) when a sale takes a tracked product to zero stock. */
    protected function notifyProductOutOfStock(Product $product): void
    {
        $this->notifications->sendToAdmins('product.out_of_stock', ['product' => $product]);

        $this->webhooks->dispatch('product.out_of_stock', [
            'product_id' => $product->id,
            'product_slug' => $product->slug,
            'product_name' => $product->name(),
        ]);
    }

    protected function fulfillRenewal(Invoice $invoice): void
    {
        $service = $invoice->service;

        if (! $service) {
            return;
        }

        // Extend expiry exactly once (marker protects retries from
        // double-extending), then unsuspend. If unsuspend fails, keep the
        // service suspended with a fresh suspended_at so the grace clock
        // restarts and billing:retry-provisioning can retry the unsuspend.
        if (empty($invoice->meta['renewal_applied_at'])) {
            $base = $service->expires_at && $service->expires_at->isFuture()
                ? $service->expires_at
                : now();

            $service->update([
                'expires_at' => $base->copy()->addDays(self::cycleDays($service->cycle)),
            ]);

            $invoice->update([
                'meta' => array_merge($invoice->meta ?? [], ['renewal_applied_at' => now()->toIso8601String()]),
            ]);
        }

        if ($service->fresh()->status === Service::STATUS_SUSPENDED) {
            $ok = $this->provisioning->unsuspendServer($service->fresh());

            if (! $ok) {
                $service->fresh()->update(['suspended_at' => now()]);
                Log::warning('Renewal paid but unsuspend failed; will retry', ['invoice' => $invoice->id, 'service' => $service->id]);
            }
        }
    }

    protected function fulfillWalletTopup(Invoice $invoice): void
    {
        // Idempotent: a retry must not credit the same top-up twice.
        $alreadyCredited = WalletTransaction::query()
            ->where('reason', WalletTransaction::REASON_TOPUP)
            ->where('ref_type', $invoice->getMorphClass())
            ->where('ref_id', $invoice->id)
            ->exists();

        if ($alreadyCredited) {
            return;
        }

        $this->wallet->credit(
            $invoice->user, (float) $invoice->total, WalletTransaction::REASON_TOPUP, $invoice, (string) $invoice->currency
        );

        $this->notifications->send('wallet.credited', $invoice->user, [
            'amount' => $invoice->total.' '.$invoice->currency,
            'balance' => $this->wallet->balance($invoice->user->fresh(), (string) $invoice->currency).' '.$invoice->currency,
        ]);
    }

    protected function fulfillUpgrade(Invoice $invoice): void
    {
        if (! empty($invoice->meta['upgrade_applied_at'])) {
            return;
        }

        $service = $invoice->service;
        $targetId = $invoice->meta['upgrade_to_product_id'] ?? null;

        if (! $service || ! $targetId || (int) $service->product_id === (int) $targetId) {
            return;
        }

        $product = Product::with('prices')->find($targetId);

        if ($product && $this->provisioning->upgradeServer($service, $product)) {
            $invoice->update([
                'meta' => array_merge($invoice->meta ?? [], ['upgrade_applied_at' => now()->toIso8601String()]),
            ]);
        }
    }

    /**
     * Attempt saved-card charges for due renewal invoices.
     * Runs from the daily renewals command. Best-effort per invoice.
     *
     * @return array{charged: int, failed: int}
     */
    public function attemptAutoRenewals(): array
    {
        $result = ['charged' => 0, 'failed' => 0];

        $gateway = app(GatewayManager::class)->find('stripe', requireEnabled: true);

        if (! $gateway || ! $gateway->supportsBillingAgreements()) {
            return $result;
        }

        Invoice::query()->with('user')
            ->whereHas('service', fn ($q) => $q->where('auto_renew', true))
            ->where('type', Invoice::TYPE_RENEWAL)
            ->whereIn('status', [Invoice::STATUS_PENDING, Invoice::STATUS_OVERDUE])
            ->where('due_date', '<=', now())
            ->chunkById(200, function ($batch) use ($gateway, &$result) {
                foreach ($batch as $invoice) {
                    $user = $invoice->user;

                    $hasCard = $user && ($user->defaultSavedPaymentMethod() || $user->stripe_pm_id);

                    if (! $user || ! $user->stripe_customer_id || ! $hasCard) {
                        continue;
                    }

                    try {
                        $driver = $gateway;

                        if ($invoice->gateway_instance_id) {
                            $candidate = app(GatewayManager::class)->findByInstanceId((int) $invoice->gateway_instance_id, true);

                            if ($candidate && $candidate->slug() === 'stripe') {
                                $driver = $candidate;
                            }
                        }

                        if ($driver->charge($invoice, $user)) {
                            $result['charged']++;
                        } else {
                            $result['failed']++;
                        }
                    } catch (\Throwable) {
                        $result['failed']++;
                    }
                }
            });

        return $result;
    }

    /**
     * Reverse a paid invoice after the gateway confirmed the refund:
     * invoice + payment status, coupon counter, referral reward and
     * wallet top-up clawback (DB, one transaction), then stop the
     * affected service(s) on the panel. Idempotent.
     */
    public function applyRefund(Invoice $invoice): void
    {
        if ($invoice->status === Invoice::STATUS_REFUNDED) {
            return;
        }

        $invoice->loadMissing('order.items', 'service', 'user');

        $serviceIds = [];
        if ($invoice->type === Invoice::TYPE_ORDER && $invoice->order) {
            $serviceIds = Service::query()
                ->whereIn('order_item_id', $invoice->order->items->pluck('id'))
                ->pluck('id')->all();
        } elseif ($invoice->service_id) {
            $serviceIds = [$invoice->service_id];
        }

        $applied = DB::transaction(function () use ($invoice) {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== Invoice::STATUS_PAID) {
                return false;
            }

            $locked->update([
                'status' => Invoice::STATUS_REFUNDED,
                'meta' => array_merge($locked->meta ?? [], ['refunded_at' => now()->toIso8601String()]),
            ]);

            $locked->payments()
                ->where('status', 'succeeded')
                ->whereIn('gateway', array_filter([$locked->gateway, 'wallet']))
                ->update(['status' => 'refunded']);

            $walletPaid = (float) ($locked->meta['wallet_paid'] ?? 0);
            if ($walletPaid > 0 && $locked->user && $locked->gateway !== 'wallet') {
                $this->wallet->credit($locked->user, $walletPaid, WalletTransaction::REASON_REFUND, $locked, (string) $locked->currency);
            }

            if ($locked->coupon_id && $locked->type !== Invoice::TYPE_RENEWAL) {
                Coupon::query()->whereKey($locked->coupon_id)->where('used', '>', 0)->decrement('used');
            }

            if ($locked->type === Invoice::TYPE_WALLET && $locked->user) {
                $clawback = min($this->wallet->balance($locked->user->fresh(), (string) $locked->currency), (float) $locked->total);
                if ($clawback > 0) {
                    $this->wallet->debit($locked->user, round($clawback, Currency::exponent((string) $locked->currency)), WalletTransaction::REASON_REFUND, $locked, (string) $locked->currency);
                }
            }

            if ($locked->type === Invoice::TYPE_ORDER && $locked->user) {
                $earlierPaid = Invoice::query()
                    ->where('user_id', $locked->user_id)
                    ->where('type', Invoice::TYPE_ORDER)
                    ->where('status', Invoice::STATUS_PAID)
                    ->where('id', '!=', $locked->id)
                    ->exists();

                if (! $earlierPaid) {
                    $referral = Referral::query()->where('referred_id', $locked->user_id)->lockForUpdate()->first();

                    if ($referral && $referral->status === 'credited' && $referral->referrer) {
                        $rewardCurrency = strtoupper((string) ($referral->currency ?: Currency::baseCode()));
                        $available = $this->wallet->balance($referral->referrer->fresh(), $rewardCurrency);
                        $expected = (float) $referral->reward;
                        $clawback = min($available, $expected);
                        if ($clawback > 0) {
                            $this->wallet->debit($referral->referrer, round($clawback, Currency::exponent($rewardCurrency)), WalletTransaction::REASON_REFUND, $referral, $rewardCurrency);
                        }
                        if ($clawback < $expected) {
                            Log::warning('Referral clawback capped by balance', [
                                'referral' => $referral->id, 'expected' => $expected, 'clawed_back' => $clawback, 'currency' => $rewardCurrency,
                            ]);
                        }
                        $referral->update(['status' => 'revoked']);
                    }
                }
            }

            return true;
        });

        if (! $applied) {
            return;
        }

        foreach (Service::query()->whereIn('id', $serviceIds)->get() as $service) {
            if (! in_array($service->status, [Service::STATUS_ACTIVE, Service::STATUS_SUSPENDED], true)) {
                continue;
            }

            if ($invoice->type === Invoice::TYPE_ORDER) {
                $this->provisioning->terminateServer($service);
            } else {
                $this->provisioning->suspendServer($service);
            }
        }

        Log::warning('Invoice refund applied locally', ['invoice' => $invoice->id, 'type' => $invoice->type]);
    }

    /**
     * Credit the referrer once, after the referred user's first paid order.
     */
    protected function creditReferral(Invoice $invoice): void
    {
        if ($invoice->type !== Invoice::TYPE_ORDER) {
            return;
        }

        $user = $invoice->user;

        if (! $user->referred_by) {
            return;
        }

        // Lock the referral row so two concurrent first-payments cannot
        // both credit the referrer.
        $credited = DB::transaction(function () use ($invoice, $user) {
            $referral = Referral::query()
                ->where('referred_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (! $referral || $referral->status !== 'pending') {
                return null;
            }

            $alreadyPaid = Invoice::query()
                ->where('user_id', $user->id)
                ->where('type', Invoice::TYPE_ORDER)
                ->where('status', Invoice::STATUS_PAID)
                ->where('id', '!=', $invoice->id)
                ->exists();

            if ($alreadyPaid) {
                return null;
            }

            $percent = (float) Setting::get('referral.percent', (string) config('devliopay.referral_percent', 10));
            $orderValue = (float) $invoice->total + (float) ($invoice->meta['wallet_paid'] ?? 0);
            $reward = round($orderValue * $percent / 100, Currency::exponent((string) $invoice->currency));

            if ($reward <= 0) {
                return null;
            }

            $referral->update(['reward' => $reward, 'currency' => $invoice->currency, 'status' => 'credited', 'credited_at' => now()]);
            $this->wallet->credit($referral->referrer, $reward, WalletTransaction::REASON_REFERRAL, $referral, (string) $invoice->currency);

            return [$referral, $reward];
        });

        if ($credited) {
            [$referral, $reward] = $credited;
            $this->notifications->send('referral.earned', $referral->referrer, [
                'amount' => $reward.' '.$referral->currency,
            ]);
        }
    }

    /**
     * Re-run fulfillment for a paid invoice (admin / scheduled retry).
     * Every fulfill* branch is idempotent, so this is safe to call
     * repeatedly. Returns false when the invoice is not paid.
     */
    public function retryFulfillment(Invoice $invoice): bool
    {
        if ($invoice->status !== Invoice::STATUS_PAID) {
            return false;
        }

        $invoice->loadMissing('order.items.product', 'service', 'user');

        try {
            match ($invoice->type) {
                Invoice::TYPE_ORDER => $this->fulfillOrder($invoice),
                Invoice::TYPE_RENEWAL => $this->fulfillRenewal($invoice),
                Invoice::TYPE_UPGRADE => $this->fulfillUpgrade($invoice),
                Invoice::TYPE_WALLET => $this->fulfillWalletTopup($invoice),
                default => null,
            };
        } catch (\Throwable $e) {
            Log::error('Fulfillment retry failed', ['invoice' => $invoice->id, 'error' => $e->getMessage()]);

            return false;
        }

        return true;
    }

    /**
     * Format an amount ALREADY denominated in $code (invoice, order and
     * wallet amounts) — no conversion, just rounding + the code suffix.
     */
    public static function moneyIn(float $amount, string $code, bool $withCode = true): string
    {
        $code = strtoupper($code);
        $exp = Currency::exponent($code);

        return number_format(round($amount, $exp), $exp).($withCode ? ' '.$code : '');
    }

    /**
     * Dual display for an invoice-currency amount: primary is the exact
     * amount in the invoice currency; 'exact' converts it into the
     * visitor's display currency for reference (same flag when equal).
     *
     * @return array{display: string, exact: string, same: bool}
     */
    public static function dualIn(float $amount, string $code): array
    {
        $code = strtoupper($code);
        $display = Currency::resolveDisplayCode();
        $rate = Currency::rateFor($code);
        $baseAmount = ($rate !== null && $rate > 0) ? $amount / $rate : $amount;

        return [
            'display' => static::moneyIn($amount, $code),
            'exact' => static::money($baseAmount),
            'same' => $code === $display,
        ];
    }

    /**
     * Format a base-currency amount in the visitor's display currency.
     * Used for catalog prices and pre-invoice quotes (defined in base);
     * resolution: session choice → admin default → base.
     */
    public static function money(float $baseAmount, bool $withCode = true): string
    {
        $code = Currency::resolveDisplayCode();
        $amount = Currency::convertFromBase($baseAmount, $code);

        return number_format($amount, Currency::exponent($code)).($withCode ? ' '.$code : '');
    }

    /**
     * Dual display for BASE-denominated amounts (catalog prices, quotes,
     * cross-currency aggregates): the amount in the visitor's display
     * currency (primary) plus the exact base amount (secondary). When
     * both codes match, only one is shown.
     *
     * @return array{display: string, exact: string, same: bool}
     */
    public static function dual(float $baseAmount): array
    {
        $code = Currency::resolveDisplayCode();
        $base = Currency::baseCode();

        return [
            'display' => static::money($baseAmount),
            'exact' => static::exact($baseAmount),
            'same' => $code === $base,
        ];
    }

    /**
     * Exact base amount with code, e.g. "100.00 USD".
     */
    public static function exact(float $baseAmount): string
    {
        $exp = Currency::exponent(Currency::baseCode());

        return number_format(round($baseAmount, $exp), $exp).' '.Currency::baseCode();
    }
}
