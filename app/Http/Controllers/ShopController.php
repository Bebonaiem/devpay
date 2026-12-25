<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductPrice;
use Illuminate\Http\Request;

class ShopController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $sort = (string) $request->query('sort', 'featured');
        $category = Category::query()->where('slug', $request->query('category'))->where('active', true)->first();

        // Cheapest monthly price per product, used for "from" labels and price sorting.
        $monthlyPrice = ProductPrice::query()
            ->select('price')
            ->whereColumn('product_prices.product_id', 'products.id')
            ->where('cycle', 'monthly')
            ->limit(1);

        $products = Product::query()
            ->with(['prices', 'category'])
            ->select('products.*')
            ->selectSub($monthlyPrice, 'from_price')
            ->where('active', true)
            ->when($category, fn ($query) => $query->where('category_id', $category->id))
            ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%"))
            ->when($sort === 'price_asc', fn ($query) => $query->orderBy('from_price'))
            ->when($sort === 'price_desc', fn ($query) => $query->orderByDesc('from_price'))
            ->when($sort === 'newest', fn ($query) => $query->orderByDesc('created_at'))
            ->when(! in_array($sort, ['price_asc', 'price_desc', 'newest'], true),
                fn ($query) => $query->orderBy('sort')->orderBy('id'))
            ->paginate(12)->withQueryString();

        $categories = Category::query()->where('active', true)->orderBy('sort')->get();

        return view('shop.index', compact('products', 'categories', 'category', 'q', 'sort'));
    }

    public function show(Product $product)
    {
        abort_unless($product->active, 404);
        $product->load('prices', 'category', 'configOptions');

        $related = Product::query()
            ->with('prices')
            ->where('active', true)
            ->whereKeyNot($product->id)
            ->when($product->category_id, fn ($query) => $query->where('category_id', $product->category_id))
            ->orderBy('sort')
            ->limit(3)
            ->get();

        return view('shop.show', compact('product', 'related'));
    }
}
