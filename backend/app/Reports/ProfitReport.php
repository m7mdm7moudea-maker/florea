<?php

namespace App\Reports;

use App\Reports\Kit\Column;
use App\Reports\Kit\Report;
use App\Reports\Kit\Section;

/** «تقرير الأرباح»: ProfitFigures as a file. */
final class ProfitReport
{
    public static function make(ProfitFigures $f): Report
    {
        $byMonth = $f->period->byMonth();
        $money = fn (array $row) => ['profit' => ProfitFigures::profit($row), 'margin' => ProfitFigures::margin($row)];
        // a day whose pieces all lack a cost has no sum to show, not a zero
        $known = fn (array $row) => $row['pieces'] > 0 ? $row : ['revenue' => null, 'discount' => null, 'cost' => null] + $row;

        $sections = [new Section($byMonth ? 'شهر بشهر' : 'يوم بيوم', [
            new Column('label', $byMonth ? 'الشهر' : 'اليوم', Column::CODE, 15),
            new Column('orders', 'طلبات', Column::INT, 10, total: true),
            new Column('pieces', 'قطع', Column::INT, 10, total: true),
            new Column('revenue', 'مبيعات القطع', Column::MONEY, 15, total: true),
            new Column('discount', 'الخصم', Column::MONEY, 12, total: true),
            new Column('cost', 'التكلفة', Column::MONEY, 13, total: true),
            new Column('profit', 'صافي الربح', Column::MONEY, 14, total: true),
            new Column('margin', 'الهامش', Column::PERCENT, 10),
            new Column('missing', 'من غير تكلفة', Column::INT, 13, total: true),
        ], array_map(fn ($key, $row) => ['label' => Period::bucketLabel($key)] + $known($row) + $money($row), array_keys($f->buckets), $f->buckets)),
            new Section('ربح كل منتج', [
                new Column('name', 'المنتج', width: 36),
                new Column('pieces', 'قطع', Column::INT, 9, total: true),
                new Column('revenue', 'المبيعات', Column::MONEY, 14, total: true),
                new Column('discount', 'الخصم', Column::MONEY, 12, total: true),
                new Column('cost', 'التكلفة', Column::MONEY, 13, total: true),
                new Column('profit', 'صافي الربح', Column::MONEY, 14, total: true),
                new Column('margin', 'الهامش', Column::PERCENT, 10),
            ], array_map(fn ($row) => $row + $money($row), array_values($f->products)), 'الأكتر ربحًا الأول. القطع اللي تكلفتها متسجّلة بس.'),
        ];
        if ($f->missing !== []) {
            $sections[] = new Section('قطع من غير تكلفة', [
                new Column('name', 'المنتج', width: 50),
                new Column('pieces', 'قطع', Column::INT, 14, total: true),
                new Column('revenue', 'المبيعات', Column::MONEY, 18, total: true),
            ], array_values($f->missing), 'برّه حساب الربح. اكتب تكلفة المنتج من صفحته في اللوحة.');
        }

        $labels = $f->period->buckets();

        return new Report('profit', 'تقرير الأرباح', $f->period->label(), self::figures($f), $sections, [], [
            'title' => $byMonth ? 'صافي الربح بالشهر' : 'صافي الربح باليوم',
            'points' => array_map(fn ($key) => ['label' => $labels[$key], 'value' => ProfitFigures::profit($f->buckets[$key] ?? ['pieces' => 0]) ?? 0], array_keys($labels)),
        ], $f->notes());
    }

    /** The same six figures on the page and in both files. @return list<array<string, mixed>> */
    public static function figures(ProfitFigures $f): array
    {
        $t = $f->totals;
        $any = $t['pieces'] > 0;
        $profit = ProfitFigures::profit($t);

        return [
            ['label' => 'صافي الربح', 'value' => $profit, 'type' => Column::MONEY, 'tone' => ($profit ?? 0) < 0 ? 'bad' : 'good', 'hint' => 'مبيعات القطع − الخصم − التكلفة'],
            ['label' => 'هامش الربح', 'value' => ProfitFigures::margin($t), 'type' => Column::PERCENT, 'hint' => 'من اللي العميل دفعه في القطع'],
            ['label' => 'إجمالي المبيعات', 'value' => $t['sales'], 'type' => Column::MONEY, 'hint' => Words::orders($t['orders']).'، بالشحن وبعد الخصم'],
            ['label' => 'مبيعات القطع المحسوبة', 'value' => $any ? $t['revenue'] : null, 'type' => Column::MONEY, 'hint' => $t['missing'] ? 'من غير '.Words::pieces($t['missing']).' تكلفتها مش متسجّلة' : 'قبل الخصم ومن غير الشحن'],
            ['label' => 'الخصم', 'value' => $any ? $t['discount'] : null, 'type' => Column::MONEY, 'hint' => 'نصيب القطع المحسوبة'],
            ['label' => 'التكلفة', 'value' => $any ? $t['cost'] : null, 'type' => Column::MONEY, 'hint' => Words::pieces($t['pieces'])],
        ];
    }
}
