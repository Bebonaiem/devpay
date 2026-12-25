<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ConfigOption;
use App\Models\Product;
use App\Support\Locales;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ConfigOptionController extends Controller
{
    public function index()
    {
        $options = ConfigOption::query()->withCount('products')->orderBy('sort')->paginate(20);

        return view('admin.config-options.index', compact('options'));
    }

    public function create()
    {
        return view('admin.config-options.form', [
            'option' => new ConfigOption,
            'products' => Product::query()->orderBy('id')->get(),
            'attachedIds' => [],
            'locales' => Locales::all(),
            'extras' => Locales::availableExtras(),
            'defaultLocale' => Locales::defaultContentLocale(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $trans = $this->normalizeTrans($request);
        $data['name'] = $trans['name'];
        $data['description'] = $trans['description'];
        $data['values'] = $this->normalizeValues($request);

        $products = $data['product_ids'] ?? [];
        unset($data['product_ids']);

        $option = ConfigOption::query()->create($data);
        $option->products()->sync(array_map('intval', $products));
        ActivityLog::record('config-option.created', $option);

        return redirect()->route('admin.config-options.index')->with('status', __('Option created.'));
    }

    public function edit(ConfigOption $configOption)
    {
        return view('admin.config-options.form', [
            'option' => $configOption,
            'products' => Product::query()->orderBy('id')->get(),
            'attachedIds' => $configOption->products()->pluck('products.id')->map(fn ($id) => (string) $id)->all(),
            'locales' => Locales::all(),
            'extras' => Locales::availableExtras(),
            'defaultLocale' => Locales::defaultContentLocale(),
        ]);
    }

    public function update(Request $request, ConfigOption $configOption)
    {
        $data = $this->validated($request);
        $trans = $this->normalizeTrans($request);

        $disabled = array_flip(Locales::codes());
        $trans['name'] += array_diff_key((array) ($configOption->name ?? []), $disabled);
        $trans['description'] += array_diff_key((array) ($configOption->description ?? []), $disabled);
        $data['name'] = $trans['name'];
        $data['description'] = $trans['description'];
        $data['values'] = $this->normalizeValues($request, $configOption);

        $products = $data['product_ids'] ?? [];
        unset($data['product_ids']);

        $configOption->update($data);
        $configOption->products()->sync(array_map('intval', $products));
        ActivityLog::record('config-option.updated', $configOption);

        return redirect()->route('admin.config-options.index')->with('status', __('Option updated.'));
    }

    public function destroy(ConfigOption $configOption)
    {
        $configOption->delete();
        ActivityLog::record('config-option.deleted', $configOption);

        return redirect()->route('admin.config-options.index');
    }

    /** @return array<string, mixed> */
    protected function validated(Request $request): array
    {
        $data = $request->validate([
            'trans' => ['required', 'array'],
            'trans.*.name' => ['nullable', 'string', 'max:255'],
            'trans.*.description' => ['nullable', 'string', 'max:1000'],
            'type' => ['required', 'in:select,number,checkbox'],
            'required' => ['nullable', 'boolean'],
            'active' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer', 'min:0'],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['integer', 'exists:products,id'],
            // select rows
            'choices' => ['nullable', 'array'],
            'choices.*.key' => ['nullable', 'string', 'max:64'],
            'choices.*.label' => ['nullable', 'string', 'max:255'],
            'choices.*.price' => ['nullable', 'numeric', 'min:0'],
            'choices.*.setup' => ['nullable', 'numeric', 'min:0'],
            // number fields
            'num_min' => ['nullable', 'integer', 'min:0'],
            'num_max' => ['nullable', 'integer', 'min:0'],
            'num_price' => ['nullable', 'numeric', 'min:0'],
            'num_setup' => ['nullable', 'numeric', 'min:0'],
            // checkbox fields
            'check_price' => ['nullable', 'numeric', 'min:0'],
            'check_setup' => ['nullable', 'numeric', 'min:0'],
        ]);

        unset($data['trans'], $data['choices'], $data['num_min'], $data['num_max'], $data['num_price'], $data['num_setup'], $data['check_price'], $data['check_setup']);

        $data['required'] = $request->boolean('required');
        $data['active'] = $request->boolean('active');

        return $data;
    }

    /** @return array{name: array, description: array} */
    protected function normalizeTrans(Request $request): array
    {
        $default = Locales::defaultContentLocale();
        $allowed = Locales::codes();
        $out = ['name' => [], 'description' => []];

        foreach ((array) $request->input('trans', []) as $locale => $row) {
            if (! in_array($locale, $allowed, true) || ! is_array($row)) {
                continue;
            }

            foreach (['name', 'description'] as $field) {
                $value = trim((string) ($row[$field] ?? ''));

                if ($value !== '') {
                    $out[$field][$locale] = $value;
                }
            }
        }

        if (empty($out['name'][$default])) {
            throw ValidationException::withMessages([
                "trans.{$default}.name" => __('The name in the default language is required.'),
            ]);
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    protected function normalizeValues(Request $request, ?ConfigOption $option = null): ?array
    {
        $type = $request->input('type');

        if ($type === 'select') {
            $values = [];

            foreach ((array) $request->input('choices', []) as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $key = trim((string) ($row['key'] ?? ''));
                $label = trim((string) ($row['label'] ?? ''));

                if ($key === '' || $label === '') {
                    continue;
                }

                $values[] = [
                    'key' => $key,
                    'label' => $label,
                    'price' => round((float) ($row['price'] ?? 0), 2),
                    'setup' => round((float) ($row['setup'] ?? 0), 2),
                ];
            }

            if ($values === [] && $option && $request->missing('choices')) {
                return $option->values;
            }

            return $values;
        }

        if ($type === 'number') {
            return [
                'min' => max(0, (int) $request->input('num_min', 0)),
                'max' => max(0, (int) $request->input('num_max', 0)),
                'price_per_unit' => round((float) $request->input('num_price', 0), 2),
                'setup_per_unit' => round((float) $request->input('num_setup', 0), 2),
            ];
        }

        return [
            'price' => round((float) $request->input('check_price', 0), 2),
            'setup' => round((float) $request->input('check_setup', 0), 2),
        ];
    }
}
