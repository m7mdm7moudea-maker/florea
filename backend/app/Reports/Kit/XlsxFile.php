<?php

namespace App\Reports\Kit;

use RuntimeException;
use ZipArchive;

/**
 * The report as a real .xlsx workbook: a summary sheet (logo, figures, notes) and a sheet per table with a frozen
 * branded header, a filter on every column, number formats, live totals and a print setup. Rows are streamed to disk,
 * so a year of orders does not fill the memory of shared hosting. Text is always written as text: a customer name
 * starting with «=» is never a formula, and phones keep their leading zero.
 */
final class XlsxFile
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const HEAD = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

    /** Cell styles, in the order styles() writes them. */
    private const S = [
        'plain' => 0, 'title' => 1, 'sub' => 2, 'label' => 3, 'fig_text' => 4, 'fig_int' => 5, 'fig_money' => 6, 'note' => 7, 'head' => 8,
        'text' => 9, 'code' => 10, 'int' => 11, 'money' => 12, 'percent' => 13, 'date' => 14,
        'text_alt' => 15, 'code_alt' => 16, 'int_alt' => 17, 'money_alt' => 18, 'percent_alt' => 19, 'date_alt' => 20,
        'total_text' => 21, 'total_int' => 22, 'total_money' => 23, 'band' => 24, 'fig_percent' => 25, 'head_n' => 26,
    ];

    private const FIRST_ROW = 5;

    private Brand $brand;

    public function __construct(private readonly Report $report)
    {
        $this->brand = Brand::current();
    }

    public function save(): string
    {
        $path = Download::temp('xlsx');
        $parts = [];
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Cannot write {$path}");
        }

        $names = $this->sheetNames();
        $defined = '';
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->summary());
        foreach ($this->report->sections as $i => $section) {
            $parts[] = $part = Download::temp('part');
            [$lastColumn, $lastRow] = $this->table($part, $section);
            $zip->addFile($part, 'xl/worksheets/sheet'.($i + 2).'.xml');
            $sheet = "'".str_replace("'", "''", $names[$i + 1])."'";
            $head = self::FIRST_ROW - 1;
            $defined .= '<definedName name="_xlnm._FilterDatabase" localSheetId="'.($i + 1).'" hidden="1">'.self::esc($sheet).'!$A$'.$head.':$'.$lastColumn.'$'.$lastRow.'</definedName>'
                .'<definedName name="_xlnm.Print_Titles" localSheetId="'.($i + 1).'">'.self::esc($sheet).'!$'.$head.':$'.$head.'</definedName>';
        }

        $sheets = $types = $rels = '';
        foreach ($names as $i => $name) {
            $n = $i + 1;
            $sheets .= '<sheet name="'.self::esc($name).'" sheetId="'.$n.'" r:id="rId'.$n.'"/>';
            $types .= '<Override PartName="/xl/worksheets/sheet'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                .'<Override PartName="/xl/drawings/drawing'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>';
            $rels .= '<Relationship Id="rId'.$n.'" Type="'.self::REL.'/worksheet" Target="worksheets/sheet'.$n.'.xml"/>';
            $zip->addFromString("xl/worksheets/_rels/sheet{$n}.xml.rels", self::HEAD.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="'.self::REL.'/drawing" Target="../drawings/drawing'.$n.'.xml"/></Relationships>');
            $zip->addFromString("xl/drawings/drawing{$n}.xml", $this->drawing($i === 0 ? 84 : 52));
            $zip->addFromString("xl/drawings/_rels/drawing{$n}.xml.rels", self::HEAD.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="'.self::REL.'/image" Target="../media/logo.png"/></Relationships>');
        }
        $last = count($names) + 1;

        $zip->addFile($this->brand->logo, 'xl/media/logo.png');
        $zip->addFromString('xl/styles.xml', $this->styles());
        $zip->addFromString('xl/workbook.xml', self::HEAD.'<workbook xmlns="'.self::NS.'" xmlns:r="'.self::REL.'"><bookViews><workbookView activeTab="0"/></bookViews><sheets>'.$sheets.'</sheets>'
            .($defined !== '' ? '<definedNames>'.$defined.'</definedNames>' : '').'<calcPr calcId="191029" fullCalcOnLoad="1"/></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::HEAD.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels
            .'<Relationship Id="rId'.$last.'" Type="'.self::REL.'/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('docProps/core.xml', self::HEAD.'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/">'
            .'<dc:title>'.self::esc($this->report->title).'</dc:title><dc:creator>'.self::esc($this->brand->name).'</dc:creator></cp:coreProperties>');
        $zip->addFromString('_rels/.rels', self::HEAD.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="'.self::REL.'/officeDocument" Target="xl/workbook.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/></Relationships>');
        $zip->addFromString('[Content_Types].xml', self::HEAD.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="png" ContentType="image/png"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'.$types.'</Types>');

        $ok = $zip->close(); // the streamed parts are read here, so they go only after it
        array_map('unlink', $parts);
        if (! $ok) {
            throw new RuntimeException("Cannot write {$path}");
        }

        return $path;
    }

    /** Sheet names: at most 31 characters, none of []:*?/\ and no two alike. @return list<string> */
    private function sheetNames(): array
    {
        $names = [$this->brand->label('summary')];
        foreach ($this->report->sections as $section) {
            $base = trim(str_replace(['[', ']', ':', '*', '?', '/', '\\'], ' ', $section->title), " '");
            $name = mb_substr($base, 0, 31);
            for ($i = 2; in_array($name, $names, true); $i++) {
                $name = mb_substr($base, 0, 28).' '.$i;
            }
            $names[] = $name;
        }

        return $names;
    }

    private function summary(): string
    {
        $r = 0;
        $rows = '';
        $line = function (array $cells, ?float $height = null) use (&$r, &$rows) {
            $r++;
            $rows .= '<row r="'.$r.'"'.($height ? ' ht="'.$height.'" customHeight="1"' : '').'>'.implode('', array_map(fn ($c) => $c === null ? '' : $this->cell($c[0].$r, $c[1], $c[2]), $cells)).'</row>';
        };
        $band = fn (string $text, string $style) => [['A', '', 'band'], ['B', $text, $style], ['C', '', 'band']];

        $line($band($this->report->title, 'title'), 46);
        $line($band($this->report->period, 'sub'), 22);
        $line($band($this->brand->label('made_at').' '.now(Brand::TZ)->format('Y/m/d H:i'), 'sub'), 22);
        $line([]);
        foreach ($this->report->filters as [$label, $value]) {
            $line([['A', $label, 'label'], ['B', $value, 'fig_text']], 22);
        }
        if ($this->report->filters !== []) {
            $line([]);
        }
        foreach ($this->report->figures as $f) {
            $type = $f['type'] ?? Column::TEXT;
            $style = match ($type) {
                Column::MONEY => 'fig_money', Column::INT => 'fig_int', Column::PERCENT => 'fig_percent', default => 'fig_text',
            };
            $value = is_numeric($f['value']) && $type !== Column::TEXT ? $f['value'] + 0 : ($f['value'] ?? '—');
            $line([['A', $f['label'], 'label'], ['B', $value, $style], ['C', $f['hint'] ?? '', 'note']], 24);
        }
        $line([]);
        foreach ($this->report->notes as $note) {
            $line([['A', $note, 'note']], 18);
        }

        return $this->sheetStart([30, 34, 60], 0, false).$rows.'</sheetData>'.$this->sheetEnd('portrait');
    }

    /** @return array{0: string, 1: int} the last column's letters and the last row of data */
    private function table(string $path, Section $section): array
    {
        $columns = array_values($section->columns);
        $lastColumn = self::letters(count($columns) - 1);
        $out = fopen($path, 'w');
        $widths = array_map(fn (Column $c) => max($c->width, mb_strlen($c->label) + 5), $columns);
        $widths[0] = max($widths[0], 16); // room for the logo
        fwrite($out, $this->sheetStart($widths, self::FIRST_ROW - 1, true));

        $band = function (int $row, string $text, string $style, float $height) use ($columns): string {
            $cells = '';
            foreach ($columns as $i => $_) {
                $cells .= $this->cell(self::letters($i).$row, $i === 1 ? $text : '', $i === 1 ? $style : 'band');
            }

            return '<row r="'.$row.'" ht="'.$height.'" customHeight="1">'.$cells.'</row>';
        };
        fwrite($out, $band(1, $section->title.' · '.$this->brand->name, 'title', 32));
        fwrite($out, $band(2, $this->report->period, 'sub', 20));

        // Totals sit above the header, so a filter or a sort never moves them; SUBTOTAL counts only the rows on screen.
        $totalRow = '';
        $head = '';
        foreach ($columns as $i => $column) {
            $ref = self::letters($i);
            $totalRow .= $column->total
                ? '<c r="'.$ref.'3" s="'.self::S[$column->type === Column::MONEY ? 'total_money' : 'total_int'].'"><f>SUBTOTAL(109,'.$ref.self::FIRST_ROW.':'.$ref.'{{LAST}})</f></c>'
                : $this->cell($ref.'3', $i === 0 ? $this->brand->label('total') : '', 'total_text');
            $head .= $this->cell($ref.'4', $column->label, $column->isNumber() ? 'head_n' : 'head');
        }

        // The last row is known only after the rows are written; they go to their own buffer on disk first.
        $body = tmpfile();
        $n = self::FIRST_ROW - 1;
        foreach ($section->rows as $row) {
            $n++;
            $alt = $n % 2 === 0 ? '_alt' : '';
            $cells = '';
            foreach ($columns as $i => $column) {
                $cells .= $this->value(self::letters($i).$n, $row[$column->key] ?? null, $column->type, $alt);
            }
            fwrite($body, '<row r="'.$n.'">'.$cells.'</row>');
        }
        $last = max($n, self::FIRST_ROW);

        fwrite($out, '<row r="3" ht="24" customHeight="1">'.str_replace('{{LAST}}', (string) $last, $totalRow).'</row>');
        fwrite($out, '<row r="4" ht="26" customHeight="1">'.$head.'</row>');
        rewind($body);
        stream_copy_to_stream($body, $out);
        fclose($body);
        fwrite($out, '</sheetData><autoFilter ref="A4:'.$lastColumn.$last.'"/>'.$this->sheetEnd(array_sum($widths) > 95 ? 'landscape' : 'portrait'));
        fclose($out);

        return [$lastColumn, $last];
    }

    /** @param list<int> $widths */
    private function sheetStart(array $widths, int $freeze, bool $grid): string
    {
        $cols = '';
        foreach ($widths as $i => $width) {
            $cols .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$width.'" customWidth="1"/>';
        }

        return self::HEAD.'<worksheet xmlns="'.self::NS.'" xmlns:r="'.self::REL.'">'
            .'<sheetPr><tabColor rgb="'.$this->rgb('accent').'"/><pageSetUpPr fitToPage="1"/></sheetPr>'
            .'<sheetViews><sheetView showGridLines="0" rightToLeft="1" workbookViewId="0">'
            .($freeze ? '<pane ySplit="'.$freeze.'" topLeftCell="A'.($freeze + 1).'" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A'.($freeze + 1).'"/>' : '')
            .'</sheetView></sheetViews><sheetFormatPr defaultRowHeight="20" customHeight="1"/><cols>'.$cols.'</cols><sheetData>';
    }

    private function sheetEnd(string $orientation): string
    {
        return '<printOptions horizontalCentered="1"/><pageMargins left="0.4" right="0.4" top="0.5" bottom="0.6" header="0.3" footer="0.3"/>'
            .'<pageSetup paperSize="9" orientation="'.$orientation.'" fitToWidth="1" fitToHeight="0"/>'
            .'<headerFooter><oddFooter>&amp;L&amp;P / &amp;N&amp;R'.self::esc($this->brand->name).'</oddFooter></headerFooter>'
            .'<drawing r:id="rId1"/></worksheet>';
    }

    private function value(string $ref, mixed $value, string $type, string $alt): string
    {
        $style = $type.$alt;
        if ($value === null || $value === '') {
            return '<c r="'.$ref.'" s="'.self::S[$style].'"/>';
        }
        if ($type === Column::DATE && $value instanceof \DateTimeInterface) {
            // Excel counts days from 1899-12-30, with the shop's clock time as the fraction.
            $local = \DateTimeImmutable::createFromInterface($value)->setTimezone(new \DateTimeZone(Brand::TZ));
            $days = (new \DateTimeImmutable('1899-12-30', new \DateTimeZone('UTC')))->diff(new \DateTimeImmutable($local->format('Y-m-d'), new \DateTimeZone('UTC')))->days;
            $seconds = $local->format('G') * 3600 + $local->format('i') * 60 + (int) $local->format('s');

            return '<c r="'.$ref.'" s="'.self::S[$style].'"><v>'.round($days + $seconds / 86400, 6).'</v></c>';
        }
        if (in_array($type, [Column::MONEY, Column::INT, Column::PERCENT], true) && is_numeric($value)) {
            return '<c r="'.$ref.'" s="'.self::S[$style].'"><v>'.($type === Column::PERCENT ? $value / 100 : $value + 0).'</v></c>';
        }

        return $this->cell($ref, (string) $value, $style);
    }

    private function cell(string $ref, string|int|float $value, string $style): string
    {
        $s = self::S[$style];
        if (is_string($value)) {
            return $value === '' ? '<c r="'.$ref.'" s="'.$s.'"/>' : '<c r="'.$ref.'" s="'.$s.'" t="inlineStr"><is><t xml:space="preserve">'.self::esc($value).'</t></is></c>';
        }

        return '<c r="'.$ref.'" s="'.$s.'"><v>'.($style === 'fig_percent' ? $value / 100 : $value).'</v></c>';
    }

    /** The logo in the first cell, kept to its own proportions. */
    private function drawing(int $height): string
    {
        [$w, $h] = getimagesize($this->brand->logo) ?: [1, 1];
        $width = (int) round($height * $w / $h);
        $limit = 108;
        if ($width > $limit) {
            $height = (int) round($limit * $h / $w);
            $width = $limit;
        }

        return self::HEAD.'<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main">'
            .'<xdr:oneCellAnchor><xdr:from><xdr:col>0</xdr:col><xdr:colOff>57150</xdr:colOff><xdr:row>0</xdr:row><xdr:rowOff>76200</xdr:rowOff></xdr:from>'
            .'<xdr:ext cx="'.($width * 9525).'" cy="'.($height * 9525).'"/><xdr:pic><xdr:nvPicPr><xdr:cNvPr id="2" name="logo" descr="'.self::esc($this->brand->name).'"/><xdr:cNvPicPr><a:picLocks noChangeAspect="1"/></xdr:cNvPicPr></xdr:nvPicPr>'
            .'<xdr:blipFill><a:blip xmlns:r="'.self::REL.'" r:embed="rId1"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill>'
            .'<xdr:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="'.($width * 9525).'" cy="'.($height * 9525).'"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr></xdr:pic><xdr:clientData/></xdr:oneCellAnchor></xdr:wsDr>';
    }

    private function styles(): string
    {
        $font = fn (int $size, string $color, bool $bold = false) => '<font>'.($bold ? '<b/>' : '').'<sz val="'.$size.'"/><color rgb="'.$this->rgb($color).'"/><name val="Arial"/><family val="2"/></font>';
        $fill = fn (string $color) => '<fill><patternFill patternType="solid"><fgColor rgb="'.$this->rgb($color).'"/><bgColor indexed="64"/></patternFill></fill>';
        $fonts = [$font(11, 'ink'), $font(18, 'on_dark', true), $font(11, 'on_dark'), $font(11, 'muted'), $font(13, 'dark', true), $font(10, 'muted'), $font(11, 'on_dark', true), $font(11, 'dark', true)];
        $fills = ['<fill><patternFill patternType="none"/></fill>', '<fill><patternFill patternType="gray125"/></fill>', $fill('dark'), $fill('paper'), $fill('soft')];
        $line = '<bottom style="thin"><color rgb="'.$this->rgb('line').'"/></bottom>';
        $borders = ['<border><left/><right/><top/><bottom/><diagonal/></border>', '<border><left/><right/><top/>'.$line.'<diagonal/></border>'];
        // 164 whole numbers with the minus sign, 165 money, 166 date and time, 167 one decimal percent
        $formats = '<numFmts count="4"><numFmt numFmtId="164" formatCode="#,##0"/><numFmt numFmtId="165" formatCode="#,##0&quot; '.$this->brand->label('currency').'&quot;"/>'
            .'<numFmt numFmtId="166" formatCode="yyyy/mm/dd"/><numFmt numFmtId="167" formatCode="0.0%"/></numFmts>';
        $xf = fn (int $num, int $f, int $fi, int $b, string $h, bool $wrap = false, string $order = '') => '<xf numFmtId="'.$num.'" fontId="'.$f.'" fillId="'.$fi.'" borderId="'.$b.'" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
            .'<alignment horizontal="'.$h.'" vertical="center" indent="1"'.($wrap ? ' wrapText="1"' : '').$order.'/></xf>';
        $ltr = ' readingOrder="1"';
        $rtl = ' readingOrder="2"'; // the shop's own words: «26 طلب، بالشحن» starts with a number and still reads from the right
        $rows = fn (int $fill) => [$xf(49, 0, $fill, 1, 'right', true), $xf(49, 0, $fill, 1, 'right', false, $ltr), $xf(164, 0, $fill, 1, 'left', false, $ltr), $xf(164, 0, $fill, 1, 'left', false, $ltr), $xf(167, 0, $fill, 1, 'left', false, $ltr), $xf(166, 0, $fill, 1, 'right', false, $ltr)];
        $xfs = [
            $xf(0, 0, 0, 0, 'right', false, $rtl), $xf(0, 1, 2, 0, 'right', false, $rtl), $xf(0, 2, 2, 0, 'right', false, $rtl), $xf(0, 3, 3, 1, 'right', false, $rtl),
            $xf(0, 4, 3, 1, 'right', false, $rtl), $xf(164, 4, 3, 1, 'right', false, $ltr), $xf(165, 4, 3, 1, 'right', false, $rtl), $xf(0, 5, 0, 0, 'right', false, $rtl), $xf(0, 6, 2, 0, 'right', true, $rtl),
            ...$rows(0), ...$rows(3),
            $xf(0, 7, 4, 1, 'right', false, $rtl), $xf(164, 7, 4, 1, 'left', false, $ltr), $xf(164, 7, 4, 1, 'left', false, $ltr), $xf(0, 2, 2, 0, 'right', false, $rtl), $xf(167, 4, 3, 1, 'right', false, $ltr),
            $xf(0, 6, 2, 0, 'left', true, $rtl),
        ];

        return self::HEAD.'<styleSheet xmlns="'.self::NS.'">'.$formats
            .'<fonts count="'.count($fonts).'">'.implode('', $fonts).'</fonts><fills count="'.count($fills).'">'.implode('', $fills).'</fills>'
            .'<borders count="2">'.implode('', $borders).'</borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="'.count($xfs).'">'.implode('', $xfs).'</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }

    private function rgb(string $color): string
    {
        return 'FF'.strtoupper(ltrim($this->brand->color($color), '#'));
    }

    private static function letters(int $index): string
    {
        for ($name = '', $n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $name = chr(65 + ($n - 1) % 26).$name;
        }

        return $name;
    }

    /** XML text without the control characters Excel refuses to open (a pasted address can hold one). */
    private static function esc(string $text): string
    {
        $clean = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub($text, 'UTF-8'));

        return htmlspecialchars($clean ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
