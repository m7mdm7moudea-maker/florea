<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\Responds;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    use Responds;

    private const NO_IMAGE_MSG = 'ضيف صورة الأول، المنتج مايظهرش في المتجر من غير صورة.';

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
            'product' => new Product(['price' => 0, 'lead_days' => 3, 'visible' => false, 'best' => false, 'is_new' => true, 'category_id' => $request->query('cat')]),
            'categories' => Category::orderBy('sort')->orderBy('id')->get(),
            'isNew' => true,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules(null), ['id.regex' => 'الكود حروف إنجليزي صغيرة وأرقام وشرطة بينهم بس (مثلًا rose-box).']);
        $data['sub'] = $this->groupOf($data);
        $data['visible'] = false; // a product with no images is never public
        $data['best'] = $request->boolean('best');
        $data['is_new'] = $request->boolean('is_new');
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
        $data['sub'] = $this->groupOf($data);
        $data['visible'] = $request->boolean('visible');
        if ($data['visible'] && empty($product->images)) {
            throw ValidationException::withMessages(['visible' => self::NO_IMAGE_MSG]);
        }
        $data['best'] = $request->boolean('best');
        $data['is_new'] = $request->boolean('is_new');
        $product->update($data);

        if ($request->expectsJson()) {
            return response()->json(['message' => 'اتحفظ']);
        }

        return redirect('/admin/products/'.$product->id.'/edit')->with('status', 'اتحفظ');
    }

    public function toggle(Request $request, Product $product)
    {
        $field = $request->validate(['field' => ['required', Rule::in(['visible', 'best', 'is_new'])]])['field'];
        if ($field === 'visible' && ! $product->visible && empty($product->images)) {
            return response()->json(['message' => self::NO_IMAGE_MSG, 'errors' => ['visible' => [self::NO_IMAGE_MSG]]], 422);
        }
        $product->update([$field => ! $product->{$field}]);

        return response()->json(['visible' => (bool) $product->visible, 'best' => (bool) $product->best, 'is_new' => (bool) $product->is_new]);
    }

    public function destroy(Request $request, Product $product)
    {
        $product->delete();

        return $this->done($request, 'اتشال المنتج', url('/admin/products'));
    }

    /** A group only counts inside its own category, so moving a piece to another category clears it. */
    private function groupOf(array $data): ?string
    {
        $sub = $data['sub'] ?? null;

        return isset(config('florea.product_groups')[$data['category_id']][$sub ?? '']) ? $sub : null;
    }

    /** @return array<string, mixed> */
    private function rules(?Product $product): array
    {
        $rules = [
            'name_ar' => ['required', 'string', 'max:120'],
            'name_en' => ['required', 'string', 'max:120'],
            'desc_ar' => ['required', 'string', 'max:2000'],
            'desc_en' => ['required', 'string', 'max:2000'],
            'price' => ['required', 'integer', 'min:1', 'max:100000'],
            'old_price' => ['nullable', 'integer', 'gt:price', 'max:100000'],
            'lead_days' => ['required', 'integer', 'min:1', 'max:30'],
            'category_id' => ['required', 'string', Rule::exists('categories', 'id')],
            'sub' => ['nullable', 'string', 'max:30'],
        ];
        if ($product === null) {
            $rules['id'] = ['required', 'string', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', 'min:2', 'max:60', Rule::unique('products', 'id')];
        }

        return $rules;
    }
}
