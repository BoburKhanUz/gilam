<?php

declare(strict_types=1);

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a CSV download (decision D6): UTF-8 with a byte-order mark so
 * Excel shows Cyrillic and ʻ / ʼ correctly, comma-separated, CRLF rows.
 * Rows are written as they are produced — the export never holds the whole
 * result in memory. Text cells that a spreadsheet would read as a formula
 * (= + - @, tab, CR) are prefixed with an apostrophe (CSV injection).
 */
final class CsvExport
{
    public const BOM = "\u{FEFF}";

    /**
     * @param  list<string>  $header
     * @param  iterable<array<int, scalar|null>>  $rows
     */
    public static function download(string $filename, array $header, iterable $rows): StreamedResponse
    {
        return new StreamedResponse(function () use ($header, $rows) {
            $out = fopen('php://output', 'wb');
            fwrite($out, self::BOM);
            self::write($out, $header);
            foreach ($rows as $row) {
                self::write($out, $row);
            }
            fclose($out);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, private',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /** A cell as written: numbers unchanged, formula-like text neutralized. */
    public static function cell(string|int|float|bool|null $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (! is_string($value)) {
            return (string) $value;
        }

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }

    /**
     * @param  resource  $out
     * @param  array<int, scalar|null>  $row
     */
    private static function write($out, array $row): void
    {
        fputcsv($out, array_map(self::cell(...), $row), ',', '"', '', "\r\n");
    }
}
