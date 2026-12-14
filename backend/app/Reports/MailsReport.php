<?php

namespace App\Reports;

use App\Mail\ShopMails;
use App\Models\MailLog;
use App\Reports\Kit\Column;
use App\Reports\Kit\Report;
use App\Reports\Kit\Section;
use Illuminate\Database\Eloquent\Builder;

/** «سجل الميلات»: the sends as they are kept, with the address already masked. */
final class MailsReport
{
    public static function make(Period $period): Report
    {
        $query = fn (): Builder => tap(MailLog::query(), fn (Builder $q) => $period->apply($q, 'mail_logs.created_at'));
        $by = $query()->selectRaw('status, COUNT(*) as n')->groupBy('status')->toBase()->pluck('n', 'status');

        return new Report('mails', 'سجل الميلات', $period->label(), [
            ['label' => 'الميلات', 'value' => (int) $by->sum(), 'type' => Column::INT],
            ['label' => 'اتبعت', 'value' => (int) ($by['sent'] ?? 0), 'type' => Column::INT, 'tone' => 'good'],
            ['label' => 'فشل', 'value' => (int) ($by['failed'] ?? 0), 'type' => Column::INT, 'tone' => empty($by['failed']) ? '' : 'bad'],
            ['label' => 'ماوصلش', 'value' => (int) ($by['logged'] ?? 0), 'type' => Column::INT, 'hint' => 'وقت ما الميل كان مش متظبط على السيرفر'],
        ], [
            new Section('سجل الميلات', [
                new Column('date', 'التاريخ', Column::DATE, 13),
                new Column('time', 'الساعة', Column::CODE, 10),
                new Column('mail', 'الميل', width: 20),
                new Column('to', 'راح لمين', Column::CODE, 24),
                new Column('code', 'الطلب', Column::CODE, 12),
                new Column('status', 'الحالة', width: 12),
                new Column('error', 'السبب', width: 28),
                new Column('test', 'تجربة', width: 10, pdf: false),
            ], $query()->leftJoin('orders', 'orders.id', '=', 'mail_logs.order_id')->select('mail_logs.*', 'orders.code as order_code')
                ->orderByDesc('mail_logs.id')->lazy(500)->map(fn (MailLog $m) => [
                    'date' => $m->created_at,
                    'time' => $m->created_at?->format('H:i'),
                    'mail' => ShopMails::MAILS[$m->key]['label'] ?? $m->key,
                    'to' => $m->recipient,
                    'code' => $m->order_code,
                    'status' => MailLog::STATES[$m->status][1] ?? $m->status,
                    'error' => $m->error,
                    'test' => $m->test ? 'تجربة' : null,
                ]), null, (int) $by->sum(), []),
        ], [], null, ['العناوين متسجّلة ناقصة عن قصد، والسجل بيتمسح لوحده بعد '.MailLog::KEEP_DAYS.' يوم.']);
    }
}
