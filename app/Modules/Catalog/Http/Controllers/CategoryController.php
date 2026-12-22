<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers;

use App\Modules\Catalog\Domain\Models\Category;
use Illuminate\Contracts\View\View;
use Illuminate\Routing\Controller;

class CategoryController extends Controller
{
    public function show(string $slug): View
    {
        $category = Category::where('slug', $slug)->with(['parent', 'children'])->firstOrFail();

        $products = $category->publishedProducts()
            ->with(['brand', 'variants.images', 'images'])
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(24);

        return view('catalog::categories.show', compact('category', 'products'));
    }
}
