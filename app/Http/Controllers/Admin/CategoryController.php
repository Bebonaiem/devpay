<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Support\Locales;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CategoryController extends Controller
{
    public function index()
    {
        $categories = Category::query()->withCount('products')->orderBy('sort')->paginate(20);

        return view('admin.categories.index', compact('categories'));
    }

    public function create()
    {
        return view('admin.categories.form', [
            'category' => new Category,
            'locales' => Locales::all(),
            'extras' => Locales::availableExtras(),
            'defaultLocale' => Locales::defaultContentLocale(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'trans' => ['required', 'array'],
            'trans.*.name' => ['nullable', 'string', 'max:255'],
            'active' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer'],
        ]);

        $name = $this->normalize($request);

        $category = Category::query()->create([
            'name' => $name,
            'slug' => Str::slug($name[Locales::defaultContentLocale()] ?? reset($name)).'-'.Str::lower(Str::random(4)),
            'active' => $request->boolean('active', true),
            'sort' => $data['sort'] ?? 0,
        ]);

        ActivityLog::record('category.created', $category);

        return redirect()->route('admin.categories.index')->with('status', __('Category created.'));
    }

    public function edit(Category $category)
    {
        return view('admin.categories.form', [
            'category' => $category,
            'locales' => Locales::all(),
            'extras' => Locales::availableExtras(),
            'defaultLocale' => Locales::defaultContentLocale(),
        ]);
    }

    public function update(Request $request, Category $category)
    {
        $data = $request->validate([
            'trans' => ['required', 'array'],
            'trans.*.name' => ['nullable', 'string', 'max:255'],
            'active' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer'],
        ]);

        $name = $this->normalize($request);
        $name += array_diff_key((array) ($category->name ?? []), array_flip(Locales::codes()));

        $category->update([
            'name' => $name,
            'active' => $request->boolean('active'),
            'sort' => $data['sort'] ?? 0,
        ]);

        ActivityLog::record('category.updated', $category);

        return redirect()->route('admin.categories.index')->with('status', __('Category updated.'));
    }

    public function destroy(Category $category)
    {
        $category->delete();
        ActivityLog::record('category.deleted', $category);

        return redirect()->route('admin.categories.index');
    }

    /** @return array<string, string> */
    protected function normalize(Request $request): array
    {
        $default = Locales::defaultContentLocale();
        $out = [];

        foreach ((array) $request->input('trans', []) as $locale => $row) {
            if (! in_array($locale, Locales::codes(), true) || ! is_array($row)) {
                continue;
            }

            $value = trim((string) ($row['name'] ?? ''));

            if ($value !== '') {
                $out[$locale] = $value;
            }
        }

        if (empty($out[$default])) {
            throw ValidationException::withMessages([
                "trans.{$default}.name" => __('The name in the default language is required.'),
            ]);
        }

        return $out;
    }
}
