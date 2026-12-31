<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Options\PageOrientation;
use OpenSpout\Writer\XLSX\Options\PageSetup;
use OpenSpout\Writer\XLSX\Options\PaperSize;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * An Excel (.xlsx) download: a bold frozen header, column widths, real
 * numbers and dates. Rows go to a temporary file as they are produced, so
 * the export never holds the whole result in memory; the file is complete
 * before the response starts (a failure is an error, not a broken file) and
 * is deleted once sent. Text is always written as a text cell, never as a
 * formula, whatever it starts with.
 */
final class ExcelExport
{
    public const CONTENT_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public const DATE = 'dd.mm.yyyy';

    public const DATE_TIME = 'dd.mm.yyyy hh:mm';

    /** A number without thousands separators (ids). */
    public const PLAIN = '0';

    // `_)` leaves a little space before the next column's text.
    private const INTEGER = '#,##0_)';

    private const DECIMAL = '#,##0.00_)';

    /**
     * @param  list<array{0: string, 1: float, 2?: string}>  $columns  label, width, number / date format
     * @param  iterable<list<scalar|DateTimeInterface|null>|ExcelRow>  $rows
     */
    public static function download(string $filename, string $sheet, array $columns, iterable $rows): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'export');
        // Dates are written as fractions of a day: with PHP's default 14
        // digits 14:00 becomes a moment before it, shown as 13:59.
        $precision = ini_set('precision', '-1');
        // Printed on A4: as wide as the page (tables landscape), as long as needed.
        $writer = new Writer(new Options(pageSetup: new PageSetup(
            count($columns) > 2 ? PageOrientation::LANDSCAPE : PageOrientation::PORTRAIT, PaperSize::A4, fitToHeight: 0, fitToWidth: 1)));
        try {
            $writer->openToFile($path);
            $current = $writer->getCurrentSheet();
            $current->setName($sheet);
            $current->setSheetView((new SheetView)->withFreezeRow(2));
            foreach ($columns as $i => $column) {
                $current->setColumnWidth($column[1], $i + 1);
            }
            $formats = array_map(fn (array $c) => $c[2] ?? null, $columns);
            $styles = [];
            $writer->addRow(self::row(array_column($columns, 0), $formats, $styles, bold: true));
            foreach ($rows as $row) {
                $writer->addRow($row instanceof ExcelRow ? self::row($row->values, $formats, $styles, bold: true) : self::row($row, $formats, $styles));
            }
            $writer->close();
        } catch (Throwable $e) {
            $writer->close();
            @unlink($path);
            throw $e;
        } finally {
            ini_set('precision', (string) $precision);
        }

        return (new BinaryFileResponse($path, 200, [
            'Content-Type' => self::CONTENT_TYPE,
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, private',
        ], public: false))->deleteFileAfterSend();
    }

    /**
     * @param  list<scalar|DateTimeInterface|null>  $values
     * @param  list<string|null>  $formats
     * @param  array<string, Style>  $styles
     */
    private static function row(array $values, array $formats, array &$styles, bool $bold = false): Row
    {
        $cells = [];
        foreach ($values as $i => $value) {
            $format = match (true) {
                is_int($value) => $formats[$i] ?? self::INTEGER,
                is_float($value) => $formats[$i] ?? self::DECIMAL,
                $value instanceof DateTimeInterface => $formats[$i] ?? self::DATE_TIME,
                default => null,
            };
            // One Style object per look: the writer registers every object it
            // meets, and a workbook may hold only about 64 000 of them.
            $style = $styles[$format.($bold ? '|bold' : '')] ??= new Style(
                fontBold: $bold,
                cellAlignment: in_array($format, [self::PLAIN, self::DATE, self::DATE_TIME], true) ? CellAlignment::LEFT : null,
                format: $format,
            );
            $cells[] = match (true) {
                $value === null => new Cell\EmptyCell(null, $style),
                is_string($value) => new Cell\StringCell($value, $style),
                is_bool($value) => new Cell\BooleanCell($value, $style),
                $value instanceof DateTimeInterface => new Cell\DateTimeCell($value, $style),
                default => new Cell\NumericCell($value, $style),
            };
        }

        return new Row($cells);
    }
}
