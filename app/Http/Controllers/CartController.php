<?php

namespace App\Http\Controllers;

use App\Models\Cart;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\User;
use App\Services\BillingService;
use Illuminate\Http\Request;

class CartController extends Controller
{
    /** @return array<int, array{product_id: int, cycle: string, meta: array, options?: array}> */
    public static function cart(): array
    {
        return session('cart', []);
    }

    /**
     * Save the session cart to the database (survives logout/devices).
     */
    public static function persistFor(User $user): void
    {
        $cart = self::cart();

        if ($cart === []) {
            Cart::query()->where('user_id', $user->id)->delete();

            return;
        }

        Cart::query()->updateOrCreate(
            ['user_id' => $user->id],
            ['payload' => array_values($cart)]
        );
    }

    /**
     * Restore a saved cart into the session (merged, no duplicates).
     */
    public static function restoreFor(User $user): void
    {
        $saved = Cart::query()->where('user_id', $user->id)->first();

        if (! $saved || empty($saved->payload)) {
            return;
        }

        $merged = self::cart();

        foreach ((array) $saved->payload as $line) {
            $exists = collect($merged)->contains(fn ($l) => ($l['product_id'] ?? null) === ($line['product_id'] ?? null)
                && ($l['cycle'] ?? null) === ($line['cycle'] ?? null)
                && ($l['meta'] ?? []) === ($line['meta'] ?? [])
                && ($l['options'] ?? []) === ($line['options'] ?? []));

            if (! $exists) {
                $merged[] = $line;
            }
        }

        session(['cart' => array_values($merged)]);
    }

    public function index()
    {
        $cart = self::cart();
        $ids = collect($cart)->pluck('product_id')->unique()->values()->all();
        $products = Product::with(['prices', 'configOptions'])->whereIn('id', $ids)->get()->keyBy('id');
        $billing = app(BillingService::class);

        $items = collect($cart)->map(function ($line) use ($products, $billing) {
            $product = $products->get($line['product_id']);

            if (! $product) {
                return null;
            }

            // Stale/invalid options never break the cart page — they are dropped here
            // and re-validated strictly at checkout.
            try {
                $opts = $billing->priceOptions($product, $line['options'] ?? [], false);
            } catch (\Throwable) {
                $opts = ['price' => 0, 'details' => []];
            }

            return ['line' => $line, 'product' => $product, 'options' => $opts['details'], 'optionsPrice' => $opts['price']];
        })->filter()->values();

        try {
            $quote = $items->isNotEmpty()
                ? $billing->quote($cart, session('coupon'), auth()->user()?->country, true)
                : null;
        } catch (\Throwable) {
            $quote = null;
        }

        return view('cart.index', ['items' => $items, 'quote' => $quote]);
    }

    public function add(Request $request, Product $product)
    {
        $data = $request->validate([
            'cycle' => ['required', 'string', 'in:'.implode(',', array_keys(config('devliopay.cycles', ['monthly' => 30])))],
            'server_name' => ['nullable', 'string', 'max:191'],
            'options' => ['nullable', 'array'],
            'options.*.option_id' => ['required', 'integer'],
            'options.*.value' => ['nullable'],
        ]);

        abort_unless($product->active && $product->priceFor($data['cycle']), 422, 'Invalid billing cycle for product.');

        if ($product->stock !== null) {
            $inCart = collect(self::cart())->where('product_id', $product->id)->count();

            if ($inCart >= $product->stock) {
                return back()->withErrors(['stock' => __('Not enough stock for :product.', ['product' => $product->name()])]);
            }
        }

        $cart = self::cart();
        $cart[] = [
            'product_id' => $product->id,
            'cycle' => $data['cycle'],
            'meta' => array_filter(['server_name' => $data['server_name'] ?? null]),
            'options' => array_values($data['options'] ?? []),
        ];
        session(['cart' => $cart]);

        if (auth()->check()) {
            self::persistFor(auth()->user());
        }

        return redirect()->route('cart.index');
    }

    public function remove(int $index)
    {
        $cart = self::cart();
        unset($cart[$index]);
        session(['cart' => array_values($cart)]);

        if (auth()->check()) {
            self::persistFor(auth()->user());
        }

        return redirect()->route('cart.index');
    }

    public function coupon(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'string']]);

        $coupon = Coupon::query()->where('code', $data['code'])->first();

        if (! $coupon || ! $coupon->isUsable()) {
            return back()->withErrors(['code' => __('Invalid or expired coupon.')]);
        }

        if ($coupon->hasExceededMaxUsesPerUser(auth()->id())) {
            return back()->withErrors(['code' => __('You have already used this coupon the maximum times.')]);
        }

        session(['coupon' => $coupon->code]);

        return back()->with('status', __('Coupon applied.'));
    }
}
