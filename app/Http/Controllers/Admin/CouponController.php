<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Coupon;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CouponController extends Controller
{
    public function index()
    {
        $coupons = Coupon::query()->latest()->paginate(20);

        return view('admin.coupons.index', compact('coupons'));
    }

    public function create()
    {
        return view('admin.coupons.form', [
            'coupon' => new Coupon,
            'products' => Product::query()->orderBy('id')->get(),
            'extraProductIds' => [],
            'primaryProductId' => null,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $coveredIds = $this->coveredIdsFrom($data);
        unset($data['product_id'], $data['extra_product_ids']);

        $coupon = Coupon::query()->create($data);

        if ($coupon->scope === 'product' && $coveredIds) {
            $coupon->products()->sync($coveredIds);
        }

        ActivityLog::record('coupon.created', $coupon);

        return redirect()->route('admin.coupons.index')->with('status', __('Coupon created.'));
    }

    public function edit(Coupon $coupon)
    {
        $coveredIds = $coupon->products()->pluck('products.id')->map(fn ($id) => (string) $id)->all();

        return view('admin.coupons.form', [
            'coupon' => $coupon,
            'products' => Product::query()->orderBy('id')->get(),
            'extraProductIds' => $coveredIds,
            'primaryProductId' => $coveredIds[0] ?? null,
        ]);
    }

    public function update(Request $request, Coupon $coupon)
    {
        $data = $this->validated($request, $coupon);

        $coveredIds = $this->coveredIdsFrom($data);
        unset($data['product_id'], $data['extra_product_ids']);

        $coupon->update($data);

        $coupon->products()->sync($coupon->scope === 'product' ? $coveredIds : []);

        ActivityLog::record('coupon.updated', $coupon);

        return redirect()->route('admin.coupons.index')->with('status', __('Coupon updated.'));
    }

    public function destroy(Coupon $coupon)
    {
        $coupon->delete();
        ActivityLog::record('coupon.deleted', $coupon);

        return redirect()->route('admin.coupons.index');
    }

    /**
     * Covered product ids from the form: the primary product dropdown
     * plus the extra multi-select (stored only in the pivot now).
     *
     * @param  array<string, mixed>  $data
     * @return array<int, int>
     */
    protected function coveredIdsFrom(array $data): array
    {
        if (($data['scope'] ?? null) !== 'product') {
            return [];
        }

        $ids = array_map('intval', $data['extra_product_ids'] ?? []);

        if (! empty($data['product_id'])) {
            $ids[] = (int) $data['product_id'];
        }

        return array_values(array_unique($ids));
    }

    /** @return array<string, mixed> */
    protected function validated(Request $request, ?Coupon $coupon = null): array
    {
        $id = $coupon?->id ?? 'NULL';

        return $request->validate([
            'code' => ['required', 'string', 'max:32', "unique:coupons,code,{$id}"],
            'type' => ['required', 'in:percent,fixed'],
            'value' => ['required', 'numeric', 'min:0', 'max:100000', function ($attr, $value, $fail) use ($request) {
                if ($request->input('type') === 'percent' && (float) $value > 100) {
                    $fail(__('Percent coupons cannot exceed 100.'));
                }
            }],
            'scope' => ['required', 'in:all,product'],
            'product_id' => [Rule::requiredIf(fn () => $request->input('scope') === 'product'), 'nullable', 'exists:products,id'],
            'extra_product_ids' => ['nullable', 'array'],
            'extra_product_ids.*' => ['integer', 'exists:products,id'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'max_uses_per_user' => ['nullable', 'integer', 'min:1'],
            'min_total' => ['nullable', 'numeric', 'min:0'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
            'active' => ['nullable', 'boolean'],
            'recurring' => ['nullable', 'boolean'],
        ]);
    }
}
