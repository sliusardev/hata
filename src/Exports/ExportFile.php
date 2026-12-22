<?php

namespace Hata\Exports;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Date;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use Stringable;
use UnitEnum;

/**
 * Writes rows into a file one at a time, so the memory does not grow with their number.
 *
 * A text that a spreadsheet would run as a formula (a message comes from a stranger) stays text: a text cell in XLSX, a
 * leading apostrophe in CSV. A phone or a number (`+380 44 123-45-67`, `-5`) is left as it is.
 */
final class ExportFile
{
    /**
     * The most characters a cell of a spreadsheet holds.
     */
    private const int CELL_MAX = 32767;

    /**
     * In characters: a date and time fits, where a spreadsheet's own width shows `#####`.
     */
    private const float COLUMN_WIDTH = 20;

    /**
     * @param  iterable<list<mixed>>  $rows
     * @param  string  $path  a file, or `php://output` for a CSV
     * @param  string|null  $workFolder  where an XLSX keeps its parts until it is whole; the caller deletes it
     * @return int the number of rows, the heading aside
     */
    public static function write(ExportFormat $format, iterable $rows, string $path, ?string $workFolder = null): int
    {
        return $format === ExportFormat::Xlsx ? self::xlsx($rows, $path, $workFolder) : self::csv($rows, $path, $format === ExportFormat::Csv);
    }

    /**
     * @param  iterable<list<mixed>>  $rows
     */
    private static function xlsx(iterable $rows, string $path, ?string $workFolder): int
    {
        $writer = new Writer(new Options(DEFAULT_COLUMN_WIDTH: self::COLUMN_WIDTH, tempFolder: $workFolder));
        $writer->openToFile($path);
        $time = new Style()->withFormat('yyyy-mm-dd hh:mm');
        $day = new Style()->withFormat('yyyy-mm-dd');
        $heading = new Style(fontBold: true);
        $written = -1;

        foreach ($rows as $row) {
            $writer->addRow(new Row(array_map(fn (mixed $value): Cell => $written < 0 ? new StringCell((string) $value, $heading) : self::cell(self::plain($value), $time, $day), $row)));
            $written++;
        }

        $writer->close();

        return max(0, $written);
    }

    private static function cell(string|int|float|DateTimeInterface|DateOnly $value, Style $time, Style $day): Cell
    {
        return match (true) {
            is_string($value) => new StringCell(mb_substr($value, 0, self::CELL_MAX)),
            $value instanceof DateTimeInterface => new DateTimeCell($value, $time),
            $value instanceof DateOnly => new DateTimeCell($value->date, $day),
            // a spreadsheet keeps 15 digits of a number: a longer one is a code
            is_int($value) && abs($value) >= 10 ** 15 => new StringCell((string) $value),
            default => new NumericCell($value),
        };
    }

    /**
     * @param  iterable<list<mixed>>  $rows
     */
    private static function csv(iterable $rows, string $path, bool $forExcel): int
    {
        $file = fopen($path, 'w') ?: throw new RuntimeException("The export cannot write to [{$path}].");
        $written = -1;

        if ($forExcel) {
            // the byte order mark tells Excel the text is UTF-8
            fwrite($file, "\u{FEFF}");
        }

        foreach ($rows as $row) {
            fputcsv($file, array_map(function (mixed $value) use ($forExcel): string {
                $value = self::plain($value);

                return match (true) {
                    $value instanceof DateTimeInterface => $value->format('Y-m-d H:i'),
                    $value instanceof DateOnly => $value->date->format('Y-m-d'),
                    is_string($value) => self::harmless($value),
                    // where lists are separated by semicolons, numbers have a decimal comma
                    is_float($value) && $forExcel => str_replace('.', ',', (string) $value),
                    default => (string) $value,
                };
            }, $row), $forExcel ? ';' : ',', '"', '', "\r\n");
            $written++;

            if ($written % 500 === 0) {
                fflush($file);
            }
        }

        fclose($file);

        return max(0, $written);
    }

    /**
     * A value as a cell takes it; a date in the site's timezone.
     */
    private static function plain(mixed $value): string|int|float|DateTimeInterface|DateOnly
    {
        return match (true) {
            is_int($value), is_string($value), $value instanceof DateOnly => $value,
            is_float($value) => is_finite($value) ? $value : '',
            $value === null => '',
            is_bool($value) => (string) __('hata::exports.'.($value ? 'yes' : 'no')),
            $value instanceof DateTimeInterface => Date::instance($value)->tz((string) config('hata.panel.timezone'))->toDateTimeImmutable(),
            $value instanceof BackedEnum => $value->value,
            $value instanceof UnitEnum => $value->name,
            $value instanceof Htmlable => trim(html_entity_decode(strip_tags($value->toHtml()), ENT_QUOTES | ENT_HTML5)),
            $value instanceof Stringable => (string) $value,
            is_iterable($value) => implode(', ', array_map(strval(...), array_filter(Arr::flatten([...$value]), is_scalar(...)))),
            default => '',
        };
    }

    /**
     * An apostrophe before whatever a spreadsheet would run as a formula: at the start, and after a separator or a line
     * break inside, where the text splits when the file is opened with the other separator.
     */
    private static function harmless(string $value): string
    {
        if (strpbrk($value, "=+-@\t\r") === false) {
            return $value;
        }

        if (preg_match('/^[\t\r]/', $value) === 1) {
            $value = "'".$value;
        }

        // a phone or a number is left whole
        return (string) preg_replace('/(?:^|(?<=[;,\t\r\n]))(?![+-]?[\d ().-]+(?:[;,\t\r\n]|\z))(?= *=|[+\-@])/', "'", $value);
    }
}
