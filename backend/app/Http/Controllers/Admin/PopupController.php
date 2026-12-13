<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\Responds;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Setting;
use App\Support\Popup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** «المزيد ← نافذة العروض»: the store's first-visit popup (App\Support\Popup, docs/POPUP.md). */
class PopupController extends Controller
{
    use Responds;

    public function edit()
    {
        return view('admin.popup', [
            'tab' => 'more',
            'p' => Popup::normalize(Setting::current()->popup),
            'products' => Product::query()->with('category')->orderBy('sort')->orderBy('id')->get(['id', 'name_ar', 'price', 'old_price', 'visible', 'category_id']),
        ]);
    }

    public function update(Request $request)
    {
        $split = fn ($v) => array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $v)), fn ($l) => $l !== ''));
        $linesAr = $split($request->input('lines_ar'));
        $linesEn = $split($request->input('lines_en'));
        $on = $request->boolean('on');
        $style = $request->input('style');

        $validator = Validator::make($request->all(), [
            'style' => ['required', Rule::in(Popup::STYLES)],
            'product' => ['nullable', 'string', Rule::exists('products', 'id')],
            'title_ar' => ['nullable', 'string', 'max:80'],
            'title_en' => ['nullable', 'string', 'max:80'],
            'cta_ar' => ['nullable', 'string', 'max:40'],
            'cta_en' => ['nullable', 'string', 'max:40'],
            'link' => ['nullable', 'string', 'max:300'],
            'start' => ['nullable', 'date_format:Y-m-d'],
            'end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start'],
        ], [
            'style.*' => 'اختار شكل النافذة.',
            'product.exists' => 'المنتج ده مش موجود.',
            'end.after_or_equal' => 'يوم النهاية لازم يكون بعد يوم البداية أو نفس اليوم.',
            'date_format' => 'اكتب التاريخ صح.',
            'max' => 'الكلام أطول من المسموح.',
        ]);
        $validator->after(function ($v) use ($request, $on, $style, $linesAr, $linesEn) {
            if ($style === 'list') {
                if ($on && trim((string) $request->input('title_ar')) === '') {
                    $v->errors()->add('title_ar', 'اكتب عنوان النافذة بالعربي.');
                }
                if ($on && $linesAr === []) {
                    $v->errors()->add('lines_ar', 'اكتب سطر واحد على الأقل.');
                }
            }
            if ($style === 'photo' && $on && ! $request->filled('product')) {
                $v->errors()->add('product', 'اختار المنتج اللي هيظهر في النافذة.');
            }
            foreach (['lines_ar' => $linesAr, 'lines_en' => $linesEn] as $key => $lines) {
                if (count($lines) > Popup::MAX_LINES) {
                    $v->errors()->add($key, 'من سطر لـ '.Popup::MAX_LINES.' سطور بس.');
                } elseif ($lines && max(array_map('mb_strlen', $lines)) > 120) {
                    $v->errors()->add($key, 'فيه سطر أطول من 120 حرف.');
                }
            }
            if (! Popup::linkOk(trim((string) $request->input('link')))) {
                $v->errors()->add('link', 'اللينك لازم يبدأ بـ https:// أو يكون صفحة من المتجر تبدأ بـ / أو #.');
            }
            if (trim((string) $request->input('link')) !== '' && trim((string) $request->input('cta_ar')) === '') {
                $v->errors()->add('cta_ar', 'اكتب كلمة الزرار بالعربي، أو امسح اللينك.');
            }
        });
        $data = $validator->validate();

        $current = Popup::normalize(Setting::current()->popup);
        Setting::current()->update(['popup' => Popup::normalize([
            'on' => $on,
            'style' => $data['style'],
            'product' => $data['product'] ?? $current['product'],
            'title' => ['ar' => trim((string) ($data['title_ar'] ?? '')), 'en' => trim((string) ($data['title_en'] ?? ''))],
            'lines' => ['ar' => $linesAr, 'en' => $linesEn],
            'cta' => ['ar' => trim((string) ($data['cta_ar'] ?? '')), 'en' => trim((string) ($data['cta_en'] ?? ''))],
            'link' => trim((string) ($data['link'] ?? '')),
            'start' => $data['start'] ?? null,
            'end' => $data['end'] ?? null,
        ])]);

        return $this->saved($request, $on ? 'اتحفظت النافذة، وهتظهر في المتجر خلال دقيقة' : 'النافذة اتقفلت، ومش هتظهر لحد في المتجر', url('/admin/popup'));
    }
}
