<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\CustomProperty;
use App\Models\Product;
use App\Models\ServerInstance;
use App\Services\ServerManager;
use App\Support\Locales;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    public function index()
    {
        $products = Product::query()->with('prices')->orderBy('sort')->paginate(20);

        return view('admin.products.index', compact('products'));
    }

    public function create(Request $request, ServerManager $servers)
    {
        $type = $this->resolvePanelType($servers, (string) $request->query('server_type', 'none'));
        $instanceId = $request->integer('server_instance_id') ?: null;
        [$panelFields, $panelError] = $this->panelFields($servers, $type, [], $instanceId);

        return view('admin.products.form', [
            'product' => new Product(['settings' => [], 'server_type' => 'none']),
            'serverTypes' => $servers->all(),
            'panelType' => $type,
            'panelFields' => $panelFields,
            'panelError' => $panelError,
            'serverInstances' => $this->serverInstancesFor($servers, $type, $instanceId),
            'locales' => Locales::all(),
            'extras' => Locales::availableExtras(),
            'defaultLocale' => Locales::defaultContentLocale(),
            'categories' => Category::query()->orderBy('sort')->get(),
            'customFields' => $this->customFields(),
            'customValues' => [],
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
        $this->syncCustomValues($product, (array) $request->input('custom', []));

        ActivityLog::record('product.created', $product);

        return redirect()->route('admin.products.index')->with('status', __('Product created.'));
    }

    public function edit(Request $request, Product $product, ServerManager $servers)
    {
        $product->load('prices');
        $type = $this->resolvePanelType($servers, (string) $request->query('server_type', $product->server_type ?: 'none'));
        $instanceId = $request->filled('server_instance_id')
            ? $request->integer('server_instance_id')
            : ($product->server_instance_id ? (int) $product->server_instance_id : null);
        [$panelFields, $panelError] = $this->panelFields($servers, $type, (array) ($product->settings ?? []), $instanceId);

        return view('admin.products.form', [
            'product' => $product,
            'serverTypes' => $servers->all(),
            'panelType' => $type,
            'panelFields' => $panelFields,
            'panelError' => $panelError,
            'serverInstances' => $this->serverInstancesFor($servers, $type, $instanceId),
            'customFields' => $this->customFields(),
            'customValues' => $product->customFieldValues(),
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
        $disabled = array_flip(Locales::codes());
        $trans['name'] += array_diff_key((array) ($product->name ?? []), $disabled);
        $trans['description'] += array_diff_key((array) ($product->description ?? []), $disabled);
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
        $this->syncCustomValues($product, (array) $request->input('custom', []));

        ActivityLog::record('product.updated', $product);

        return redirect()->route('admin.products.index')->with('status', __('Product updated.'));
    }

    /** Bulk activate/deactivate from the products index (admin-only route group). */
    public function bulk(Request $request)
    {
        $data = $request->validate([
            'action' => ['required', 'in:activate,deactivate'],
            'ids' => ['required', 'array', 'min:1', 'max:50'],
            'ids.*' => ['integer'],
        ]);

        $target = $data['action'] === 'activate';
        $products = Product::query()->whereIn('id', $data['ids'])->get();
        $skipped = count($data['ids']) - $products->count();
        $ok = 0;
        $failed = 0;
        $doneIds = [];

        foreach ($products as $product) {
            if ((bool) $product->active === $target) {
                $skipped++;

                continue;
            }

            try {
                $product->update(['active' => $target]);
                $ok++;
                $doneIds[] = $product->id;
            } catch (\Throwable) {
                $failed++;
            }
        }

        if ($doneIds !== []) {
            ActivityLog::record($target ? 'product.bulk_activated' : 'product.bulk_deactivated', null, ['ids' => $doneIds]);
        }

        $summary = __(':ok done, :failed failed, :skipped skipped.', ['ok' => $ok, 'failed' => $failed, 'skipped' => $skipped]);

        return $failed > 0
            ? back()->withErrors(['bulk' => $summary])
            : back()->with('status', $summary);
    }

    /** Clone a product (prices, options, custom values) as a hidden draft. */
    public function duplicate(Product $product)
    {
        $copy = $product->replicate();
        $copy->active = false;
        $copy->stock = null;

        $baseSlug = $product->slug.'-copy';
        $slug = $baseSlug;
        $n = 2;

        while (Product::query()->where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$n++;
        }

        $copy->slug = $slug;

        $names = [];

        foreach ((array) ($product->name ?? []) as $locale => $value) {
            $names[$locale] = rtrim((string) $value).' (Copy)';
        }

        $copy->name = $names !== [] ? $names : ['en' => $product->slug.' (Copy)'];

        DB::transaction(function () use ($product, $copy) {
            $copy->save();

            foreach ($product->prices()->get() as $price) {
                $priceCopy = $price->replicate();
                $priceCopy->product_id = $copy->id;
                $priceCopy->save();
            }

            $optionIds = DB::table('config_option_product')
                ->where('product_id', $product->id)
                ->pluck('config_option_id')
                ->all();

            $copy->configOptions()->sync($optionIds);

            foreach ($product->customValues()->get() as $value) {
                $valueCopy = $value->replicate();
                $valueCopy->propertyable_id = $copy->id;
                $valueCopy->save();
            }
        });

        ActivityLog::record('product.duplicated', $copy, ['from_product_id' => $product->id]);

        return redirect()->route('admin.products.edit', $copy)
            ->with('status', __('Product duplicated as a hidden draft.'));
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
        $request->validate([
            'nest_id' => ['required', 'integer'],
            'server_instance_id' => ['nullable', 'integer'],
        ]);

        $instanceId = $request->integer('server_instance_id') ?: null;
        $driver = $servers->find('pterodactyl', false, $instanceId);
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
        $request->validate([
            'node_id' => ['required', 'integer'],
            'server_instance_id' => ['nullable', 'integer'],
        ]);

        $instanceId = $request->integer('server_instance_id') ?: null;
        $driver = $servers->find('pterodactyl', false, $instanceId);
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

    protected function resolvePanelType(ServerManager $servers, string $type): string
    {
        if ($type === '' || $type === 'none') {
            return 'none';
        }

        return $servers->find($type) ? $type : 'none';
    }

    /**
     * Driver-defined product fields (Paymenter-style getProductConfig).
     *
     * @param  array<string, mixed>  $values
     * @return array{0: array<int, array<string, mixed>>, 1: ?string}
     */
    /** @return Collection<int, ServerInstance> */
    protected function serverInstancesFor(ServerManager $servers, string $type, ?int $boundId = null)
    {
        if ($type === '' || $type === 'none') {
            return collect();
        }

        return ServerInstance::query()
            ->where('extension', $type)
            ->where(fn ($q) => $q->where('enabled', true)->when($boundId, fn ($q2) => $q2->orWhere('id', $boundId)))
            ->orderBy('name')
            ->get();
    }

    protected function panelFields(ServerManager $servers, string $type, array $values, ?int $instanceId = null): array
    {
        if ($type === '' || $type === 'none') {
            return [[], null];
        }

        $driver = $servers->find($type, false, $instanceId);

        if (! $driver || ! method_exists($driver, 'getProductConfig')) {
            return [[], __('Driver not found.')];
        }

        try {
            return [$driver->getProductConfig($values), null];
        } catch (\Throwable $e) {
            Log::warning('Panel product config fetch failed', ['error' => $e->getMessage()]);

            return [[], __('Panel unavailable. Check server logs.')];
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
            'server_instance_id' => ['nullable', 'integer', 'exists:server_instances,id'],
            'settings' => ['nullable', 'array'],
            'setup_fee' => ['nullable', 'numeric', 'min:0'],
            'active' => ['nullable', 'boolean'],
            'featured' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer'],
            'stock' => ['nullable', 'integer', 'min:0'],
            'image' => ['nullable', 'image', 'max:2048'],
        ]);

        if (! empty($data['server_instance_id'])) {
            $instance = ServerInstance::query()->find($data['server_instance_id']);

            if (! $instance || $instance->extension !== strtolower((string) ($data['server_type'] ?? ''))) {
                throw ValidationException::withMessages([
                    'server_instance_id' => __('The selected server instance does not belong to this server type.'),
                ]);
            }
        }

        // Driver-defined product fields carry their own rules
        // (required, numeric bounds, json/regex validation) — Paymenter-style.
        $type = (string) $request->input('server_type', '');

        if ($type !== '' && $type !== 'none') {
            try {
                $instanceId = ! empty($data['server_instance_id']) ? (int) $data['server_instance_id'] : null;
                $driver = app(ServerManager::class)->find($type, false, $instanceId);

                if ($driver && method_exists($driver, 'getProductConfig')) {
                    $dynamic = [];

                    foreach ($driver->getProductConfig((array) $request->input('settings', [])) as $field) {
                        $name = $field['name'] ?? null;

                        if (! $name) {
                            continue;
                        }

                        $key = 'settings.'.$name;
                        $base = ! empty($field['required']) ? 'required' : 'nullable';
                        $kind = $field['type'] ?? 'text';

                        if ($kind === 'checkbox') {
                            $dynamic[$key] = [$base, 'boolean'];
                        } elseif ($kind === 'number') {
                            $rule = [$base, 'numeric'];

                            if (isset($field['min_value'])) {
                                $rule[] = 'min:'.$field['min_value'];
                            }
                            if (isset($field['max_value'])) {
                                $rule[] = 'max:'.$field['max_value'];
                            }

                            $dynamic[$key] = $rule;
                        } elseif ($kind === 'select' && ! empty($field['multiple'])) {
                            $dynamic[$key] = [$base, 'array'];
                            $dynamic[$key.'.*'] = ['integer'];
                        } elseif ($kind === 'select') {
                            $dynamic[$key] = [$base, 'string', 'max:255'];
                        } else {
                            $rule = [$base, 'string', 'max:2000'];

                            if (! empty($field['validation']) && is_string($field['validation'])) {
                                $rule[] = $field['validation'];
                            }

                            $dynamic[$key] = $rule;
                        }
                    }

                    if ($dynamic) {
                        $request->validate($dynamic);
                    }
                }
            } catch (ValidationException $e) {
                throw $e;
            } catch (\Throwable) {
                // Panel unreachable while validating: keep the loose
                // settings validation above rather than blocking saves.
            }
        }

        // Custom-field rules come from the active definitions.
        $customRules = [];

        foreach ($this->customFields() as $def) {
            $key = 'custom.'.$def->id;
            $base = $def->required ? 'required' : 'nullable';

            $customRules[$key] = match ($def->type) {
                'checkbox' => [$base, 'boolean'],
                'number' => [$base, 'numeric'],
                'select' => [$base, 'string', 'max:2000', Rule::in($def->options ?? [])],
                default => [$base, 'string', 'max:2000'],
            };
        }

        if ($customRules) {
            $request->validate($customRules);
        }

        unset($data['trans']);

        $data['setup_fee'] = (float) ($data['setup_fee'] ?? 0);
        $data['sort'] = (int) ($data['sort'] ?? 0);
        $data['active'] = $request->boolean('active');
        $data['featured'] = $request->boolean('featured');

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

    /** @return Collection<int, CustomProperty> */
    protected function customFields()
    {
        return CustomProperty::query()
            ->where('target', 'product')
            ->where('active', true)
            ->orderBy('sort')->orderBy('label')
            ->get();
    }

    /** @param array<string, mixed> $values keyed by custom property id */
    protected function syncCustomValues(Product $product, array $values): void
    {
        foreach ($this->customFields() as $def) {
            $raw = $values[$def->id] ?? null;

            if ($def->type === 'checkbox') {
                $stringValue = ! empty($raw) && $raw !== '0' ? '1' : '0';
            } elseif ($raw === null || $raw === '') {
                $product->customValues()->where('custom_property_id', $def->id)->delete();

                continue;
            } else {
                $stringValue = (string) $raw;
            }

            $product->customValues()->updateOrCreate(
                ['custom_property_id' => $def->id],
                ['value' => $stringValue]
            );
        }
    }

    protected function syncPrices(Product $product, Request $request): void
    {
        $prices = $request->validate([
            'prices' => ['nullable', 'array'],
            'prices.*' => ['nullable', 'numeric', 'min:0'],
        ])['prices'] ?? [];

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
