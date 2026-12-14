<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\Responds;
use App\Http\Controllers\Controller;
use App\Services\Attention;
use Illuminate\Http\Request;

/** The buttons of «محتاج منك» on «النهارده». */
class AlertController extends Controller
{
    use Responds;

    public function snooze(Request $request, string $key)
    {
        if (! Attention::snooze($key)) {
            return redirect('/admin')->with('error', 'التنبيه ده مابيتأجّلش، أو اتحل خلاص.');
        }

        return $this->done($request, 'اتأجّل أسبوع. هيرجع قبلها لو العدد زاد.', url('/admin'));
    }

    public function showAll(Request $request)
    {
        Attention::showAll();

        return $this->done($request, 'التنبيهات المتأجلة رجعت.', url('/admin'));
    }
}
