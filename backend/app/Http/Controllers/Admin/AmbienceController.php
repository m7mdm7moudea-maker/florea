<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\Responds;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\Ambience;
use Illuminate\Http\Request;

/** «أجواء الموسم»: what passes over the home banner, when, and how much of it. */
class AmbienceController extends Controller
{
    use Responds;

    public function edit()
    {
        return view('admin.ambience', [
            'tab' => 'more',
            's' => Ambience::normalize(Setting::current()->ambience),
            'items' => Ambience::items(),
            'storeUrl' => rtrim((string) config('florea.store_url'), '/'),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate(Ambience::rules(), [
            'in' => 'الاختيار ده مش من الاختيارات المتاحة.',
            'required' => 'اختار واحد.',
            'seconds.*' => 'المدة من 8 لـ60 ثانية.',
            'clarity.*' => 'الوضوح من 30 لـ100.',
        ]);

        Setting::current()->update(['ambience' => Ambience::normalize($data)]);

        return $this->saved($request, 'اتحفظت أجواء الموسم', url('/admin/ambience'));
    }
}
