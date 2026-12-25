<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Coupon;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CouponController extends Controller
{
    public function index()
    {
        $coupons = Coupon::query()->with('products:id')->latest()->paginate(20);

        return view('admin.coupons.index', compact('coupons'));
    }

    /** Batch-generate unique codes sharing one discount configuration. */
    public function generateCodes(Request $request)
    {
        $data = $request->validate([
            'prefix' => ['nullable', 'string', 'max:16', 'regex:/^[A-Za-z0-9_-]*$/'],
            'count' => ['required', 'integer', 'min:1', 'max:100'],
            'type' => ['required', 'in:percent,fixed'],
            'value' => ['required', 'numeric', 'min:0.01', function (string $attribute, mixed $value, \Closure $fail) use ($request) {
                if ($request->input('type') === 'percent' && (float) $value > 100) {
                    $fail(__('Percent value cannot exceed 100.'));
                }
            }],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'max_uses_per_user' => ['nullable', 'integer', 'min:1'],
            'min_total' => ['nullable', 'numeric', 'min:0'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:today'],
            'recurring' => ['nullable', 'boolean'],
        ]);

        $prefix = strtoupper(trim((string) ($data['prefix'] ?? '')));
        $prefix = $prefix === '' ? '' : $prefix.'-';

        $codes = [];

        while (count($codes) < (int) $data['count']) {
            $code = $prefix.strtoupper(Str::random(8));

            if (! in_array($code, $codes, true) && ! Coupon::query()->where('code', $code)->exists()) {
                $codes[] = $code;
            }
        }

        foreach ($codes as $code) {
            Coupon::query()->create([
                'code' => $code,
                'type' => $data['type'],
                'value' => $data['value'],
                'scope' => 'all',
                'max_uses' => $data['max_uses'] ?? null,
                'max_uses_per_user' => $data['max_uses_per_user'] ?? null,
                'min_total' => $data['min_total'] ?? null,
                'starts_at' => $data['starts_at'] ?? null,
                'expires_at' => $data['expires_at'] ?? null,
                'recurring' => $request->boolean('recurring'),
                'active' => true,
            ]);
        }

        ActivityLog::record('coupon.codes_generated', null, ['count' => count($codes), 'prefix' => $prefix]);

        return back()->with('generated_coupons', $codes)
            ->with('status', __('Generated :n coupon codes.', ['n' => count($codes)]));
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

        if ($request->has('code')) {
            $request->merge(['code' => strtoupper(trim((string) $request->input('code', '')))]);
        }

        $data = $request->validate([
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

        $data['active'] = $request->boolean('active');
        $data['recurring'] = $request->boolean('recurring');

        return $data;
    }
}
