<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\Responds;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ThemeController extends Controller
{
    use Responds;

    public function edit()
    {
        $current = Setting::current()->theme ?? [];
        $theme = [];
        foreach (config('florea.theme.options') as $key => $values) {
            $theme[$key] = in_array($current[$key] ?? null, $values, true) ? $current[$key] : config('florea.theme.default.'.$key);
        }

        return view('admin.theme', [
            'tab' => 'more',
            'theme' => $theme,
            'options' => config('florea.theme.options'),
            'storeUrl' => rtrim((string) config('florea.store_url'), '/'),
        ]);
    }

    public function update(Request $request)
    {
        $opts = config('florea.theme.options');
        $data = $request->validate([
            'mood' => ['required', Rule::in($opts['mood'])],
            'season' => ['required', Rule::in($opts['season'])],
            'scheme' => ['required', Rule::in($opts['scheme'])],
            'hero' => ['required', Rule::in($opts['hero'])],
        ], [
            'in' => 'الاختيار ده مش من الاختيارات المتاحة.',
            'required' => 'اختار واحد.',
        ]);

        Setting::current()->update(['theme' => ['mood' => $data['mood'], 'season' => $data['season'], 'scheme' => $data['scheme'], 'hero' => $data['hero']]]);

        return $this->saved($request, 'اتحفظ شكل الموقع', url('/admin/theme'));
    }
}
