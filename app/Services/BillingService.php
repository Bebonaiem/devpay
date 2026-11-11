<?php

namespace App\Services;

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
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pricing, orders, invoices and payment fulfillment.
 * All money is stored in the base currency (config/devliopay.php).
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

        if ($options === []) {
            return ['price' => 0, 'setup' => 0, 'details' => []];
        }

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
     * All amounts are quoted in the base currency, so orders and invoices
     * are always stored/charged in base too. The $currency parameter is
     * kept for backwards compatibility and ignored when it isn't base —
     * a display-currency label on base-denominated amounts would mischarge.
     *
     * @param  array<int, array{product_id: int, cycle: string, meta?: array}>  $lines
     */
    public function createOrder(User $user, array $lines, ?string $couponCode = null, string $currency = ''): Order
    {
        $currency = strtoupper(trim($currency));
        $base = Currency::baseCode();

        if ($currency === '' || $currency !== $base) {
            $currency = $base;
        }

        $quote = $this->quote($lines, $couponCode, $user->country);

        if ($quote['coupon'] && $quote['coupon']->hasExceededMaxUsesPerUser($user->id)) {
            abort(422, 'This coupon has reached its usage limit for your account.');
        }

        return DB::transaction(function () use ($user, $lines, $quote, $currency) {
            $order = Order::query()->create([
                'user_id' => $user->id,
                'status' => Order::STATUS_PENDING,
                'subtotal' => $quote['subtotal'],
                'setup_fee' => $quote['setup_fee'],
                'discount' => $quote['discount'],
                'tax' => $quote['tax'],
                'total' => $quote['total'],
                'currency' => $currency,
                'coupon_id' => $quote['coupon']?->id,
            ]);

            $ids = collect($lines)->pluck('product_id')->unique()->values()->all();
            $products = Product::with(['prices', 'configOptions'])->whereIn('id', $ids)->get()->keyBy('id');

            foreach ($lines as $line) {
                $product = $products->get($line['product_id']);
                abort_if(! $product, 404, 'Product not found.');
                $basePrice = $product->priceFor($line['cycle'] ?? '');
                abort_if(! $basePrice, 422, 'Invalid billing cycle for product.');
                $opts = $this->priceOptions($product, $line['options'] ?? [], true);

                OrderItem::query()->create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'cycle' => $line['cycle'],
                    'price' => round((float) $basePrice->price + $opts['price'], 2),
                    'setup_fee' => round((float) $product->setup_fee + $opts['setup'], 2),
                    'meta' => array_merge($line['meta'] ?? [], $opts['details'] ? ['options' => $opts['details']] : []),
                ]);
            }

            $this->createInvoice($user, [
                'order_id' => $order->id,
                'type' => Invoice::TYPE_ORDER,
                'subtotal' => $order->subtotal,
                'setup_fee' => $order->setup_fee,
                'discount' => $order->discount,
                'tax' => $order->tax,
                'total' => $order->total,
                'currency' => $currency,
                'coupon_id' => $order->coupon_id,
                'due_date' => now()->addDay(),
            ]);

            return $order;
        });
    }

    /** @param array<string, mixed> $attrs */
    public function createInvoice(User $user, array $attrs): Invoice
    {
        // Retry once on a duplicate number (concurrent requests in the same second).
        for ($attempt = 0; $attempt < 3; $attempt++) {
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

                if ($attempt === 2) {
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
            DB::afterCommit(fn () => $this->webhooks->dispatch('invoice.created', $payload));
        } else {
            $this->webhooks->dispatch('invoice.created', $payload);
        }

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

        return $this->createInvoice($service->user, [
            'service_id' => $service->id,
            'type' => Invoice::TYPE_RENEWAL,
            'subtotal' => round($subtotal, 2),
            'setup_fee' => 0,
            'discount' => $discount,
            'tax' => $tax,
            'total' => round($subtotal - $discount + $tax, 2),
            'coupon_id' => $couponId,
            'due_date' => $service->expires_at,
        ]);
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

        abort_if(! $newPrice || $newPrice <= $oldPrice, 422, 'New plan must cost more than the current one.');

        $daysTotal = self::cycleDays($service->cycle);
        $daysLeft = max(0, (int) now()->diffInDays($service->expires_at, false));
        $ratio = $daysTotal > 0 ? $daysLeft / $daysTotal : 1;

        $diff = round(($newPrice - $oldPrice) * $ratio, 2);

        $invoice = $this->createInvoice($service->user, [
            'service_id' => $service->id,
            'type' => Invoice::TYPE_UPGRADE,
            'subtotal' => $diff,
            'total' => $diff,
            'due_date' => now()->addDay(),
            'meta' => ['upgrade_to_product_id' => $newProduct->id],
        ]);

        return $invoice->fresh();
    }

    public function createWalletTopupInvoice(User $user, float $amount): Invoice
    {
        abort_if($amount <= 0, 422, 'Invalid top-up amount.');

        return $this->createInvoice($user, [
            'type' => Invoice::TYPE_WALLET,
            'subtotal' => round($amount, 2),
            'total' => round($amount, 2),
            'due_date' => now()->addDay(),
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

        $user->refresh();

        if ((float) $user->balance < (float) $invoice->total) {
            return false;
        }

        return DB::transaction(function () use ($user, $invoice) {
            $this->wallet->debit($user, (float) $invoice->total, WalletTransaction::REASON_PURCHASE, $invoice);
            $this->markInvoicePaid($invoice->fresh(), 'wallet', 'wallet-'.Str::random(10), []);

            return true;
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

            if ($locked->coupon_id) {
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

        match ($locked->type) {
            Invoice::TYPE_ORDER => $this->fulfillOrder($locked),
            Invoice::TYPE_RENEWAL => $this->fulfillRenewal($locked),
            Invoice::TYPE_UPGRADE => $this->fulfillUpgrade($locked),
            Invoice::TYPE_WALLET => $this->fulfillWalletTopup($locked),
            default => null,
        };

        $this->creditReferral($locked);
        $this->notifications->send('invoice.paid', $locked->user, ['invoice' => $locked]);
        $this->webhooks->dispatch('invoice.paid', [
            'invoice_id' => $locked->id,
            'type' => $locked->type,
            'total' => (float) $locked->total,
            'currency' => $locked->currency,
            'gateway' => $gateway,
        ]);

        return $locked->fresh();
    }

    protected function fulfillOrder(Invoice $invoice): void
    {
        $order = $invoice->order;

        if (! $order || $order->status === Order::STATUS_PAID) {
            return;
        }

        $order->update(['status' => Order::STATUS_PAID]);

        foreach ($order->items as $item) {
            $service = Service::query()->create([
                'user_id' => $order->user_id,
                'product_id' => $item->product_id,
                'order_item_id' => $item->id,
                'coupon_id' => $order->coupon?->recurring ? $order->coupon_id : null,
                'cycle' => $item->cycle,
                'status' => Service::STATUS_PENDING,
                'server_type' => $item->product->server_type,
                'properties' => array_merge(
                    $item->product->settings ?? [],
                    $item->meta ?? []
                ),
                'expires_at' => now()->addDays(self::cycleDays($item->cycle)),
            ]);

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

            $this->provisioning->createServer($service);
        }

        $this->notifications->send('order.provisioned', $invoice->user, ['order' => $order]);
    }

    protected function fulfillRenewal(Invoice $invoice): void
    {
        $service = $invoice->service;

        if (! $service) {
            return;
        }

        $base = $service->expires_at && $service->expires_at->isFuture()
            ? $service->expires_at
            : now();

        $service->update([
            'expires_at' => $base->copy()->addDays(self::cycleDays($service->cycle)),
            'suspended_at' => null,
        ]);

        if ($service->status === Service::STATUS_SUSPENDED) {
            $this->provisioning->unsuspendServer($service->fresh());
        }
    }

    protected function fulfillWalletTopup(Invoice $invoice): void
    {
        $this->wallet->credit(
            $invoice->user, (float) $invoice->total, WalletTransaction::REASON_TOPUP, $invoice
        );

        $this->notifications->send('wallet.credited', $invoice->user, [
            'amount' => $invoice->total.' '.$invoice->currency,
        ]);
    }

    protected function fulfillUpgrade(Invoice $invoice): void
    {
        $service = $invoice->service;
        $targetId = $invoice->meta['upgrade_to_product_id'] ?? null;

        if (! $service || ! $targetId) {
            return;
        }

        $product = Product::with('prices')->find($targetId);

        if ($product) {
            $this->provisioning->upgradeServer($service, $product);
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

        $gateway = app(GatewayManager::class)->find('stripe');

        if (! $gateway || ! $gateway->supportsBillingAgreements()) {
            return $result;
        }

        $invoices = Invoice::query()->with('user')
            ->where('type', Invoice::TYPE_RENEWAL)
            ->whereIn('status', [Invoice::STATUS_PENDING, Invoice::STATUS_OVERDUE])
            ->where('due_date', '<=', now())
            ->orderBy('id')
            ->chunk(200, function ($batch) use ($gateway, &$result) {
                foreach ($batch as $invoice) {
                    $user = $invoice->user;

                    if (! $user || ! $user->stripe_customer_id || ! $user->stripe_pm_id) {
                        continue;
                    }

                    try {
                        if ($gateway->charge($invoice, $user)) {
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

        $alreadyPaid = Invoice::query()
            ->where('user_id', $user->id)
            ->where('type', Invoice::TYPE_ORDER)
            ->where('status', Invoice::STATUS_PAID)
            ->where('id', '!=', $invoice->id)
            ->exists();

        if ($alreadyPaid) {
            return;
        }

        $referral = Referral::query()
            ->where('referred_id', $user->id)
            ->where('status', 'pending')
            ->first();

        if (! $referral) {
            return;
        }

        $percent = (float) Setting::get('referral.percent', (string) config('devliopay.referral_percent', 10));
        $reward = round((float) $invoice->total * $percent / 100, 2);

        if ($reward <= 0) {
            return;
        }

        $referral->update(['reward' => $reward, 'status' => 'credited', 'credited_at' => now()]);
        $this->wallet->credit($referral->referrer, $reward, WalletTransaction::REASON_REFERRAL, $referral);
        $this->notifications->send('referral.earned', $referral->referrer, [
            'amount' => $reward.' '.config('devliopay.base_currency'),
        ]);
    }

    /**
     * Format a base-currency amount in the visitor's display currency.
     * Display only — storage and charging always happen in base.
     * Resolution: session choice → admin default → base.
     */
    public static function money(float $baseAmount, bool $withCode = true): string
    {
        $code = Currency::resolveDisplayCode();
        $amount = Currency::convertFromBase($baseAmount, $code);

        return number_format($amount, 2).($withCode ? ' '.$code : '');
    }

    /**
     * Dual display for customer pages: the amount in the visitor's display
     * currency (primary) plus the exact base amount that will be charged or
     * stored (secondary). When both codes match, only one is shown.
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
        return number_format(round($baseAmount, 2), 2).' '.Currency::baseCode();
    }

    /**
     * @return array{amount: float, symbol: string, code: string}
     */
    public function displayAmount(float $baseAmount, ?string $currencyCode = null): array
    {
        $code = Currency::resolveDisplayCode($currencyCode ?? '');
        $currency = Currency::cachedActive()->get($code);

        if (! $currency) {
            $currency = new Currency(['code' => Currency::baseCode(), 'symbol' => '$', 'rate' => 1]);
        }

        return [
            'amount' => $currency->convert($baseAmount),
            'symbol' => (string) $currency->symbol,
            'code' => strtoupper((string) $currency->code),
        ];
    }
}
