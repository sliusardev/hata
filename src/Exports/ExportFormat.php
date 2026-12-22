<?php

namespace Hata\Exports;

/**
 * The kinds of file an export writes. Excel opens `csv` by a double click where its lists are separated by semicolons (a
 * Ukrainian Windows, most of Europe); `csv-comma` is what other programs expect.
 */
enum ExportFormat: string
{
    case Xlsx = 'xlsx';
    case Csv = 'csv';
    case CsvComma = 'csv-comma';

    public function extension(): string
    {
        return $this === self::Xlsx ? 'xlsx' : 'csv';
    }

    public function contentType(): string
    {
        return $this === self::Xlsx ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv; charset=UTF-8';
    }

    public function label(): string
    {
        return (string) __('hata::exports.formats.'.str_replace('-', '_', $this->value));
    }
}
