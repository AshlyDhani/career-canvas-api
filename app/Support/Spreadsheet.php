<?php

namespace App\Support;

use DateTimeInterface;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Options as XlsxOptions;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Reading and writing Excel (.xlsx) and CSV files, for the import and export
 * buttons in the panels. Built on OpenSpout, which ships with Filament.
 *
 * Excel files are zip archives, so .xlsx needs PHP's zip extension. Where it is
 * missing, exports fall back to CSV (which Excel opens too) and an .xlsx upload
 * is refused with a message saying so.
 */
final class Spreadsheet
{
    /** Rows read from one upload. More than this is a mistake or an abuse. */
    public const MAX_ROWS = 5000;

    public static function xlsxAvailable(): bool
    {
        return class_exists(ZipArchive::class);
    }

    /**
     * Write rows to a temporary file and send it as a download.
     *
     * @param  list<string>  $headings
     * @param  iterable<array<int, mixed>>  $rows
     */
    public static function download(string $name, array $headings, iterable $rows, string $format = 'xlsx'): StreamedResponse
    {
        $format = $format === 'xlsx' && self::xlsxAvailable() ? 'xlsx' : 'csv';
        $path = self::write($headings, $rows, $format);

        // Streamed (not a file response) so it also works as the result of a
        // Livewire action, and the temporary file is removed once it is sent.
        return response()->streamDownload(function () use ($path): void {
            readfile($path);
            @unlink($path);
        }, self::fileName($name, $format), [
            'Content-Type' => $format === 'xlsx'
                ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                : 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Write rows to a temporary file and return its path.
     *
     * @param  list<string>  $headings
     * @param  iterable<array<int, mixed>>  $rows
     */
    public static function write(array $headings, iterable $rows, string $format = 'xlsx'): string
    {
        $path = tempnam(sys_get_temp_dir(), 'sheet');

        if ($path === false) {
            throw new InvalidArgumentException('Could not create a temporary file for the export.');
        }

        if ($format === 'xlsx') {
            $options = new XlsxOptions;
            $options->setColumnWidthForRange(24, 1, max(1, count($headings)));
            $writer = new XlsxWriter($options);
        } else {
            $writer = new CsvWriter;
        }

        $writer->openToFile($path);
        $writer->addRow(Row::fromValues($headings, (new Style)->setFontBold()));

        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues(array_map(fn (mixed $value) => self::cell($value, $format === 'csv'), array_values($row))));
        }

        $writer->close();

        return $path;
    }

    /**
     * Read the first sheet of an uploaded file. The first row that has any
     * text is the heading row; every later non-empty row comes back keyed by
     * its normalised heading ("Full Name" and "full_name" are both `full_name`).
     *
     * @return array{headings: list<string>, rows: list<array<string, string>>, truncated: bool}
     */
    public static function read(string $path, string $extension): array
    {
        $extension = strtolower($extension);

        if (in_array($extension, ['xlsx', 'xlsm'], true)) {
            if (! self::xlsxAvailable()) {
                throw new InvalidArgumentException('This server cannot open Excel files. Save the sheet as CSV (File, Save as, CSV) and upload that instead.');
            }
            $reader = new XlsxReader;
        } elseif (in_array($extension, ['csv', 'txt'], true)) {
            $reader = new CsvReader;
        } else {
            throw new InvalidArgumentException('Upload an Excel file (.xlsx) or a CSV file.');
        }

        $headings = [];
        $rows = [];
        $truncated = false;

        $reader->open($path);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $values = array_map(self::text(...), $row->toArray());

                    if (implode('', $values) === '') {
                        continue;
                    }

                    if ($headings === []) {
                        $headings = array_map(self::key(...), $values);

                        continue;
                    }

                    if (count($rows) >= self::MAX_ROWS) {
                        $truncated = true;
                        break;
                    }

                    $record = [];
                    foreach ($headings as $index => $heading) {
                        if ($heading !== '' && ! array_key_exists($heading, $record)) {
                            $record[$heading] = $values[$index] ?? '';
                        }
                    }
                    $rows[] = $record;
                }

                break; // first sheet only
            }
        } finally {
            $reader->close();
        }

        return ['headings' => array_values(array_filter($headings)), 'rows' => $rows, 'truncated' => $truncated];
    }

    /**
     * The first value among several possible headings for the same thing.
     *
     * @param  array<string, string>  $row
     * @param  list<string>  $names
     */
    public static function pick(array $row, array $names): string
    {
        foreach ($names as $name) {
            $value = trim($row[self::key($name)] ?? '');
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    /** "Full Name ", "full-name" and "FULL_NAME" all become `full_name`. */
    public static function key(mixed $heading): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(trim(self::text($heading)))), '_');
    }

    private static function fileName(string $name, string $format): string
    {
        $name = trim((string) preg_replace('/[^A-Za-z0-9\-_]+/', '-', $name), '-') ?: 'export';

        return $name.'-'.now()->format('Y-m-d').'.'.$format;
    }

    /** What a cell holds on the way out. */
    private static function cell(mixed $value, bool $csv = false): string|int|float|bool|null
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i');
        }

        if (is_array($value)) {
            return implode(', ', array_map('strval', $value));
        }

        if ($csv && is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@'], true) && ! preg_match('/^[+\-]?[\d\s().]+$/', $value)) {
            // Opened in Excel, a CSV cell that starts like a formula is run as
            // one. A leading apostrophe makes it plain text. (Phone numbers
            // are left alone; .xlsx cells are typed as text already.)
            return "'".$value;
        }

        return is_scalar($value) || $value === null ? $value : (string) json_encode($value);
    }

    /** What a cell holds on the way in, as trimmed text. */
    private static function text(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i');
        }

        if (is_bool($value)) {
            return $value ? 'yes' : 'no';
        }

        if (is_float($value) && floor($value) === $value) {
            return (string) (int) $value; // 771234567.0 back to 771234567
        }

        return trim(is_scalar($value) ? (string) $value : '');
    }
}
