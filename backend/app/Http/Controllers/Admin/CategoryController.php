<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\Responds;
use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    use Responds;

    public function index()
    {
        return view('admin.categories.index', [
            'tab' => 'more',
            'categories' => Category::withCount('products')->orderBy('sort')->orderBy('id')->get(),
            'icons' => config('florea.category_icons'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules() + [
            'id' => ['required', 'string', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', 'max:60', Rule::unique('categories', 'id')],
        ], $this->messages());
        $data['visible'] = $request->boolean('visible');
        $data['sort'] = (int) ($data['sort'] ?? 0);
        Category::create($data);

        return $this->done($request, 'اتضافت الفئة', url('/admin/categories'));
    }

    public function update(Request $request, Category $category)
    {
        $data = $request->validate($this->rules(), $this->messages());
        $data['visible'] = $request->boolean('visible');
        $data['sort'] = (int) ($data['sort'] ?? 0);
        $category->update($data);

        return $this->saved($request, 'اتحفظت الفئة', url('/admin/categories'));
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'name_ar' => ['required', 'string', 'max:80'],
            'name_en' => ['required', 'string', 'max:80'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'icon' => ['required', Rule::in(config('florea.category_icons'))],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'id.regex' => 'الكود حروف إنجليزي صغيرة وأرقام وشرطة بينهم بس (مثلًا gift-boxes).',
            'id.unique' => 'الكود ده مستخدم قبل كده.',
            'icon.in' => 'اختار أيقونة من القايمة.',
        ];
    }
}
