<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\Responds;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    use Responds;

    public function index(Request $request)
    {
        $cat = (string) $request->query('cat', '');
        $products = Product::query()->with('category')
            ->when($cat !== '', fn ($q) => $q->where('category_id', $cat))
            ->orderBy('sort')->orderBy('id')->get();

        return view('admin.products.index', [
            'tab' => 'products',
            'products' => $products,
            'categories' => Category::orderBy('sort')->orderBy('id')->get(),
            'cat' => $cat,
        ]);
    }

    public function create(Request $request)
    {
        return view('admin.products.form', [
            'tab' => 'products',
            'product' => new Product(['price' => 0, 'lead_days' => 3, 'visible' => false, 'best' => false, 'category_id' => $request->query('cat')]),
            'categories' => Category::orderBy('sort')->orderBy('id')->get(),
            'isNew' => true,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules(null));
        $data['visible'] = $request->boolean('visible');
        $data['best'] = $request->boolean('best');
        $data['images'] = [];
        $data['sort'] = ((int) Product::withTrashed()->max('sort')) + 1;
        $product = Product::create($data);

        return $this->done($request, 'اتضاف المنتج. ضيف صوره من تحت.', url('/admin/products/'.$product->id.'/edit'));
    }

    public function edit(Product $product)
    {
        return view('admin.products.form', [
            'tab' => 'products',
            'product' => $product,
            'categories' => Category::orderBy('sort')->orderBy('id')->get(),
            'isNew' => false,
        ]);
    }

    public function update(Request $request, Product $product)
    {
        $data = $request->validate($this->rules($product));
        unset($data['id']);
        $data['visible'] = $request->boolean('visible');
        $data['best'] = $request->boolean('best');
        $product->update($data);

        if ($request->expectsJson()) {
            return response()->json(['message' => 'اتحفظ']);
        }

        return redirect('/admin/products/'.$product->id.'/edit')->with('status', 'اتحفظ');
    }

    public function toggle(Request $request, Product $product)
    {
        $field = $request->validate(['field' => ['required', Rule::in(['visible', 'best'])]])['field'];
        $product->update([$field => ! $product->{$field}]);

        return response()->json(['visible' => (bool) $product->visible, 'best' => (bool) $product->best]);
    }

    public function destroy(Request $request, Product $product)
    {
        $product->delete();

        return $this->done($request, 'اتشال المنتج', url('/admin/products'));
    }

    /** @return array<string, mixed> */
    private function rules(?Product $product): array
    {
        $rules = [
            'name_ar' => ['required', 'string', 'max:120'],
            'name_en' => ['required', 'string', 'max:120'],
            'desc_ar' => ['nullable', 'string', 'max:2000'],
            'desc_en' => ['nullable', 'string', 'max:2000'],
            'price' => ['required', 'integer', 'min:0', 'max:100000'],
            'old_price' => ['nullable', 'integer', 'gt:price', 'max:100000'],
            'lead_days' => ['required', 'integer', 'min:1', 'max:60'],
            'category_id' => ['required', 'string', Rule::exists('categories', 'id')],
        ];
        if ($product === null) {
            $rules['id'] = ['required', 'string', 'regex:/^[a-z0-9-]{2,60}$/', Rule::unique('products', 'id')];
        }

        return $rules;
    }
}
