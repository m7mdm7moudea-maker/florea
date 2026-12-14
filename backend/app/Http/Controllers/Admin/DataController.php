<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Reports\Datasets;
use App\Reports\Kit\Download;
use App\Reports\Period;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/** «المزيد ← البيانات والتقارير»: every table of the shop as PDF or Excel, and all of them in one workbook (App\Reports\Datasets). */
class DataController extends Controller
{
    public function index(Request $request)
    {
        try {
            $period = Period::fromRequest($request, all: true);
        } catch (ValidationException $e) {
            [$period, $error] = [Period::of(Period::DEFAULT), $e->validator->errors()->first()];
        }

        return view('admin.data', [
            'tab' => 'more', 'period' => $period, 'error' => $error ?? null,
            'groups' => collect(Datasets::ALL)->map(fn ($d, $key) => $d + ['key' => $key, 'count' => Datasets::count($key, $period)])->groupBy('group'),
        ]);
    }

    public function all(Request $request): Response
    {
        return $this->download($request, fn (Period $p) => Download::make(Datasets::workbook($p), 'xlsx'));
    }

    public function show(Request $request, string $dataset): Response
    {
        abort_unless(Datasets::has($dataset), 404);

        return $this->download($request, fn (Period $p) => Download::from($request, Datasets::make($dataset, $p)));
    }

    /** @param Closure(Period): Response $make */
    private function download(Request $request, Closure $make): Response
    {
        try {
            $period = Period::fromRequest($request, all: true);
        } catch (ValidationException $e) {
            // a link in a browser, so the message goes to the page it was pressed on
            return $request->expectsJson() ? throw $e : back(fallback: '/admin/data')->with('error', $e->validator->errors()->first());
        }

        return $make($period);
    }
}
