<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Product;
use App\Services\ServerManager;
use App\Support\Locales;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    public function index()
    {
        $products = Product::query()->with('prices')->orderBy('sort')->paginate(20);

        return view('admin.products.index', compact('products'));
    }

    public function create(ServerManager $servers)
    {
        $serverTypes = $servers->all();

        return view('admin.products.form', [
            'product' => new Product(['settings' => []]),
            'serverTypes' => $serverTypes,
            'panelOptions' => $this->panelOptions($servers, 'pterodactyl'),
            'locales' => Locales::all(),
            'extras' => Locales::availableExtras(),
            'defaultLocale' => Locales::defaultContentLocale(),
            'categories' => Category::query()->orderBy('sort')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $trans = $this->normalizeTrans($request, ['name', 'description'], 'name');

        $product = Product::query()->create([
            ...$data,
            'name' => $trans['name'],
            'description' => $trans['description'],
            'slug' => Str::slug($trans['slug_source']).'-'.Str::lower(Str::random(4)),
        ]);

        if ($request->hasFile('image')) {
            $product->update(['image' => $request->file('image')->store('products', 'public')]);
        }

        $this->syncPrices($product, $request);

        ActivityLog::record('product.created', $product);

        return redirect()->route('admin.products.index')->with('status', __('Product created.'));
    }

    public function edit(Product $product, ServerManager $servers)
    {
        $product->load('prices');
        $serverTypes = $servers->all();

        return view('admin.products.form', [
            'product' => $product,
            'serverTypes' => $serverTypes,
            'panelOptions' => $this->panelOptions($servers, $product->server_type),
            'locales' => Locales::all(),
            'extras' => Locales::availableExtras(),
            'defaultLocale' => Locales::defaultContentLocale(),
            'categories' => Category::query()->orderBy('sort')->get(),
        ]);
    }

    public function update(Request $request, Product $product)
    {
        $data = $this->validated($request);
        $trans = $this->normalizeTrans($request, ['name', 'description'], 'name');

        // Keep content of locales that are currently disabled (not submitted).
        $kept = array_diff_key((array) ($product->name ?? []), array_flip(Locales::codes()));
        $trans['name'] += $kept;
        $data['name'] = $trans['name'];
        $data['description'] = $trans['description'];

        if ($request->hasFile('image')) {
            if ($product->image) {
                Storage::disk('public')->delete($product->image);
            }

            $data['image'] = $request->file('image')->store('products', 'public');
        }

        $product->update($data);
        $this->syncPrices($product, $request);

        ActivityLog::record('product.updated', $product);

        return redirect()->route('admin.products.index')->with('status', __('Product updated.'));
    }

    public function destroy(Product $product)
    {
        if ($product->image) {
            Storage::disk('public')->delete($product->image);
        }

        $product->delete();
        ActivityLog::record('product.deleted', $product);

        return redirect()->route('admin.products.index');
    }

    /** AJAX: eggs for a nest (product form). */
    public function eggs(Request $request, ServerManager $servers)
    {
        $request->validate(['nest_id' => ['required', 'integer']]);

        $driver = $servers->find('pterodactyl');
        abort_if(! $driver || ! method_exists($driver, 'eggsForNest'), 422);

        try {
            return response()->json($driver->eggsForNest((int) $request->integer('nest_id')));
        } catch (\Throwable $e) {
            Log::warning('Panel eggs fetch failed', ['error' => $e->getMessage()]);

            return response()->json(['error' => __('Panel unavailable. Check server logs.')], 422);
        }
    }

    /** AJAX: allocations for a node (product form). */
    public function allocations(Request $request, ServerManager $servers)
    {
        $request->validate(['node_id' => ['required', 'integer']]);

        $driver = $servers->find('pterodactyl');
        abort_if(! $driver || ! method_exists($driver, 'allocationsForNode'), 422);

        try {
            return response()->json($driver->allocationsForNode((int) $request->integer('node_id')));
        } catch (\Throwable $e) {
            Log::warning('Panel allocations fetch failed', ['error' => $e->getMessage()]);

            return response()->json(['error' => __('Panel unavailable. Check server logs.')], 422);
        }
    }

    /** AJAX: live panel options for the product form. */
    public function panelOptionsAjax(ServerManager $servers, string $type)
    {
        return response()->json($this->panelOptions($servers, $type));
    }

    /** @return array<string, mixed> */
    protected function panelOptions(ServerManager $servers, string $type): array
    {
        if ($type === '' || $type === 'none') {
            return [];
        }

        try {
            return $servers->find($type)?->fetchOptions() ?? ['error' => __('Driver not found.')];
        } catch (\Throwable $e) {
            Log::warning('Panel options fetch failed', ['error' => $e->getMessage()]);

            return ['error' => __('Panel unavailable. Check server logs.')];
        }
    }

    /** @return array<string, mixed> */
    protected function validated(Request $request): array
    {
        $data = $request->validate([
            'trans' => ['required', 'array'],
            'trans.*.name' => ['nullable', 'string', 'max:255'],
            'trans.*.description' => ['nullable', 'string'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'server_type' => ['required', 'string', 'max:32'],
            'settings' => ['nullable', 'array'],
            'setup_fee' => ['nullable', 'numeric', 'min:0'],
            'active' => ['nullable', 'boolean'],
            'featured' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer'],
            'image' => ['nullable', 'image', 'max:2048'],
        ]);

        unset($data['trans']);

        $data['setup_fee'] = (float) ($data['setup_fee'] ?? 0);
        $data['sort'] = (int) ($data['sort'] ?? 0);

        return $data;
    }

    /**
     * Normalize trans[locale][field] input into JSON columns.
     * Unknown locales are dropped; empty locales are dropped;
     * the default locale's $requiredField must be filled.
     *
     * @param  array<int, string>  $fields
     * @return array{name: array, description: array, slug_source: string}
     */
    protected function normalizeTrans(Request $request, array $fields, string $requiredField): array
    {
        $default = Locales::defaultContentLocale();
        $allowed = Locales::codes();
        $out = array_fill_keys($fields, []);

        foreach ((array) $request->input('trans', []) as $locale => $row) {
            if (! in_array($locale, $allowed, true) || ! is_array($row)) {
                continue;
            }

            foreach ($fields as $field) {
                $value = trim((string) ($row[$field] ?? ''));

                if ($value !== '') {
                    $out[$field][$locale] = $value;
                }
            }
        }

        if (empty($out[$requiredField][$default])) {
            throw ValidationException::withMessages([
                "trans.{$default}.{$requiredField}" => __('The :field in the default language is required.', ['field' => $requiredField]),
            ]);
        }

        $out['slug_source'] = $out[$requiredField][$default] ?? reset($out[$requiredField]);

        return $out;
    }

    protected function syncPrices(Product $product, Request $request): void
    {
        $prices = $request->validate(['prices' => ['nullable', 'array']])['prices'] ?? [];

        foreach ($prices as $cycle => $amount) {
            if (! array_key_exists($cycle, config('devliopay.cycles', []))) {
                continue;
            }

            if ($amount === null || $amount === '') {
                $product->prices()->where('cycle', $cycle)->delete();

                continue;
            }

            $product->prices()->updateOrCreate(['cycle' => $cycle], ['price' => $amount]);
        }
    }
}
