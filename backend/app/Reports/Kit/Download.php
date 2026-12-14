<?php

namespace App\Reports\Kit;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Turns a report into the file that was asked for: ?format=pdf (default) or xlsx. */
final class Download
{
    public const FORMATS = ['pdf', 'xlsx'];

    public static function from(Request $request, Report $report): BinaryFileResponse
    {
        $format = in_array($request->query('format'), self::FORMATS, true) ? $request->query('format') : 'pdf';

        return self::make($report, $format);
    }

    public static function make(Report $report, string $format): BinaryFileResponse
    {
        // A year of orders takes longer than the usual 30 seconds on shared hosting. Never on the command line: there it
        // would put a limit on a whole test run or command that has none.
        if (PHP_SAPI !== 'cli' && function_exists('set_time_limit')) {
            @set_time_limit(180);
        }
        // A PDF of a thousand rows needs about 100 MB, close to the 128 MB many hosts give; the server's own limit stays elsewhere.
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        if ($limit > 0 && $limit < 384 * 1024 * 1024) {
            @ini_set('memory_limit', '384M');
        }
        $path = $format === 'xlsx' ? (new XlsxFile($report))->save() : (new PdfFile)->report($report);

        return self::file($path, $report->filename($format));
    }

    public static function file(string $path, string $name): BinaryFileResponse
    {
        $type = str_ends_with($name, '.pdf') ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

        return response()->download($path, $name, [
            'Content-Type' => $type,
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex',
        ])->deleteFileAfterSend();
    }

    /** A private temporary file under storage/, never inside public/. */
    public static function temp(string $extension): string
    {
        $dir = storage_path('app/private/reports');
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        // A download that was cut off leaves its file behind; sweep anything older than an hour.
        foreach (glob($dir.'/*.{pdf,xlsx,part}', GLOB_BRACE) ?: [] as $old) {
            if (@filemtime($old) < time() - 3600) {
                @unlink($old);
            }
        }

        return $dir.'/'.bin2hex(random_bytes(12)).'.'.$extension;
    }
}
