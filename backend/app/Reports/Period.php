<?php

namespace App\Reports;

use App\Models\Order;
use App\Support\Fmt;
use App\Support\Today;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The days a report covers: whole Cairo days, both ends included. Dates are stored in the app's own timezone, which is Cairo here
 * (config/app.php), so the bounds are compared as they are.
 */
final class Period
{
    public const CHOICES = [
        'today' => 'النهارده', 'last7' => 'آخر 7 أيام', 'month' => 'الشهر ده', 'last_month' => 'الشهر اللي فات', 'year' => 'السنة دي', 'custom' => 'من – إلى',
    ];

    public const DEFAULT = 'month';

    public const MAX_DAYS = 366;

    /** A chart of more days than this shows months. */
    private const DAILY_UP_TO = 62;

    private function __construct(public readonly string $key, public readonly CarbonImmutable $from, public readonly CarbonImmutable $to) {}

    /** ?period=…&from=…&to=…; a period nobody offers is the default one. @throws ValidationException */
    public static function fromRequest(Request $request): self
    {
        $key = $request->query('period');
        $key = is_string($key) && isset(self::CHOICES[$key]) ? $key : self::DEFAULT;
        if ($key !== 'custom') {
            return self::of($key);
        }
        $from = self::day($request->query('from'));
        $to = self::day($request->query('to'));
        $problem = match (true) {
            $from === null || $to === null => 'اكتب يوم البداية ويوم النهاية.',
            $from->gt($to) => 'يوم البداية لازم يكون قبل يوم النهاية أو نفس اليوم.',
            self::span($from, $to) > self::MAX_DAYS => 'الفترة لحد '.self::MAX_DAYS.' يوم بس (سنة). قلّلها.',
            default => null,
        };
        if ($problem !== null) {
            throw ValidationException::withMessages(['from' => $problem]);
        }

        return new self('custom', $from, $to);
    }

    public static function of(string $key): self
    {
        $today = Today::date();
        [$from, $to] = match ($key) {
            'today' => [$today, $today],
            'last7' => [$today->subDays(6), $today],
            'last_month' => [$today->startOfMonth()->subMonth(), $today->startOfMonth()->subDay()],
            'year' => [$today->startOfYear(), $today],
            default => [$today->startOfMonth(), $today],
        };

        return new self($key, $from, $to);
    }

    /** @param Builder<Order> $query */
    public function apply(Builder $query, string $column = 'orders.created_at'): void
    {
        $query->where($column, '>=', $this->from->startOfDay()->toDateTimeString())
            ->where($column, '<=', $this->to->endOfDay()->toDateTimeString());
    }

    /** «من 2026/12/01 إلى 2026/12/14», or the one day: written as the kit writes its dates. */
    public function label(): string
    {
        $day = fn (CarbonImmutable $d) => $d->format('Y/m/d');

        return $this->from->equalTo($this->to) ? 'يوم '.$day($this->from) : 'من '.$day($this->from).' إلى '.$day($this->to);
    }

    public function days(): int
    {
        return self::span($this->from, $this->to);
    }

    /** Rounded: a day the clocks change has 23 or 25 hours. */
    private static function span(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) round($from->diffInDays($to)) + 1;
    }

    public function byMonth(): bool
    {
        return $this->days() > self::DAILY_UP_TO;
    }

    /** Every day (or month) of the period, oldest first. @return array<string, string> key as bucket() gives it => the short label under a chart bar */
    public function buckets(): array
    {
        $out = [];
        if ($this->byMonth()) {
            for ($m = $this->from->startOfMonth(); $m->lte($this->to); $m = $m->addMonth()) {
                $out[$m->format('Y-m')] = $m->format('n/Y');
            }
        } else {
            for ($d = $this->from; $d->lte($this->to); $d = $d->addDay()) {
                $out[$d->format('Y-m-d')] = $d->format('j/n');
            }
        }

        return $out;
    }

    public function bucket(\DateTimeInterface $at): string
    {
        return $at->format($this->byMonth() ? 'Y-m' : 'Y-m-d');
    }

    /** «15/9» in a chart is enough; in a table it is a full date, as the kit writes its dates. */
    public static function bucketLabel(string $bucket): string
    {
        return str_replace('-', '/', $bucket);
    }

    /** @return array<string, string> for a link to the same days */
    public function query(): array
    {
        return ['period' => $this->key] + ($this->key === 'custom' ? ['from' => $this->from->toDateString(), 'to' => $this->to->toDateString()] : []);
    }

    private static function day(mixed $raw): ?CarbonImmutable
    {
        $raw = is_string($raw) ? trim((string) Fmt::latin($raw)) : '';
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[1] < 2000) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $raw, config('app.timezone'));
    }
}
