<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;

class ShopController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $category = Category::query()->where('slug', $request->query('category'))->where('active', true)->first();

        $products = Product::query()->with(['prices', 'category'])
            ->where('active', true)
            ->when($category, fn ($query) => $query->where('category_id', $category->id))
            ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%"))
            ->orderBy('sort')->orderBy('id')
            ->paginate(12)->withQueryString();

        $categories = Category::query()->where('active', true)->orderBy('sort')->get();

        return view('shop.index', compact('products', 'categories', 'category', 'q'));
    }

    public function show(Product $product)
    {
        abort_unless($product->active, 404);
        $product->load('prices', 'category', 'configOptions');

        return view('shop.show', compact('product'));
    }
}
