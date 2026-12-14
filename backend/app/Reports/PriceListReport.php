<?php

namespace App\Reports;

use App\Models\Product;
use App\Reports\Kit\Column;
use App\Reports\Kit\Report;
use App\Reports\Kit\Section;

/** «قائمة الأسعار»: every product as it is now, in the store's own order. The shop makes to order, so there is no stock to list. */
final class PriceListReport
{
    public static function make(): Report
    {
        $rows = Product::query()->with('category')->orderBy('sort')->orderBy('id')->get()->map(function (Product $p) {
            $sale = $p->salePrice();

            return [
                'name' => $p->name_ar,
                'code' => $p->id,
                'category' => $p->category?->name_ar,
                'price' => $p->struckPrice() ?? $sale,
                'sale' => $sale,
                'state' => $p->visible ? ($p->category?->visible ? 'ظاهر' : 'فئته مخفية') : 'مخفي',
                'cost' => $p->cost,
                'profit' => $p->cost === null ? null : $sale - $p->cost,
                'margin' => $p->margin(),
                'lead' => (int) $p->lead_days,
                'name_en' => $p->name_en,
            ];
        });
        $known = $rows->whereNotNull('cost');

        return new Report('prices', 'قائمة الأسعار', 'الأسعار النهارده', [
            ['label' => 'المنتجات', 'value' => $rows->count(), 'type' => Column::INT, 'hint' => $rows->where('state', 'ظاهر')->count().' ظاهر في المتجر'],
            ['label' => 'عليها خصم', 'value' => $rows->filter(fn ($r) => $r['price'] > $r['sale'])->count(), 'type' => Column::INT],
            ['label' => 'من غير تكلفة', 'value' => $rows->count() - $known->count(), 'type' => Column::INT],
            ['label' => 'متوسط الهامش', 'value' => $known->isEmpty() ? null : round((float) $known->avg('margin'), 1), 'type' => Column::PERCENT, 'hint' => 'للمنتجات اللي ليها تكلفة'],
        ], [
            new Section('قائمة الأسعار', [
                new Column('name', 'المنتج', width: 34),
                new Column('code', 'الكود', Column::CODE, 24),
                new Column('category', 'الفئة', width: 18),
                new Column('price', 'السعر', Column::MONEY, 11),
                new Column('sale', 'بعد الخصم', Column::MONEY, 12),
                new Column('cost', 'التكلفة', Column::MONEY, 12),
                new Column('margin', 'الهامش', Column::PERCENT, 11),
                new Column('state', 'في المتجر', width: 13),
                new Column('profit', 'ربح القطعة', Column::MONEY, 13, pdf: false),
                new Column('lead', 'أيام التجهيز', Column::INT, 13, pdf: false),
                new Column('name_en', 'الاسم بالإنجليزي', Column::CODE, 34, pdf: false),
            ], $rows->all()),
        ], [], null, [
            'السعر و«بعد الخصم» هما اللي على الموقع النهارده. «بعد الخصم» هو اللي العميل بيدفعه، والهامش محسوب منه.',
            'القائمة فيها تكلفتك، فخليها معاك إنت.',
        ]);
    }
}
