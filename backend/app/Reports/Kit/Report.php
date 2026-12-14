<?php

namespace App\Reports\Kit;

/** Everything a report says, once; PdfFile and XlsxFile only decide how it looks. */
final class Report
{
    /**
     * @param  string  $slug  Latin, used in the file name
     * @param  string  $period  «من 1/12/2026 إلى 14/12/2026»
     * @param  list<array{0: string, 1: string}>  $filters  label and value of every filter that was on
     * @param  list<array{label: string, value: int|float|string|null, type?: string, hint?: string, tone?: string}>  $figures
     * @param  list<Section>  $sections
     * @param  array{title: string, points: list<array{label: string, value: int}>}|null  $chart
     * @param  list<string>  $notes  how the figures were counted
     */
    public function __construct(
        public readonly string $slug,
        public readonly string $title,
        public readonly string $period,
        public readonly array $figures,
        public readonly array $sections,
        public readonly array $filters = [],
        public readonly ?array $chart = null,
        public readonly array $notes = [],
    ) {}

    public function isEmpty(): bool
    {
        foreach ($this->sections as $section) {
            foreach ($section->rows as $_) {
                return false;
            }
        }

        return true;
    }

    public function filename(string $extension): string
    {
        return Brand::current()->slug.'-'.$this->slug.'-'.now(Brand::TZ)->format('Y-m-d').'.'.$extension;
    }
}
