<?php

namespace App\Reports\Kit;

/** The shop's name, logo, colours and wording on every report, invoice and email (config/brand.php). */
final class Brand
{
    public const TZ = 'Africa/Cairo';

    /**
     * @param  array<string, string>  $colors  hex with #: dark, accent, soft, paper, line, ink, muted, good, bad, on_dark
     * @param  array<string, string>  $labels
     */
    private function __construct(
        public readonly string $slug,
        public readonly string $name,
        public readonly string $slogan,
        public readonly string $site,
        public readonly array $colors,
        public readonly array $labels,
        public readonly string $logo,
        public readonly string $headingFont,
        public readonly string $rule,
    ) {}

    public static function current(): self
    {
        $c = config('brand');

        return new self(
            $c['slug'], $c['name'], $c['slogan'], $c['site'], $c['colors'], $c['labels'],
            resource_path('report/img/'.$c['logo']),
            $c['heading_font'] ?? 'naskh', $c['rule'] ?? 'solid',
        );
    }

    public function color(string $name): string
    {
        return $this->colors[$name];
    }

    public function label(string $key): string
    {
        return $this->labels[$key] ?? $key;
    }

    /** 12500 → «12,500 ج.م»; the minus sign stays on the left of the number in right-to-left text. */
    public function money(int|float|null $amount): string
    {
        return $amount === null ? '—' : "\u{200E}".number_format($amount)."\u{200E} ".$this->label('currency');
    }

    public function format(mixed $value, string $type): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return match ($type) {
            Column::MONEY, Column::INT => is_numeric($value) ? "\u{200E}".number_format((float) $value) : (string) $value,
            Column::PERCENT => "\u{200E}".rtrim(rtrim(number_format((float) $value, 1), '0'), '.').'%',
            Column::DATE => $value instanceof \DateTimeInterface
                ? \DateTimeImmutable::createFromInterface($value)->setTimezone(new \DateTimeZone(self::TZ))->format('Y/m/d')
                : (string) $value,
            Column::CODE => "\u{200E}".$value."\u{200E}",
            default => (string) $value,
        };
    }
}
