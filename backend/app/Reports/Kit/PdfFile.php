<?php

namespace App\Reports\Kit;

use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\HTMLParserMode;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * The shop's letterhead on A4: reports (portrait, or landscape when the table is wide) and invoices.
 * Made on the server, so it looks the same from every phone and browser.
 */
final class PdfFile
{
    /** A table longer than this is cut in the PDF with a line that says so; the Excel file always has every row. */
    public const MAX_ROWS = 1500;

    private Brand $brand;

    public function __construct()
    {
        $this->brand = Brand::current();
    }

    public function report(Report $report): string
    {
        $wide = collect($report->sections)->contains(
            fn (Section $s) => array_sum(array_map(fn (Column $c) => $c->pdf ? $c->width : 0, $s->columns)) > 122
        );
        $pdf = $this->open($wide, $report->title);
        $this->letterhead($pdf, 'report.pdf-header', ['title' => $report->title, 'lines' => [$report->period]]);

        $this->html($pdf, view('report.pdf-intro', ['report' => $report, 'brand' => $this->brand])->render());
        foreach ($report->sections as $section) {
            $this->section($pdf, $section);
        }
        if ($report->notes !== []) {
            $this->html($pdf, view('report.pdf-notes', ['notes' => $report->notes, 'brand' => $this->brand])->render());
        }

        return $this->save($pdf);
    }

    /** @param  array<string, mixed>  $data  the arrays listed at the top of resources/views/report/invoice.blade.php */
    public function invoice(string $title, array $lines, array $data): string
    {
        $pdf = $this->open(false, $title);
        $this->letterhead($pdf, 'report.pdf-header', ['title' => $title, 'lines' => $lines]);
        $this->html($pdf, view('report.invoice', $data + ['brand' => $this->brand])->render());

        return $this->save($pdf);
    }

    private function open(bool $landscape, string $title): Mpdf
    {
        $temp = storage_path('framework/cache/mpdf');
        if (! is_dir($temp)) {
            mkdir($temp, 0700, true);
        }

        $pdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => $landscape ? 'A4-L' : 'A4',
            'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 24, 'margin_bottom' => 18,
            'margin_header' => 0, 'margin_footer' => 7,
            'tempDir' => $temp,
            'fontDir' => array_merge((new ConfigVariables)->getDefaults()['fontDir'], [resource_path('report/fonts')]),
            'fontdata' => (new FontVariables)->getDefaults()['fontdata'] + [
                'naskh' => ['R' => 'NotoNaskhArabic-Regular.ttf', 'B' => 'NotoNaskhArabic-Bold.ttf', 'useOTL' => 0xFF],
                'amiri' => ['R' => 'Amiri-Regular.ttf', 'B' => 'Amiri-Bold.ttf', 'useOTL' => 0xFF],
            ],
            'default_font' => 'naskh',
            'default_font_size' => 9.5,
        ]);
        $pdf->SetDirectionality('rtl');
        $pdf->SetTitle($title);
        $pdf->SetAuthor($this->brand->name);
        $pdf->SetCreator($this->brand->name);
        $pdf->shrink_tables_to_fit = 1;
        $pdf->packTableData = true;
        $pdf->WriteHTML(view('report.pdf-css', ['brand' => $this->brand])->render(), HTMLParserMode::HEADER_CSS);

        return $pdf;
    }

    /** The full letterhead on page one, a slim line with the title on the pages after it, and page numbers on all. */
    private function letterhead(Mpdf $pdf, string $view, array $data): void
    {
        $data += ['brand' => $this->brand, 'width' => $pdf->w];
        $pdf->DefHTMLHeaderByName('slim', view($view, $data + ['first' => false])->render());
        $pdf->DefHTMLFooterByName('foot', view('report.pdf-footer', ['brand' => $this->brand])->render());
        $pdf->AddPageByArray([
            'margin-top' => 44, 'margin-header' => 0,
        ]);
        $pdf->WriteFixedPosHTML(view($view, $data + ['first' => true])->render(), 0, 0, $pdf->w, 42);
        $pdf->SetHTMLHeaderByName('slim');
        $pdf->SetHTMLFooterByName('foot');
        $pdf->tMargin = 22;
        $pdf->orig_tMargin = 22;
    }

    private function section(Mpdf $pdf, Section $section): void
    {
        $columns = array_values(array_filter($section->columns, fn (Column $c) => $c->pdf));
        $totals = [];
        foreach ($columns as $column) {
            if ($column->total) {
                $totals[$column->key] = 0;
            }
        }

        $known = $section->count !== null && array_diff_key($totals, $section->totals ?? []) === [];
        $count = 0;
        $rows = [];
        foreach ($section->rows as $row) {
            if ($known && $count === self::MAX_ROWS) {
                break;
            }
            $count++;
            foreach ($totals as $key => $_) {
                $totals[$key] += (float) ($row[$key] ?? 0);
            }
            if ($count <= self::MAX_ROWS) {
                $rows[] = $row;
            }
        }

        if ($known) {
            $count = $section->count;
            $totals = array_intersect_key($section->totals ?? [], $totals);
        }

        // a title alone at the foot of a page reads as an empty table: it goes with its first rows
        if ($pdf->h - $pdf->bMargin - $pdf->y < ($count === 0 ? 25 : 42)) {
            $pdf->AddPage();
        }

        $this->html($pdf, view('report.pdf-table', [
            'section' => $section, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals,
            'count' => $count, 'cut' => $count > self::MAX_ROWS, 'max' => self::MAX_ROWS, 'brand' => $this->brand,
            'span' => array_sum(array_map(fn (Column $c) => $c->width, $columns)),
        ])->render());
    }

    /** mPDF runs its own regular expressions over the whole string; a long table needs a higher limit than PHP's default. */
    private function html(Mpdf $pdf, string $html): void
    {
        // Invisible direction marks come along with names copied from other sites, and one at the end of a cell stops mPDF.
        $html = preg_replace('/[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $html) ?? $html;
        $old = ini_set('pcre.backtrack_limit', (string) max(1_000_000, strlen($html) * 2));
        try {
            $pdf->WriteHTML($html, HTMLParserMode::HTML_BODY);
        } finally {
            if ($old !== false) {
                ini_set('pcre.backtrack_limit', $old);
            }
        }
    }

    private function save(Mpdf $pdf): string
    {
        $path = Download::temp('pdf');
        $pdf->Output($path, Destination::FILE);

        return $path;
    }
}
